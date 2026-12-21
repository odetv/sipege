<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import WoDokumentasiPanel from "@/Components/Laporan/WoDokumentasiPanel.vue";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import KeamananQrModal from "@/Pages/Keamanan/Partials/KeamananQrModal.vue";
import {
    PackageCheck,
    Plus,
    Search,
    Boxes,
    Wrench,
    ClipboardCheck,
    Camera,
    Upload,
    Trash2,
    Edit3,
    Eye,
    X,
    Loader2,
    CheckCircle2,
    AlertTriangle,
    Layers,
    Clock,
    UserCheck,
    Store,
    Link2,
    Image as ImageIcon,
    RotateCcw,
    FileDown,
    Copy,
    Check,
    ExternalLink,
    QrCode,
    Smartphone,
    Link as LinkIcon,
} from "lucide-vue-next";
import {
    MAX_PHOTO_SIZE_BYTES,
    formatFileSize,
    formatEtaText,
    compressImageFile,
} from "@/Services/imageCompressionHelper";
import {
    formatTanggalIndo,
    formatTanggalTanpaHari,
} from "@/Services/exportLaporanMingguanHelper";
import { generatePenerimaanHarianPdf } from "@/Services/exportPenerimaanPdfHelper";
import { SATUAN_LIST, SATUAN_VALUES, normalizeSatuan } from "@/Services/satuanConfig";

const MAX_PENERIMAAN_PHOTOS = 10;
const MIN_PENERIMAAN_PHOTOS = 1;

const props = defineProps({
    unitSppg: { type: Object, default: null },
    tokenPenerimaan: { type: String, default: "" },
    formPublicUrl: { type: String, default: "" },
    periodeList: { type: Array, default: () => [] },
    activePeriode: { type: Object, default: null },
    todayDate: { type: String, default: "" },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    penerimaanList: { type: Array, default: () => [] },
    suppliersList: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    workOrdersList: { type: Array, default: () => [] },
});

const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();

const localItems = ref([...(props.penerimaanList || [])]);
watch(
    () => props.penerimaanList,
    (val) => {
        localItems.value = [...(val || [])];
        if (detailItem.value) {
            const refreshed = localItems.value.find((i) => i.id === detailItem.value.id);
            if (refreshed) detailItem.value = refreshed;
        }
        if (editingItem.value) {
            const refreshedEdit = localItems.value.find((i) => i.id === editingItem.value.id);
            if (refreshedEdit) editingItem.value = refreshedEdit;
        }
    },
    { deep: true },
);

// ─── FILTER STATE (Sinkron PeriodDateFilterBar - Default Hari Ini) ────────────
const activeTanggalMulai = ref(props.filters?.tanggal_mulai || props.todayDate || "");
const activeTanggalSelesai = ref(props.filters?.tanggal_selesai || props.todayDate || "");
const activeMode = ref(props.filters?.mode || "hari_ini");
const activePeriodeId = ref(props.filters?.periode_id ? String(props.filters.periode_id) : "");
const isFilterAllTime = ref(Boolean(props.filters?.is_all_time || props.filters?.isAllTime));
const searchInput = ref(props.filters?.cari || "");
const selectedKategori = ref(props.filters?.kategori || "all");
const selectedKondisi = ref(props.filters?.kondisi || "all");
const selectedWoFilter = ref(props.filters?.work_order_id ? String(props.filters.work_order_id) : "all");
let searchDebounceTimer = null;

watch(
    () => props.filters,
    (f) => {
        if (!f) return;
        activeTanggalMulai.value = f.tanggal_mulai || "";
        activeTanggalSelesai.value = f.tanggal_selesai || "";
        activeMode.value = f.mode || "hari_ini";
        activePeriodeId.value = f.periode_id ? String(f.periode_id) : "";
        isFilterAllTime.value = Boolean(f.is_all_time || f.isAllTime);
        if ((f.cari || "") !== searchInput.value) searchInput.value = f.cari || "";
        selectedKategori.value = f.kategori || "all";
        selectedKondisi.value = f.kondisi || "all";
        selectedWoFilter.value = f.work_order_id ? String(f.work_order_id) : "all";
    },
    { deep: true },
);

function applyFilters() {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    const params = {
        mode: activeMode.value,
        periode_id: activePeriodeId.value,
    };
    if (isFilterAllTime.value) {
        params.is_all_time = 1;
    } else {
        if (activeTanggalMulai.value) params.tanggal_mulai = activeTanggalMulai.value;
        if (activeTanggalSelesai.value) params.tanggal_selesai = activeTanggalSelesai.value;
    }
    if (searchInput.value.trim()) params.cari = searchInput.value.trim();
    if (selectedKategori.value !== "all") params.kategori = selectedKategori.value;
    if (selectedKondisi.value !== "all") params.kondisi = selectedKondisi.value;
    if (selectedWoFilter.value !== "all") params.work_order_id = selectedWoFilter.value;

    router.get(route("penerimaan.index"), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function handleDateFilterChange(payload) {
    if (!payload) return;
    activeTanggalMulai.value = payload.start || "";
    activeTanggalSelesai.value = payload.end || "";
    activeMode.value = payload.mode || "hari_ini";
    activePeriodeId.value = payload.periodeId || "";
    isFilterAllTime.value = Boolean(payload.isAllTime);
    applyFilters();
}

function onSearchInput() {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(applyFilters, 350);
}

function resetFilters() {
    searchInput.value = "";
    selectedKategori.value = "all";
    selectedKondisi.value = "all";
    selectedWoFilter.value = "all";
    applyFilters();
}

// ─── PILIHAN REFERENSI & HELPER ─────────────────────────────────────────────
const kondisiPresets = [
    "Sesuai",
    "Tidak Sesuai",
    "Kurang",
    "Sebagian Rusak",
    "Semua Rusak",
];

function createEmptyBarangRow(defaultKategori = "Bahan Baku") {
    return {
        uid: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        nama_barang: "",
        kategori: defaultKategori,
        jumlah: "",
        satuan: "Kg",
        useCustomSatuan: false,
        kondisi: "Sesuai",
        queuedPhotos: [], // [{ id, file, url, size, name }]
        isDragOver: false,
    };
}

function toggleCustomSatuan(row) {
    row.useCustomSatuan = !row.useCustomSatuan;
    if (row.useCustomSatuan) {
        if (SATUAN_VALUES.includes(row.satuan)) row.satuan = "";
    } else if (!row.satuan || !SATUAN_VALUES.includes(row.satuan)) {
        row.satuan = "Kg";
    }
}

function onRowSatuanChange(row, value) {
    if (value === "__manual__") {
        row.useCustomSatuan = true;
        row.satuan = "";
    } else {
        row.satuan = value;
    }
}

function getCurrentTimeHHmm() {
    try {
        return new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
        }).format(new Date());
    } catch {
        const d = new Date();
        return `${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
    }
}

function formatWaktuWita(waktu) {
    const raw = String(waktu || "").trim();
    if (!raw || raw === "-") return "-";
    return /wita$/i.test(raw) ? raw : `${raw} WITA`;
}

function getDefaultTanggalTerima() {
    if (activeMode.value === "rentang" && activeTanggalMulai.value && activeTanggalMulai.value === activeTanggalSelesai.value) {
        return activeTanggalMulai.value;
    }
    try {
        return props.todayDate || new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Makassar" }).format(new Date());
    } catch {
        return props.todayDate || new Date().toISOString().slice(0, 10);
    }
}

function getKondisiBadgeClass(kondisi) {
    const k = String(kondisi || "").toLowerCase();
    if (k.includes("semua rusak")) {
        return "bg-red-100 text-red-800 border-red-300";
    }
    if (k.includes("sebagian rusak")) {
        return "bg-orange-50 text-orange-700 border-orange-200";
    }
    if (k.includes("tidak sesuai") || k.includes("ditolak") || k.includes("rusak")) {
        return "bg-rose-50 text-rose-700 border-rose-200";
    }
    if (k.includes("kurang") || k.includes("sortir")) {
        return "bg-amber-50 text-amber-700 border-amber-200";
    }
    return "bg-emerald-50 text-emerald-700 border-emerald-200";
}

// ─── MODAL TAMBAH / EDIT PENERIMAAN ─────────────────────────────────────────
const formModalOpen = ref(false);
const editingItem = ref(null);
const isSubmitting = ref(false);
const formError = ref("");
const pageNotice = ref("");

const formData = ref({
    supplier_id: "",
    supplier_nama: "",
    penerima_petugas_id: "",
    penerima_nama: "",
    tanggal_terima: "",
    waktu_terima: "",
    work_order_id: "",
    keterangan: "",
    items: [createEmptyBarangRow()],
});

const useCustomSupplier = ref(false);
const useCustomPenerima = ref(false);

// State Foto Pending per Item saat Create (min 1, max 10 per barang)
const isCompressingQueue = ref(false);
const queueCompressionPrompt = ref(null); // { rowUid, validFiles, oversizedFiles }
const queueProgress = ref(null);
const showCreateCamera = ref(false);
const cameraTargetRowUid = ref("");
const nativeCreateCameraRef = ref(null);
const mobileViewMode = ref("card");

// ─── GUARD KONFIRMASI TUTUP MODAL / KELUAR HALAMAN ──────────────────────────
const initialFormSnapshot = ref("");
const confirmDiscardOpen = ref(false);
const pendingNavigationVisit = ref(null);
const allowNextNavigation = ref(false);
let removeInertiaBeforeListener = null;

function getFormSnapshot() {
    const d = formData.value;
    return JSON.stringify({
        supplier_id: d.supplier_id,
        supplier_nama: d.supplier_nama,
        penerima_petugas_id: d.penerima_petugas_id,
        penerima_nama: d.penerima_nama,
        tanggal_terima: d.tanggal_terima,
        waktu_terima: d.waktu_terima,
        work_order_id: d.work_order_id,
        keterangan: d.keterangan,
        items: (d.items || []).map((r) => ({
            nama_barang: r.nama_barang,
            kategori: r.kategori,
            jumlah: r.jumlah,
            satuan: r.satuan,
            kondisi: r.kondisi,
        })),
    });
}

const totalCreatePhotos = computed(() =>
    (formData.value.items || []).reduce((sum, r) => sum + (r.queuedPhotos?.length || 0), 0),
);

const hasUnsavedChanges = computed(() => {
    if (!formModalOpen.value || isSubmitting.value) return false;
    if (!editingItem.value && totalCreatePhotos.value > 0) return true;
    return getFormSnapshot() !== initialFormSnapshot.value;
});

function clearRowPhotos(row) {
    if (!row?.queuedPhotos?.length) return;
    row.queuedPhotos.forEach((p) => {
        if (p.url) URL.revokeObjectURL(p.url);
    });
    row.queuedPhotos = [];
}

function clearQueuedPhotos() {
    (formData.value.items || []).forEach(clearRowPhotos);
    cameraTargetRowUid.value = "";
}

function addBarangRow() {
    const lastKategori = formData.value.items[formData.value.items.length - 1]?.kategori || "Bahan Baku";
    formData.value.items.push(createEmptyBarangRow(lastKategori));
}

function removeBarangRow(idx) {
    if (formData.value.items.length <= 1) return;
    clearRowPhotos(formData.value.items[idx]);
    formData.value.items.splice(idx, 1);
}

function openCreateModal() {
    editingItem.value = null;
    formError.value = "";
    confirmDiscardOpen.value = false;
    pendingNavigationVisit.value = null;
    useCustomSupplier.value = props.suppliersList.length === 0;
    useCustomPenerima.value = props.petugasList.length === 0;

    formData.value = {
        supplier_id: "",
        supplier_nama: "",
        penerima_petugas_id: "",
        penerima_nama: "",
        tanggal_terima: getDefaultTanggalTerima(),
        waktu_terima: getCurrentTimeHHmm(),
        work_order_id: "",
        keterangan: "",
        items: [createEmptyBarangRow()],
    };
    clearQueuedPhotos();
    initialFormSnapshot.value = getFormSnapshot();
    formModalOpen.value = true;
}

function openEditModal(item) {
    editingItem.value = item;
    formError.value = "";
    confirmDiscardOpen.value = false;
    pendingNavigationVisit.value = null;
    useCustomSupplier.value = !item.supplier_id;
    useCustomPenerima.value = !item.penerima_petugas_id;

    formData.value = {
        supplier_id: item.supplier_id ? String(item.supplier_id) : "",
        supplier_nama: item.supplier_nama || "",
        penerima_petugas_id: item.penerima_petugas_id ? String(item.penerima_petugas_id) : "",
        penerima_nama: item.penerima_nama || "",
        tanggal_terima: item.tanggal_terima || getDefaultTanggalTerima(),
        waktu_terima: item.waktu_terima || "08:00",
        work_order_id: item.work_order_id ? String(item.work_order_id) : "",
        keterangan: item.keterangan || "",
        items: [
            (() => {
                const normalizedSatuan = normalizeSatuan(item.satuan || "Kg");
                return {
                    uid: String(item.id),
                    nama_barang: item.nama_barang || "",
                    kategori: item.kategori || "Bahan Baku",
                    jumlah: String(item.jumlah ?? ""),
                    satuan: normalizedSatuan,
                    useCustomSatuan: !SATUAN_VALUES.includes(normalizedSatuan),
                    kondisi: item.kondisi || "Sesuai",
                };
            })(),
        ],
    };
    clearQueuedPhotos();
    initialFormSnapshot.value = getFormSnapshot();
    formModalOpen.value = true;
}

function forceCloseFormModal() {
    confirmDiscardOpen.value = false;
    pendingNavigationVisit.value = null;
    formModalOpen.value = false;
    clearQueuedPhotos();
}

function requestCloseFormModal() {
    if (isSubmitting.value || isCompressingQueue.value) return;
    if (hasUnsavedChanges.value) {
        pendingNavigationVisit.value = null;
        confirmDiscardOpen.value = true;
        return;
    }
    forceCloseFormModal();
}

function cancelDiscardModal() {
    confirmDiscardOpen.value = false;
    pendingNavigationVisit.value = null;
}

function confirmDiscardAndClose() {
    const visit = pendingNavigationVisit.value;
    allowNextNavigation.value = true;
    forceCloseFormModal();
    if (visit?.url) {
        router.visit(visit.url, {
            method: visit.method || "get",
            data: visit.data || {},
            replace: Boolean(visit.replace),
            preserveScroll: Boolean(visit.preserveScroll),
            preserveState: Boolean(visit.preserveState),
            onFinish: () => {
                allowNextNavigation.value = false;
            },
        });
    } else {
        allowNextNavigation.value = false;
    }
}

function onSupplierSelectChange() {
    const found = props.suppliersList.find((s) => String(s.id) === String(formData.value.supplier_id));
    formData.value.supplier_nama = found ? found.nama_usaha : "";
}

function onPetugasSelectChange() {
    const found = props.petugasList.find((p) => String(p.id) === String(formData.value.penerima_petugas_id));
    formData.value.penerima_nama = found ? found.nama : "";
}

// ─── HANDLER FOTO PER ITEM SAAT CREATE ──────────────────────────────────────
function findBarangRowByUid(uid) {
    return (formData.value.items || []).find((r) => r.uid === uid) || null;
}

function pushValidFilesToRow(row, filesArr) {
    if (!row) return;
    if (!Array.isArray(row.queuedPhotos)) row.queuedPhotos = [];
    for (const file of filesArr) {
        if (row.queuedPhotos.length >= MAX_PENERIMAAN_PHOTOS) break;
        row.queuedPhotos.push({
            id: `${Date.now()}_${Math.random().toString(36).slice(2)}`,
            file,
            url: URL.createObjectURL(file),
            size: file.size,
            name: file.name,
        });
    }
}

async function processRowRawFiles(row, rawFiles) {
    if (!row) return;
    const imageFiles = Array.from(rawFiles || []).filter(
        (f) =>
            ["image/jpeg", "image/png", "image/webp"].includes(f.type) ||
            /\.(jpe?g|png|webp)$/i.test(f.name || ""),
    );
    if (!imageFiles.length) {
        formError.value = "Harap pilih berkas gambar (JPG, PNG, atau WEBP).";
        return;
    }

    const currentCount = row.queuedPhotos?.length || 0;
    const remaining = Math.max(0, MAX_PENERIMAAN_PHOTOS - currentCount);
    if (remaining === 0) {
        formError.value = `Maksimal ${MAX_PENERIMAAN_PHOTOS} foto untuk masing-masing barang.`;
        return;
    }

    formError.value = "";
    const sliced = imageFiles.slice(0, remaining);
    const validFiles = sliced.filter((f) => f.size <= MAX_PHOTO_SIZE_BYTES);
    const oversizedFiles = sliced.filter((f) => f.size > MAX_PHOTO_SIZE_BYTES);

    if (oversizedFiles.length > 0) {
        queueCompressionPrompt.value = { rowUid: row.uid, validFiles, oversizedFiles };
        return;
    }
    pushValidFilesToRow(row, validFiles);
}

async function confirmCompressQueue() {
    const data = queueCompressionPrompt.value;
    if (!data || isCompressingQueue.value) return;

    const targetRow = findBarangRowByUid(data.rowUid);
    if (!targetRow) {
        queueCompressionPrompt.value = null;
        return;
    }

    isCompressingQueue.value = true;
    formError.value = "";
    const total = data.oversizedFiles.length;
    const startedAt = Date.now();
    try {
        const compressed = [];
        for (let i = 0; i < total; i++) {
            const raw = data.oversizedFiles[i];
            queueProgress.value = {
                phase: `Mengompres foto (${i + 1}/${total})`,
                fileName: raw.name,
                percent: Math.round(((i + 0.3) / total) * 100),
                etaText: formatEtaText(startedAt, (i + 0.3) / total),
            };
            const res = await compressImageFile(raw, MAX_PHOTO_SIZE_BYTES);
            compressed.push(res.file);
            queueProgress.value = {
                phase: `Mengompres foto (${i + 1}/${total})`,
                fileName: raw.name,
                percent: Math.round(((i + 1) / total) * 100),
                etaText: formatEtaText(startedAt, (i + 1) / total),
            };
        }
        pushValidFilesToRow(targetRow, [...data.validFiles, ...compressed]);
        queueCompressionPrompt.value = null;
    } catch (err) {
        formError.value = err?.message || "Gagal mengompresi foto.";
    } finally {
        isCompressingQueue.value = false;
        queueProgress.value = null;
    }
}

function skipOversizedQueue() {
    const data = queueCompressionPrompt.value;
    if (!data) return;
    const targetRow = findBarangRowByUid(data.rowUid);
    if (targetRow && data.validFiles.length > 0) pushValidFilesToRow(targetRow, data.validFiles);
    queueCompressionPrompt.value = null;
}

function removeRowQueuedPhoto(row, id) {
    if (!row?.queuedPhotos) return;
    const target = row.queuedPhotos.find((p) => p.id === id);
    if (target?.url) URL.revokeObjectURL(target.url);
    row.queuedPhotos = row.queuedPhotos.filter((p) => p.id !== id);
}

function openRowCameraCapture(row) {
    if (!row || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS) return;
    cameraTargetRowUid.value = row.uid;
    const isCoarse = typeof window !== "undefined" && window.matchMedia?.("(pointer: coarse)")?.matches;
    if (isCoarse || !navigator.mediaDevices?.getUserMedia) {
        nativeCreateCameraRef.value?.click();
        return;
    }
    showCreateCamera.value = true;
}

async function onNativeCameraFileChange(e) {
    const targetRow = findBarangRowByUid(cameraTargetRowUid.value);
    if (targetRow && e.target?.files?.length) {
        await processRowRawFiles(targetRow, e.target.files);
    }
    if (e.target) e.target.value = "";
}

async function onCapturedCameraModalFile(file) {
    const targetRow = findBarangRowByUid(cameraTargetRowUid.value);
    if (targetRow && file) {
        await processRowRawFiles(targetRow, [file]);
    }
}

async function onRowGalleryChange(row, e) {
    if (e.target?.files?.length) await processRowRawFiles(row, e.target.files);
    if (e.target) e.target.value = "";
}

async function onRowDrop(row, e) {
    row.isDragOver = false;
    if (e.dataTransfer?.files?.length) await processRowRawFiles(row, e.dataTransfer.files);
}

// ─── SUBMIT CREATE / UPDATE ─────────────────────────────────────────────────
async function submitForm() {
    formError.value = "";
    const d = formData.value;
    const rows = d.items || [];

    if (!rows.length) {
        formError.value = "Minimal harus ada 1 bahan atau barang.";
        return;
    }

    for (let i = 0; i < rows.length; i++) {
        const row = rows[i];
        const prefix = rows.length > 1 ? `Barang #${i + 1}: ` : "";
        if (!row.nama_barang.trim()) {
            formError.value = `${prefix}Nama bahan atau barang wajib diisi.`;
            return;
        }
        if (!row.jumlah || Number(row.jumlah) <= 0) {
            formError.value = `${prefix}Jumlah barang harus lebih dari 0.`;
            return;
        }
        if (!row.satuan || !row.satuan.trim()) {
            formError.value = `${prefix}Satuan wajib dipilih atau diisi.`;
            return;
        }
        if (!row.kondisi) {
            formError.value = `${prefix}Kondisi barang wajib dipilih.`;
            return;
        }
        if (!editingItem.value && (!row.queuedPhotos || row.queuedPhotos.length < MIN_PENERIMAAN_PHOTOS)) {
            formError.value = `${prefix}Wajib melampirkan minimal 1 foto bukti penerimaan.`;
            return;
        }
    }

    const resolvedSupplierName = useCustomSupplier.value
        ? d.supplier_nama.trim()
        : props.suppliersList.find((s) => String(s.id) === String(d.supplier_id))?.nama_usaha ||
          d.supplier_nama.trim() ||
          "";
    if (!resolvedSupplierName) {
        formError.value = "Supplier wajib dipilih atau diisi.";
        return;
    }
    const resolvedPenerimaName = useCustomPenerima.value
        ? d.penerima_nama.trim()
        : props.petugasList.find((p) => String(p.id) === String(d.penerima_petugas_id))?.nama ||
          d.penerima_nama.trim() ||
          "";
    if (!resolvedPenerimaName) {
        formError.value = "Nama penerima wajib dipilih atau diisi.";
        return;
    }

    isSubmitting.value = true;
    const startedAt = Date.now();

    try {
        if (editingItem.value) {
            const firstRow = rows[0];
            const payload = {
                nama_barang: firstRow.nama_barang.trim(),
                kategori: firstRow.kategori,
                kondisi: firstRow.kondisi,
                supplier_id: !useCustomSupplier.value && d.supplier_id ? Number(d.supplier_id) : null,
                supplier_nama: resolvedSupplierName,
                jumlah: Number(firstRow.jumlah),
                satuan: firstRow.satuan || "Kg",
                penerima_petugas_id: !useCustomPenerima.value && d.penerima_petugas_id ? Number(d.penerima_petugas_id) : null,
                penerima_nama: resolvedPenerimaName,
                tanggal_terima: d.tanggal_terima,
                waktu_terima: d.waktu_terima,
                work_order_id: d.work_order_id ? Number(d.work_order_id) : null,
                keterangan: d.keterangan?.trim() || null,
            };

            const { data: json } = await window.axios.put(
                route("penerimaan.update", editingItem.value.id),
                payload,
            );
            if (!json?.success) throw new Error(json?.message || "Gagal memperbarui penerimaan.");

            pageNotice.value = json.message || "Data penerimaan diperbarui.";
            allowNextNavigation.value = true;
            forceCloseFormModal();
            router.reload({
                preserveScroll: true,
                onFinish: () => {
                    allowNextNavigation.value = false;
                },
            });
        } else {
            const fd = new FormData();
            if (!useCustomSupplier.value && d.supplier_id) fd.append("supplier_id", d.supplier_id);
            fd.append("supplier_nama", resolvedSupplierName);
            if (!useCustomPenerima.value && d.penerima_petugas_id) fd.append("penerima_petugas_id", d.penerima_petugas_id);
            fd.append("penerima_nama", resolvedPenerimaName);
            fd.append("tanggal_terima", d.tanggal_terima);
            fd.append("waktu_terima", d.waktu_terima);
            if (d.work_order_id) fd.append("work_order_id", d.work_order_id);
            if (d.keterangan?.trim()) fd.append("keterangan", d.keterangan.trim());

            rows.forEach((row, idx) => {
                fd.append(`items[${idx}][nama_barang]`, row.nama_barang.trim());
                fd.append(`items[${idx}][kategori]`, row.kategori);
                fd.append(`items[${idx}][jumlah]`, String(Number(row.jumlah)));
                fd.append(`items[${idx}][satuan]`, row.satuan || "Kg");
                fd.append(`items[${idx}][kondisi]`, row.kondisi);
                (row.queuedPhotos || []).forEach((p, pIdx) => {
                    fd.append(`items[${idx}][photos][${pIdx}]`, p.file);
                });
            });

            const { data: json } = await window.axios.post(route("penerimaan.store"), fd, {
                headers: { "Content-Type": "multipart/form-data" },
                onUploadProgress: (ev) => {
                    const ratio = ev.total ? Math.min(0.98, ev.loaded / ev.total) : 0.4;
                    queueProgress.value = {
                        phase: `Mengunggah ${rows.length} barang & ${totalCreatePhotos.value} foto...`,
                        fileName: `${totalCreatePhotos.value} foto bukti penerimaan`,
                        percent: Math.round(ratio * 100),
                        etaText: formatEtaText(startedAt, ratio),
                    };
                },
            });
            if (!json?.success) throw new Error(json?.message || "Gagal menyimpan penerimaan.");

            pageNotice.value = json.message || "Penerimaan berhasil dicatat.";
            allowNextNavigation.value = true;
            forceCloseFormModal();
            router.reload({
                preserveScroll: true,
                onFinish: () => {
                    allowNextNavigation.value = false;
                },
            });
        }
    } catch (err) {
        const errs = err?.response?.data?.errors;
        if (errs) {
            const firstErr = Object.values(errs).flat()[0];
            formError.value = firstErr || err.response?.data?.message || "Validasi gagal.";
        } else {
            formError.value = err?.response?.data?.message || err?.message || "Terjadi kesalahan saat menyimpan.";
        }
    } finally {
        isSubmitting.value = false;
        queueProgress.value = null;
    }
}

// ─── DETAIL (HANYA LIHAT), EDIT FOTO & EKSPOR PDF A4 PER TANGGAL ────────────
const detailItem = ref(null);
const deletingItem = ref(null);
const isDeletingItem = ref(false);
const selectedPdfDate = ref("");
const exportingPdfDate = ref("");
const pdfError = ref("");

const groupedByDate = computed(() => {
    const map = {};
    for (const item of localItems.value || []) {
        const key = item.tanggal_terima || "";
        if (!key) continue;
        if (!map[key]) {
            map[key] = {
                tanggal: key,
                items: [],
                totalFoto: 0,
            };
        }
        map[key].items.push(item);
        map[key].totalFoto += item.dokumentasi_files?.length || 0;
    }
    return Object.values(map).sort((a, b) => b.tanggal.localeCompare(a.tanggal));
});

function formatDateDDMMYYYY(dateStr) {
    const parts = String(dateStr || "").substring(0, 10).split("-");
    if (parts.length !== 3) return String(dateStr || "");
    const [yyyy, mm, dd] = parts;
    return `${dd.padStart(2, "0")}-${mm.padStart(2, "0")}-${yyyy}`;
}

watch(
    groupedByDate,
    (groups) => {
        if (!selectedPdfDate.value) {
            selectedPdfDate.value = groups[0]?.tanggal || getDefaultTanggalTerima();
        }
    },
    { immediate: true },
);

function openDetailModal(item) {
    detailItem.value = item;
}

function onEditFilesChanged() {
    allowNextNavigation.value = true;
    router.reload({
        preserveScroll: true,
        only: ["penerimaanList", "summary"],
        onFinish: () => {
            allowNextNavigation.value = false;
        },
    });
}

async function downloadPdfForDate(tanggal) {
    const targetDate = tanggal || selectedPdfDate.value;
    if (!targetDate) {
        pdfError.value = "Silakan pilih 1 tanggal tunggal terlebih dahulu.";
        return;
    }
    if (exportingPdfDate.value) return;

    selectedPdfDate.value = targetDate;
    pdfError.value = "";
    exportingPdfDate.value = targetDate;
    try {
        const { data: json } = await window.axios.get(route("penerimaan.by-date"), {
            params: { tanggal: targetDate },
        });
        const items = json?.items || [];
        if (!items.length) {
            pdfError.value = `Tidak ada data penerimaan pada tanggal ${formatDateDDMMYYYY(targetDate)}.`;
            return;
        }

        const fileName = await generatePenerimaanHarianPdf({
            tanggal: targetDate,
            items,
            unitSppg: props.unitSppg,
            petugasList: props.petugasList,
        });
        if (!fileName) return;
        pageNotice.value = `PDF "${fileName}" berhasil diunduh.`;
    } catch (err) {
        pdfError.value = err?.response?.data?.message || err?.message || "Gagal membuat PDF laporan penerimaan.";
    } finally {
        exportingPdfDate.value = "";
    }
}

function confirmDeleteItem() {
    if (!deletingItem.value || isDeletingItem.value) return;
    isDeletingItem.value = true;
    router.delete(route("penerimaan.destroy", deletingItem.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeletingItem.value = false;
            deletingItem.value = null;
        },
    });
}

function handleBeforeUnload(e) {
    if (!hasUnsavedChanges.value) return;
    e.preventDefault();
    e.returnValue = "";
    return "";
}

function handleWindowKeydown(e) {
    if (e.key !== "Escape") return;
    if (document.querySelector("[data-wo-lightbox]")) return;
    if (confirmDiscardOpen.value) {
        e.preventDefault();
        cancelDiscardModal();
        return;
    }
    if (queueCompressionPrompt.value) {
        e.preventDefault();
        queueCompressionPrompt.value = null;
        return;
    }
    if (formModalOpen.value && !showCreateCamera.value) {
        e.preventDefault();
        requestCloseFormModal();
    }
}

// ─── LINK UNIK FORMULIR PUBLIK PENERIMAAN ──────────────────────────────────
const isPublicLinkCopied = ref(false);
const showPublicQrModal = ref(false);
const confirmRegenerateModal = ref(false);
const isRegeneratingToken = ref(false);
let pollTimer = null;

function copyPublicFormLink() {
    if (!props.formPublicUrl) return;
    navigator.clipboard.writeText(props.formPublicUrl).then(() => {
        isPublicLinkCopied.value = true;
        setTimeout(() => {
            isPublicLinkCopied.value = false;
        }, 2800);
    });
}

function openPublicFormPage() {
    if (props.formPublicUrl) {
        window.open(props.formPublicUrl, "_blank");
    }
}

function confirmRegenerateToken() {
    if (isRegeneratingToken.value) return;
    isRegeneratingToken.value = true;
    router.post(
        route("penerimaan.regenerate-token"),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                pageNotice.value = "Link formulir penerimaan berhasil diperbarui! Link lama dinonaktifkan.";
            },
            onFinish: () => {
                isRegeneratingToken.value = false;
                confirmRegenerateModal.value = false;
            },
        },
    );
}

onMounted(() => {
    window.addEventListener("beforeunload", handleBeforeUnload);
    window.addEventListener("keydown", handleWindowKeydown);
    removeInertiaBeforeListener = router.on("before", (event) => {
        if (allowNextNavigation.value || !hasUnsavedChanges.value) return;
        pendingNavigationVisit.value = event?.detail?.visit || null;
        confirmDiscardOpen.value = true;
        return false;
    });
    pollTimer = setInterval(() => {
        if (
            !formModalOpen.value &&
            !detailItem.value &&
            !deletingItem.value &&
            !exportingPdfDate.value &&
            !showPublicQrModal.value &&
            !confirmRegenerateModal.value
        ) {
            router.reload({
                only: ["penerimaanList", "summary"],
                preserveScroll: true,
            });
        }
    }, 30000);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    window.removeEventListener("beforeunload", handleBeforeUnload);
    window.removeEventListener("keydown", handleWindowKeydown);
    if (typeof removeInertiaBeforeListener === "function") {
        removeInertiaBeforeListener();
        removeInertiaBeforeListener = null;
    }
    clearQueuedPhotos();
});
</script>

<template>
    <Head title="Penerimaan Bahan & Operasional - SIPEGE" />

    <AppLayout title="Penerimaan">
        <Deferred :data="['summary', 'penerimaanList', 'suppliersList', 'petugasList', 'workOrdersList']">
            <template #fallback>
                <OperationalSkeleton variant="penerimaan" />
            </template>

            <div class="space-y-4 w-full min-w-0 overflow-x-hidden">
            <!-- Header Page -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3 min-w-0">
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-2xs shrink-0">
                        <PackageCheck class="h-6 w-6" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-sm sm:text-lg font-extrabold text-slate-900 tracking-tight leading-snug">
                            Penerimaan Bahan Baku &amp; Operasional
                        </h1>
                        <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5 leading-relaxed">
                            Catat barang masuk beserta supplier, kondisi, penerima, keterkaitan Work Order, dan bukti foto (1–10 foto).
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer shrink-0"
                >
                    <Plus class="h-4 w-4" />
                    <span>Catat Penerimaan</span>
                </button>
            </div>

            <!-- Kartu Link Unik Formulir Input Penerimaan Publik (HP Petugas Tanpa Login) -->
            <div
                v-if="props.formPublicUrl"
                class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-2.5 hover:border-emerald-300 transition-colors"
            >
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                        <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center shrink-0">
                            <Smartphone class="h-4.5 w-4.5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                                <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 leading-tight">
                                    Link Formulir Input Penerimaan Barang
                                </h2>
                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                    Tanpa Login &bull; Mobile Friendly
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                Bagikan tautan atau QR Code ke petugas penerima/gudang agar dapat menginput barang masuk &amp; foto langsung dari HP.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-1.5 w-full lg:w-auto shrink-0">
                        <button
                            type="button"
                            @click="copyPublicFormLink"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shadow-2xs transition-colors"
                        >
                            <Check v-if="isPublicLinkCopied" class="h-3.5 w-3.5 shrink-0" />
                            <Copy v-else class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ isPublicLinkCopied ? "Tersalin!" : "Salin Link" }}</span>
                        </button>

                        <button
                            type="button"
                            @click="openPublicFormPage"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 cursor-pointer transition-colors"
                        >
                            <ExternalLink class="h-3.5 w-3.5 text-slate-500 shrink-0" />
                            <span>Buka Form</span>
                        </button>

                        <button
                            type="button"
                            @click="showPublicQrModal = true"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 cursor-pointer transition-colors shadow-2xs"
                        >
                            <QrCode class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>QR Code</span>
                        </button>

                        <button
                            type="button"
                            @click="confirmRegenerateModal = true"
                            class="w-full sm:w-auto inline-flex items-center justify-center px-2.5 py-1.5 rounded-xl border border-slate-200 sm:border-transparent bg-slate-50 sm:bg-transparent hover:bg-rose-50 text-slate-500 hover:text-rose-600 text-[11px] sm:text-[10.5px] font-semibold sm:underline cursor-pointer transition-colors"
                            title="Buat ulang link unik baru (link lama otomatis dinonaktifkan)"
                        >
                            Buat Ulang
                        </button>
                    </div>
                </div>

                <div class="flex items-center bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 min-w-0">
                    <LinkIcon class="h-3.5 w-3.5 text-emerald-600 mr-2 shrink-0" />
                    <input
                        type="text"
                        readonly
                        :value="props.formPublicUrl"
                        class="w-full min-w-0 flex-1 bg-transparent border-none p-0 text-[11px] font-mono font-bold text-slate-800 focus:ring-0 select-all truncate"
                    />
                </div>
            </div>

            <!-- Feedback Banner -->
            <div
                v-if="pageNotice"
                class="flex items-center justify-between gap-2 px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-semibold"
            >
                <div class="flex items-center gap-2">
                    <CheckCircle2 class="h-4 w-4 text-emerald-600 shrink-0" />
                    <span>{{ pageNotice }}</span>
                </div>
                <button
                    type="button"
                    @click="pageNotice = ''"
                    aria-label="Tutup pemberitahuan"
                    class="text-emerald-700 hover:text-emerald-900 cursor-pointer"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                    <div class="flex items-center justify-between gap-1.5 min-w-0">
                        <span class="text-[11px] font-bold text-slate-600 truncate">Total Penerimaan</span>
                        <ClipboardCheck class="h-4 w-4 text-emerald-600 shrink-0" />
                    </div>
                    <p class="text-lg sm:text-xl font-black text-slate-900 mt-1">{{ summary.total_catatan || 0 }}</p>
                    <p class="text-[10.5px] sm:text-[11px] text-slate-600 mt-0.5 truncate">{{ summary.total_foto || 0 }} foto tersimpan</p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                    <div class="flex items-center justify-between gap-1.5 min-w-0">
                        <span class="text-[11px] font-bold text-slate-600 truncate">Bahan Baku</span>
                        <Boxes class="h-4 w-4 text-blue-600 shrink-0" />
                    </div>
                    <p class="text-lg sm:text-xl font-black text-blue-700 mt-1">{{ summary.total_bahan_baku || 0 }}</p>
                    <p class="text-[10.5px] sm:text-[11px] text-slate-600 mt-0.5 truncate">Penerimaan bahan pangan/dapur</p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                    <div class="flex items-center justify-between gap-1.5 min-w-0">
                        <span class="text-[11px] font-bold text-slate-600 truncate">Operasional</span>
                        <Wrench class="h-4 w-4 text-amber-600 shrink-0" />
                    </div>
                    <p class="text-lg sm:text-xl font-black text-amber-700 mt-1">{{ summary.total_operasional || 0 }}</p>
                    <p class="text-[10.5px] sm:text-[11px] text-slate-600 mt-0.5 truncate">Barang &amp; perlengkapan operasional</p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                    <div class="flex items-center justify-between gap-1.5 min-w-0">
                        <span class="text-[11px] font-bold text-slate-600 truncate">Terkait Work Order</span>
                        <Link2 class="h-4 w-4 text-indigo-600 shrink-0" />
                    </div>
                    <p class="text-lg sm:text-xl font-black text-indigo-700 mt-1">{{ summary.total_terkait_wo || 0 }}</p>
                    <p class="text-[10.5px] sm:text-[11px] text-slate-600 mt-0.5 truncate">Terhubung jadwal produksi WO</p>
                </div>
            </div>

            <!-- Filter Hari / Periode + Filter Kategori / Kondisi / WO -->
            <div class="p-3.5 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-3">
                <PeriodDateFilterBar
                    :periodes="periodeList"
                    :start-date="activeTanggalMulai"
                    :end-date="activeTanggalSelesai"
                    :mode="activeMode"
                    :periode-id="activePeriodeId"
                    :is-all-time="isFilterAllTime"
                    :auto-init="false"
                    compact
                    @change="handleDateFilterChange"
                />

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-2 border-t border-slate-100">
                    <div class="relative lg:col-span-2">
                        <Search class="h-3.5 w-3.5 text-slate-600 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="searchInput"
                            @input="onSearchInput"
                            type="text"
                            aria-label="Cari barang, supplier, penerima, atau nomor WO"
                            placeholder="Cari barang, supplier, penerima, atau nomor WO..."
                            class="w-full pl-8 pr-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                        />
                    </div>

                    <select
                        v-model="selectedKategori"
                        @change="applyFilters"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white cursor-pointer"
                    >
                        <option value="all">Semua Kategori</option>
                        <option value="Bahan Baku">Bahan Baku</option>
                        <option value="Operasional">Operasional</option>
                    </select>

                    <select
                        v-model="selectedKondisi"
                        @change="applyFilters"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white cursor-pointer"
                    >
                        <option value="all">Semua Kondisi</option>
                        <option v-for="k in kondisiPresets" :key="k" :value="k">{{ k }}</option>
                    </select>

                    <div class="flex items-center gap-1.5">
                        <select
                            v-model="selectedWoFilter"
                            @change="applyFilters"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white cursor-pointer truncate"
                        >
                            <option value="all">Semua Work Order</option>
                            <option value="linked">Hanya yang Terkait WO</option>
                            <option value="unlinked">Tanpa Work Order</option>
                            <option v-for="wo in workOrdersList" :key="wo.id" :value="String(wo.id)">
                                {{ wo.nomor_wo }} ({{ wo.tanggal_distribusi }})
                            </option>
                        </select>
                        <button
                            type="button"
                            @click="resetFilters"
                            title="Reset Filter"
                            aria-label="Reset filter penerimaan"
                            class="p-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-600 cursor-pointer shrink-0"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tabel & Kartu Penerimaan -->
            <div class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                <div class="px-3.5 sm:px-4 py-3 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 bg-slate-50/50">
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <span class="text-xs sm:text-sm font-bold text-slate-900">Daftar Penerimaan Barang</span>
                            <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[11px] font-bold shrink-0">
                                {{ localItems.length }} Catatan
                            </span>
                        </div>

                        <div class="flex items-center sm:hidden bg-slate-200/70 p-0.5 rounded-lg text-[10.5px] font-bold shrink-0">
                            <button
                                type="button"
                                @click="mobileViewMode = 'card'"
                                class="px-2.5 py-1 rounded-md cursor-pointer"
                                :class="mobileViewMode === 'card' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                            >
                                Kartu
                            </button>
                            <button
                                type="button"
                                @click="mobileViewMode = 'table'"
                                class="px-2.5 py-1 rounded-md cursor-pointer"
                                :class="mobileViewMode === 'table' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                            >
                                Tabel
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                        <!-- Unduh PDF A4 Per Hari (Tanggal Tunggal) -->
                        <div class="grid grid-cols-1 min-[380px]:grid-cols-[1fr_auto] sm:flex sm:items-center gap-1.5 w-full sm:w-auto">
                            <span class="text-[11px] font-semibold text-slate-600 hidden sm:inline">Unduh PDF Per Hari:</span>
                            <input
                                v-model="selectedPdfDate"
                                type="date"
                                aria-label="Pilih tanggal laporan PDF harian"
                                title="Pilih 1 tanggal tunggal untuk mengunduh laporan PDF harian"
                                class="w-full sm:w-auto min-w-0 h-8 px-2.5 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 focus-visible:outline-none"
                            />
                            <button
                                type="button"
                                @click="downloadPdfForDate(selectedPdfDate)"
                                :disabled="Boolean(exportingPdfDate) || !selectedPdfDate"
                                :title="selectedPdfDate ? `Unduh Laporan Penerimaan Pengadaan ${formatDateDDMMYYYY(selectedPdfDate)}.pdf` : 'Pilih tanggal terlebih dahulu'"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-60 whitespace-nowrap"
                            >
                                <Loader2 v-if="exportingPdfDate && exportingPdfDate === selectedPdfDate" class="h-3.5 w-3.5 animate-spin" />
                                <FileDown v-else class="h-3.5 w-3.5" />
                                <span>{{ exportingPdfDate ? "Menyiapkan PDF..." : "Unduh PDF (A4)" }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="pdfError"
                    class="mx-4 mt-3 px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-center justify-between gap-2"
                >
                    <span>{{ pdfError }}</span>
                    <button type="button" @click="pdfError = ''" aria-label="Tutup pesan galat PDF" class="cursor-pointer"><X class="h-3.5 w-3.5" /></button>
                </div>

                <div v-if="localItems.length === 0" class="p-10 text-center space-y-2">
                    <PackageCheck class="h-10 w-10 text-slate-400 mx-auto" />
                    <p class="text-sm font-bold text-slate-700">Belum ada catatan penerimaan pada rentang hari ini</p>
                    <p class="text-xs text-slate-500">Klik tombol "Catat Penerimaan" atau ubah filter tanggal untuk melihat data lain.</p>
                </div>

                <!-- Mobile Card List (Dikelompokkan per Tanggal) -->
                <div
                    v-if="groupedByDate.length > 0 && mobileViewMode === 'card'"
                    class="sm:hidden divide-y divide-slate-200"
                >
                    <div v-for="group in groupedByDate" :key="'mg-' + group.tanggal">
                        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200/70 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-slate-800 truncate">{{ formatTanggalIndo(group.tanggal) }}</p>
                                <p class="text-[10px] text-slate-500">{{ group.items.length }} Barang &bull; {{ group.totalFoto }} Foto</p>
                            </div>
                            <button
                                type="button"
                                @click="downloadPdfForDate(group.tanggal)"
                                :disabled="Boolean(exportingPdfDate)"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10.5px] font-bold cursor-pointer shrink-0 disabled:opacity-50"
                            >
                                <Loader2 v-if="exportingPdfDate === group.tanggal" class="h-3 w-3 animate-spin" />
                                <FileDown v-else class="h-3 w-3" />
                                <span>PDF A4</span>
                            </button>
                        </div>

                        <div class="divide-y divide-slate-100">
                            <div v-for="item in group.items" :key="'m-' + item.id" class="p-3.5 space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <span
                                            :class="[
                                                'inline-block px-2 py-0.5 rounded text-[10px] font-bold border mb-1',
                                                item.kategori === 'Bahan Baku'
                                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                    : 'bg-amber-50 text-amber-700 border-amber-200',
                                            ]"
                                        >
                                            {{ item.kategori }}
                                        </span>
                                        <h3 class="text-sm font-extrabold text-slate-900 break-words leading-snug">{{ item.nama_barang }}</h3>
                                        <p class="text-[11px] text-slate-500 mt-0.5">
                                            {{ formatTanggalIndo(item.tanggal_terima) }} &bull; {{ formatWaktuWita(item.waktu_terima) }}
                                        </p>
                                    </div>
                                    <span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-800 text-xs font-extrabold font-mono shrink-0">
                                        {{ item.jumlah }} {{ item.satuan }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-1 min-[380px]:grid-cols-2 gap-1.5 text-[11px] text-slate-600">
                                    <div class="min-w-0 break-words"><strong class="text-slate-700">Supplier:</strong> {{ item.supplier_nama }}</div>
                                    <div class="min-w-0 break-words"><strong class="text-slate-700">Penerima:</strong> {{ item.penerima_nama }}</div>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span :class="['px-2 py-0.5 rounded border text-[10px] font-bold', getKondisiBadgeClass(item.kondisi)]">
                                        {{ item.kondisi }}
                                    </span>
                                    <span
                                        v-if="item.work_order"
                                        class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold font-mono"
                                    >
                                        {{ item.work_order.nomor_wo }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                        {{ item.dokumentasi_files?.length || 0 }} Foto
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-1.5 pt-1">
                                    <button
                                        type="button"
                                        @click="openDetailModal(item)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-[11px] font-bold cursor-pointer"
                                    >
                                        <Eye class="h-3 w-3" /> Lihat
                                    </button>
                                    <button
                                        type="button"
                                        @click="openEditModal(item)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                                    >
                                        <Edit3 class="h-3 w-3" /> Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="deletingItem = item"
                                        aria-label="Hapus catatan penerimaan"
                                        class="p-1.5 rounded-lg bg-rose-50 text-rose-700 cursor-pointer"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table (Dikelompokkan per Tanggal dengan Tombol Unduh PDF A4) -->
                <div
                    v-if="groupedByDate.length > 0"
                    :class="[mobileViewMode === 'card' ? 'hidden sm:block' : 'block', 'overflow-x-auto']"
                >
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-600">
                                <th class="px-4 py-3">Tgl &amp; Waktu</th>
                                <th class="px-4 py-3">Bahan / Barang &amp; Kategori</th>
                                <th class="px-4 py-3">Jumlah</th>
                                <th class="px-4 py-3">Kondisi</th>
                                <th class="px-4 py-3">Supplier &amp; Penerima</th>
                                <th class="px-4 py-3">Work Order</th>
                                <th class="px-4 py-3">Foto Bukti</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="group in groupedByDate" :key="'dg-' + group.tanggal">
                                <tr class="bg-slate-50/90 border-y border-slate-200/80">
                                    <td colspan="8" class="px-4 py-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-extrabold text-slate-800">
                                                    {{ formatTanggalIndo(group.tanggal) }}
                                                </span>
                                                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-bold text-slate-600">
                                                    {{ group.items.length }} Barang &bull; {{ group.totalFoto }} Foto
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                @click="downloadPdfForDate(group.tanggal)"
                                                :disabled="Boolean(exportingPdfDate)"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-50"
                                                title="Unduh Laporan PDF Landscape A4 untuk tanggal ini"
                                            >
                                                <Loader2 v-if="exportingPdfDate === group.tanggal" class="h-3 w-3 animate-spin" />
                                                <FileDown v-else class="h-3 w-3" />
                                                <span>Unduh PDF (A4)</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-for="item in group.items" :key="item.id" class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <p class="font-bold text-slate-800">{{ formatTanggalIndo(item.tanggal_terima) }}</p>
                                    <p class="text-[11px] text-slate-500 font-mono flex items-center gap-1 mt-0.5">
                                        <Clock class="h-3 w-3" /> {{ formatWaktuWita(item.waktu_terima) }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 max-w-[230px]">
                                    <p class="font-extrabold text-slate-900 truncate">{{ item.nama_barang }}</p>
                                    <div class="flex items-center gap-1.5 mt-1">
                                        <span
                                            :class="[
                                                'px-1.5 py-0.5 rounded text-[10px] font-bold border',
                                                item.kategori === 'Bahan Baku'
                                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                    : 'bg-amber-50 text-amber-700 border-amber-200',
                                            ]"
                                        >
                                            {{ item.kategori }}
                                        </span>
                                    </div>
                                    <p v-if="item.keterangan" class="text-[11px] text-slate-500 truncate mt-0.5">
                                        {{ item.keterangan }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap font-mono font-extrabold text-slate-900">
                                    {{ item.jumlah.toLocaleString("id-ID") }} {{ item.satuan }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span :class="['px-2 py-0.5 rounded-md border text-[11px] font-bold', getKondisiBadgeClass(item.kondisi)]">
                                        {{ item.kondisi }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 max-w-[200px]">
                                    <p class="text-slate-800 font-semibold truncate flex items-center gap-1">
                                        <Store class="h-3 w-3 text-slate-600 shrink-0" />
                                        <span class="truncate">{{ item.supplier_nama }}</span>
                                    </p>
                                    <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                        <UserCheck class="h-3 w-3 text-emerald-600 shrink-0" />
                                        <span class="truncate">{{ item.penerima_nama }}</span>
                                    </p>
                                </td>
                                <td class="px-4 py-3 max-w-[180px]">
                                    <div v-if="item.work_order" class="space-y-0.5">
                                        <span class="inline-block px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono text-[10.5px] font-bold">
                                            {{ item.work_order.nomor_wo }}
                                        </span>
                                        <p class="text-[10.5px] text-slate-600 truncate">{{ item.work_order.nama_menu }}</p>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-600 italic">Tidak terkait WO</span>
                                </td>
                                <td class="px-4 py-3">
                                    <button
                                        type="button"
                                        @click="openDetailModal(item)"
                                        class="group flex items-center gap-1.5 cursor-pointer text-left"
                                        title="Lihat foto bukti penerimaan"
                                    >
                                        <div class="flex -space-x-2">
                                            <div
                                                v-for="foto in (item.dokumentasi_files || []).slice(0, 3)"
                                                :key="foto.uuid"
                                                class="relative h-8 w-8 rounded-lg border-2 border-white shadow-2xs overflow-hidden bg-slate-100"
                                            >
                                                <div
                                                    v-if="isMediaPending(foto.stream_url)"
                                                    class="absolute inset-0 bg-slate-200"
                                                ></div>
                                                <img
                                                    :ref="(el) => syncCachedMediaEl(el, foto.stream_url)"
                                                    :src="foto.stream_url"
                                                    width="32"
                                                    height="32"
                                                    :class="[
                                                        'h-full w-full object-cover transition-opacity duration-200',
                                                        isMediaPending(foto.stream_url) ? 'opacity-0' : 'opacity-100',
                                                    ]"
                                                    alt="Bukti"
                                                    @load="markMediaLoaded(foto.stream_url)"
                                                    @error="markMediaError(foto.stream_url)"
                                                />
                                            </div>
                                        </div>
                                        <span
                                            :class="[
                                                'px-2 py-0.5 rounded-md text-[10.5px] font-bold border',
                                                (item.dokumentasi_files?.length || 0) >= 1
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 group-hover:bg-emerald-100'
                                                    : 'bg-amber-50 text-amber-700 border-amber-200',
                                            ]"
                                        >
                                            {{ item.dokumentasi_files?.length || 0 }}/10
                                        </span>
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click="openDetailModal(item)"
                                            title="Lihat Detail &amp; Foto"
                                            aria-label="Lihat detail dan foto penerimaan"
                                            class="p-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 cursor-pointer"
                                        >
                                            <Eye class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="openEditModal(item)"
                                            title="Edit &amp; Kelola Foto"
                                            aria-label="Edit dan kelola foto penerimaan"
                                            class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 cursor-pointer"
                                        >
                                            <Edit3 class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="deletingItem = item"
                                            title="Hapus Penerimaan"
                                            aria-label="Hapus catatan penerimaan"
                                            class="p-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 cursor-pointer"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        </Deferred>

        <!-- ─── MODAL TAMBAH / EDIT PENERIMAAN ──────────────────────────────────── -->
        <Teleport to="body">
            <div
                v-if="formModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="penerimaan-form-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-2.5 sm:p-4 bg-slate-950/60 overflow-y-auto"
                @click.self="requestCloseFormModal()"
                @keydown.esc="requestCloseFormModal()"
            >
                <div class="w-full max-w-3xl rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto max-h-[93vh] flex flex-col">
                    <!-- Header Modal -->
                    <div class="px-4 sm:px-5 py-3 border-b border-slate-200/80 bg-slate-50 flex items-center justify-between gap-2 shrink-0">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="p-2 rounded-xl bg-emerald-100 text-emerald-700 border border-emerald-200/80 shrink-0">
                                <PackageCheck class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 id="penerimaan-form-modal-title" class="text-sm font-extrabold text-slate-900 leading-tight truncate">
                                    {{ editingItem ? "Edit Data Penerimaan" : "Catat Penerimaan Barang" }}
                                </h2>
                                <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                    {{
                                        editingItem
                                            ? "Perbarui rincian bahan atau barang masuk yang telah dicatat"
                                            : "Input satu atau beberapa barang sekaligus lengkap dengan foto bukti"
                                    }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="requestCloseFormModal()"
                            aria-label="Tutup formulir penerimaan"
                            class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <form @submit.prevent="submitForm" class="flex flex-col flex-1 min-h-0">
                        <div class="p-4 sm:p-5 space-y-4 overflow-y-auto flex-1">
                            <div
                                v-if="formError"
                                class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-start gap-2"
                            >
                                <AlertTriangle class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" />
                                <span>{{ formError }}</span>
                            </div>

                            <!-- 1. INFORMASI UMUM PENERIMAAN -->
                            <div class="rounded-xl border border-slate-200/90 bg-slate-50/60 p-3 sm:p-3.5 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-1 border-b border-slate-200/70 pb-2">
                                    <span class="text-xs font-extrabold text-slate-700">
                                        1. Informasi Penerimaan
                                    </span>
                                    <span class="text-[11px] text-slate-600 font-medium">
                                        Berlaku untuk seluruh barang di bawah
                                    </span>
                                </div>

                                <!-- Supplier & Penerima -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-[11px] font-bold text-slate-700">
                                                Supplier <span class="text-rose-500">*</span>
                                            </label>
                                            <button
                                                v-if="suppliersList.length > 0"
                                                type="button"
                                                @click="useCustomSupplier = !useCustomSupplier"
                                                class="text-[10.5px] font-semibold text-blue-600 hover:text-blue-800 hover:underline cursor-pointer"
                                            >
                                                {{ useCustomSupplier ? "Pilih dari Daftar" : "Ketik Manual" }}
                                            </button>
                                        </div>
                                        <select
                                            v-if="!useCustomSupplier && suppliersList.length > 0"
                                            v-model="formData.supplier_id"
                                            @change="onSupplierSelectChange"
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none cursor-pointer"
                                        >
                                            <option value="">-- Pilih Supplier --</option>
                                            <option v-for="s in suppliersList" :key="s.id" :value="String(s.id)">
                                                {{ s.nama_usaha }}
                                            </option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="formData.supplier_nama"
                                            type="text"
                                            placeholder="Ketik nama toko / supplier..."
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                        />
                                    </div>

                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-[11px] font-bold text-slate-700">
                                                Yang Menerima <span class="text-rose-500">*</span>
                                            </label>
                                            <button
                                                v-if="petugasList.length > 0"
                                                type="button"
                                                @click="useCustomPenerima = !useCustomPenerima"
                                                class="text-[10.5px] font-semibold text-blue-600 hover:text-blue-800 hover:underline cursor-pointer"
                                            >
                                                {{ useCustomPenerima ? "Pilih Petugas" : "Ketik Manual" }}
                                            </button>
                                        </div>
                                        <select
                                            v-if="!useCustomPenerima && petugasList.length > 0"
                                            v-model="formData.penerima_petugas_id"
                                            @change="onPetugasSelectChange"
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none cursor-pointer"
                                        >
                                            <option value="">-- Pilih Petugas Penerima --</option>
                                            <option v-for="p in petugasList" :key="p.id" :value="String(p.id)">
                                                {{ p.nama }} ({{ p.jabatan }})
                                            </option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="formData.penerima_nama"
                                            type="text"
                                            placeholder="Ketik nama petugas penerima..."
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                        />
                                    </div>
                                </div>

                                <!-- Tanggal, Waktu & Work Order -->
                                <div class="grid grid-cols-1 min-[420px]:grid-cols-2 sm:grid-cols-12 gap-3">
                                    <div class="min-w-0 sm:col-span-4 space-y-1">
                                        <label class="block text-[11px] font-bold text-slate-700">
                                            Tanggal Terima <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="formData.tanggal_terima"
                                            type="date"
                                            class="w-full min-w-0 h-9 px-2.5 sm:px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                        />
                                    </div>
                                    <div class="min-w-0 sm:col-span-3 space-y-1">
                                        <label class="block text-[11px] font-bold text-slate-700">
                                            Waktu Terima (WITA) <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="formData.waktu_terima"
                                            type="time"
                                            class="w-full min-w-0 h-9 px-2.5 sm:px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                        />
                                    </div>
                                    <div class="min-w-0 min-[420px]:col-span-2 sm:col-span-5 space-y-1">
                                        <label class="block text-[11px] font-bold text-slate-700">
                                            Kaitkan Work Order <span class="text-slate-600 font-normal">(Opsional)</span>
                                        </label>
                                        <select
                                            v-model="formData.work_order_id"
                                            class="w-full min-w-0 h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none truncate cursor-pointer"
                                        >
                                            <option value="">-- Tidak Dikaitkan ke WO --</option>
                                            <option v-for="wo in workOrdersList" :key="wo.id" :value="String(wo.id)">
                                                {{ wo.nomor_wo }} &bull; {{ wo.tanggal_distribusi }} ({{ wo.nama_menu }})
                                            </option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. DAFTAR BAHAN / BARANG MASUK (MULTI-INPUT) -->
                            <div class="space-y-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="text-xs font-extrabold text-slate-700">
                                            2. Daftar Bahan / Barang Masuk
                                        </span>
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold shrink-0">
                                            {{ formData.items.length }} Item
                                        </span>
                                    </div>
                                    <button
                                        v-if="!editingItem"
                                        type="button"
                                        @click="addBarangRow"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold transition-colors cursor-pointer shrink-0"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                        <span>Tambah Barang</span>
                                    </button>
                                </div>

                                <div class="space-y-2.5">
                                    <div
                                        v-for="(row, idx) in formData.items"
                                        :key="row.uid"
                                        class="rounded-xl border border-slate-200 bg-white p-3 space-y-2.5 shadow-2xs"
                                    >
                                        <div v-if="!editingItem && formData.items.length > 1" class="flex items-center justify-between pb-1.5 border-b border-slate-100">
                                            <span class="inline-flex items-center gap-1.5 text-[10.5px] font-extrabold text-slate-500 uppercase tracking-wider">
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono">#{{ idx + 1 }}</span>
                                                Item Barang
                                            </span>
                                            <button
                                                type="button"
                                                @click="removeBarangRow(idx)"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold text-rose-600 hover:bg-rose-50 cursor-pointer"
                                                title="Hapus baris barang"
                                            >
                                                <Trash2 class="h-3 w-3" />
                                                <span>Hapus</span>
                                            </button>
                                        </div>

                                        <div class="grid grid-cols-12 gap-2.5">
                                            <!-- Nama Barang & Kategori -->
                                            <div class="col-span-12 sm:col-span-8 space-y-1">
                                                <label class="block text-[11px] font-bold text-slate-700">
                                                    Nama Bahan / Barang <span class="text-rose-500">*</span>
                                                </label>
                                                <input
                                                    v-model="row.nama_barang"
                                                    type="text"
                                                    placeholder="Contoh: Beras Premium, Daging Ayam, Sabun Cuci Ompreng..."
                                                    class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                                />
                                            </div>

                                            <div class="col-span-12 sm:col-span-4 space-y-1">
                                                <label class="block text-[11px] font-bold text-slate-700">
                                                    Kategori <span class="text-rose-500">*</span>
                                                </label>
                                                <select
                                                    v-model="row.kategori"
                                                    class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none cursor-pointer"
                                                >
                                                    <option value="Bahan Baku">Bahan Baku</option>
                                                    <option value="Operasional">Operasional</option>
                                                </select>
                                            </div>

                                            <!-- Jumlah, Satuan (dari Perencanaan Menu) & Kondisi Barang (Dropdown 5 opsi) -->
                                            <div class="col-span-5 sm:col-span-3 min-w-0 space-y-1">
                                                <label class="block text-[11px] font-bold text-slate-700">
                                                    Jumlah <span class="text-rose-500">*</span>
                                                </label>
                                                <input
                                                    v-model="row.jumlah"
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    placeholder="0"
                                                    class="w-full min-w-0 h-9 px-2.5 sm:px-3 rounded-xl border border-slate-200 bg-white text-xs font-bold font-mono text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                                />
                                            </div>

                                            <div class="col-span-7 sm:col-span-3 min-w-0 space-y-1">
                                                <div class="flex items-center justify-between gap-1">
                                                    <label class="text-[11px] font-bold text-slate-700 whitespace-nowrap">
                                                        Satuan <span class="text-rose-500">*</span>
                                                    </label>
                                                    <button
                                                        type="button"
                                                        @click="toggleCustomSatuan(row)"
                                                        class="text-[10px] font-semibold text-blue-600 hover:text-blue-800 hover:underline cursor-pointer whitespace-nowrap shrink-0"
                                                    >
                                                        {{ row.useCustomSatuan ? "Pilih Daftar" : "Ketik Manual" }}
                                                    </button>
                                                </div>
                                                <select
                                                    v-if="!row.useCustomSatuan"
                                                    :value="row.satuan"
                                                    @change="onRowSatuanChange(row, $event.target.value)"
                                                    class="w-full h-9 px-2.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none cursor-pointer"
                                                >
                                                    <option v-for="s in SATUAN_LIST" :key="s.value" :value="s.value">
                                                        {{ s.value }}
                                                    </option>
                                                    <option value="__manual__">+ Ketik Manual...</option>
                                                </select>
                                                <input
                                                    v-else
                                                    v-model="row.satuan"
                                                    type="text"
                                                    maxlength="40"
                                                    placeholder="Misal: Dus, Karung, Ikat..."
                                                    class="w-full h-9 px-2.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none"
                                                />
                                            </div>

                                            <div class="col-span-12 sm:col-span-6 space-y-1">
                                                <label class="block text-[11px] font-bold text-slate-700">
                                                    Kondisi Barang <span class="text-rose-500">*</span>
                                                </label>
                                                <select
                                                    v-model="row.kondisi"
                                                    class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none cursor-pointer"
                                                >
                                                    <option
                                                        v-if="row.kondisi && !kondisiPresets.includes(row.kondisi)"
                                                        :value="row.kondisi"
                                                    >
                                                        {{ row.kondisi }}
                                                    </option>
                                                    <option v-for="k in kondisiPresets" :key="k" :value="k">
                                                        {{ k }}
                                                    </option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Input Foto Bukti Khusus Barang Ini (Saat Create) -->
                                        <div v-if="!editingItem" class="pt-2.5 mt-1 border-t border-slate-100 space-y-2">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-[10.5px] font-extrabold text-slate-600 uppercase tracking-wider">
                                                        Foto Bukti ({{ row.queuedPhotos?.length || 0 }}/{{ MAX_PENERIMAAN_PHOTOS }})
                                                    </span>
                                                    <span
                                                        v-if="(row.queuedPhotos?.length || 0) >= MIN_PENERIMAAN_PHOTOS"
                                                        class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold"
                                                    >
                                                        Terpenuhi
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold"
                                                    >
                                                        Wajib min. 1 foto
                                                    </span>
                                                </div>

                                                <div class="w-full sm:w-auto grid grid-cols-2 sm:flex sm:items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        @click="openRowCameraCapture(row)"
                                                        :disabled="isSubmitting || isCompressingQueue || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS"
                                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10.5px] font-bold cursor-pointer disabled:opacity-50"
                                                    >
                                                        <Camera class="h-3 w-3 shrink-0" />
                                                        <span>Foto Langsung</span>
                                                    </button>

                                                    <label
                                                        :class="[
                                                            'w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:py-1 rounded-lg border text-[10.5px] font-bold',
                                                            isSubmitting || isCompressingQueue || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS
                                                                ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                                                : 'bg-blue-50 hover:bg-blue-100 text-blue-700 border-blue-200 cursor-pointer',
                                                        ]"
                                                    >
                                                        <Upload class="h-3 w-3 shrink-0" />
                                                        <span>Pilih Galeri</span>
                                                        <input
                                                            type="file"
                                                            accept="image/png,image/jpeg,image/webp"
                                                            multiple
                                                            class="hidden"
                                                            :disabled="isSubmitting || isCompressingQueue || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS"
                                                            @change="onRowGalleryChange(row, $event)"
                                                        />
                                                    </label>
                                                </div>
                                            </div>

                                            <div
                                                @dragenter.prevent="row.isDragOver = true"
                                                @dragover.prevent="row.isDragOver = true"
                                                @dragleave.prevent="row.isDragOver = false"
                                                @drop.prevent="onRowDrop(row, $event)"
                                                :class="[
                                                    'rounded-xl border-2 border-dashed p-2.5 transition-all space-y-2',
                                                    row.isDragOver
                                                        ? 'border-blue-500 bg-blue-50/70'
                                                        : (row.queuedPhotos?.length || 0) < MIN_PENERIMAAN_PHOTOS
                                                          ? 'border-amber-300 bg-amber-50/30'
                                                          : 'border-slate-200 bg-slate-50/50',
                                                ]"
                                            >
                                                <div v-if="(row.queuedPhotos?.length || 0) > 0" class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                                                    <div
                                                        v-for="p in row.queuedPhotos"
                                                        :key="p.id"
                                                        class="relative aspect-[4/3] rounded-lg overflow-hidden border border-slate-200 bg-white group"
                                                    >
                                                        <img :src="p.url" :alt="p.name" width="120" height="90" class="w-full h-full object-cover" />
                                                        <span class="absolute bottom-1 left-1 px-1 py-0.5 rounded bg-slate-900/75 text-white text-[9px] font-bold">
                                                            {{ formatFileSize(p.size) }}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            @click="removeRowQueuedPhoto(row, p.id)"
                                                            aria-label="Hapus foto dari antrean"
                                                            class="absolute top-1 right-1 h-5 w-5 rounded bg-rose-600 text-white flex items-center justify-center cursor-pointer"
                                                        >
                                                            <X class="h-3 w-3" />
                                                        </button>
                                                    </div>
                                                </div>

                                                <p class="text-center text-[10.5px] text-slate-500">
                                                    Tarik &amp; lepas foto barang ini ke sini, atau klik <strong>Foto Langsung</strong> / <strong>Pilih Galeri</strong> (Min. 1, Maks. 10 foto &bull; Maks. 100 KB/foto).
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <button
                                    v-if="!editingItem"
                                    type="button"
                                    @click="addBarangRow"
                                    class="w-full py-2 rounded-xl border border-dashed border-emerald-300 bg-emerald-50/40 hover:bg-emerald-50 text-emerald-700 text-[11px] font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah Barang Lainnya</span>
                                </button>
                            </div>

                            <!-- Catatan / Keterangan -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Catatan / Keterangan <span class="text-slate-600 font-normal">(Opsional)</span>
                                </label>
                                <textarea
                                    v-model="formData.keterangan"
                                    rows="2"
                                    placeholder="Catatan tambahan kondisi barang, nomor surat jalan, dll..."
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none resize-none"
                                />
                            </div>

                            <!-- 3. KELOLA FOTO BUKTI PENERIMAAN (SAAT EDIT) -->
                            <div v-if="editingItem" class="pt-2.5 border-t border-slate-200/80">
                                <WoDokumentasiPanel
                                    :work-order="editingItem"
                                    :min-photos="1"
                                    :max-photos="10"
                                    :enable-camera="true"
                                    upload-route-name="penerimaan.foto.upload"
                                    replace-route-name="penerimaan.foto.replace-compressed"
                                    delete-route-name="penerimaan.foto.destroy"
                                    item-title="3. Foto Bukti Penerimaan"
                                    item-subtitle="Wajib min. 1 foto • Maks. 10 foto • Maks. 100 KB/foto • Foto langsung atau pilih galeri"
                                    :item-code="editingItem.nama_barang"
                                    :item-date="editingItem.tanggal_terima"
                                    grid-cols-class="grid-cols-2 sm:grid-cols-5"
                                    @files-changed="onEditFilesChanged"
                                />
                            </div>

                            <!-- Progress & ETA Kompres / Upload -->
                            <div
                                v-if="!editingItem && queueProgress"
                                class="rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 space-y-1 text-blue-950"
                            >
                                <div class="flex items-center justify-between text-[11px] font-bold">
                                    <span class="flex items-center gap-1.5">
                                        <Loader2 class="h-3.5 w-3.5 animate-spin" />
                                        {{ queueProgress.phase }}
                                    </span>
                                    <span>{{ queueProgress.percent }}%</span>
                                </div>
                            <div class="h-1.5 w-full rounded-md bg-white overflow-hidden">
                                    <div class="h-full bg-blue-600 transition-all" :style="{ width: `${queueProgress.percent}%` }" />
                                </div>
                                <div class="flex items-center justify-between text-[10px]">
                                    <span class="truncate">{{ queueProgress.fileName }}</span>
                                    <span>{{ queueProgress.etaText }}</span>
                                </div>
                            </div>

                            <input
                                v-if="!editingItem"
                                ref="nativeCreateCameraRef"
                                type="file"
                                accept="image/*"
                                capture="environment"
                                class="hidden"
                                @change="onNativeCameraFileChange"
                            />
                        </div>

                        <!-- Sticky Footer Modal -->
                        <div class="px-4 sm:px-5 py-3 border-t border-slate-200/80 bg-slate-50/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2 shrink-0 text-xs">
                            <span v-if="!editingItem && formData.items.length > 1" class="text-[11px] font-semibold text-slate-500">
                                <strong class="text-slate-800">{{ formData.items.length }} barang</strong> &bull; <strong class="text-slate-800">{{ totalCreatePhotos }} foto</strong> siap disimpan
                            </span>
                            <span v-else class="text-[11px] text-slate-600">
                                Kolom bertanda <span class="text-rose-600 font-bold">*</span> wajib diisi
                            </span>

                            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                                <button
                                    type="button"
                                    @click="requestCloseFormModal()"
                                    :disabled="isSubmitting"
                                    class="w-full sm:w-auto px-4 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 font-semibold hover:bg-slate-100 transition-colors cursor-pointer text-center"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    :disabled="isSubmitting || isCompressingQueue"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                                >
                                    <Loader2 v-if="isSubmitting" class="h-3.5 w-3.5 animate-spin" />
                                    <CheckCircle2 v-else class="h-3.5 w-3.5" />
                                    <span>
                                        {{
                                            isSubmitting
                                                ? "Menyimpan..."
                                                : editingItem
                                                  ? "Simpan Perubahan"
                                                  : formData.items.length > 1
                                                    ? `Simpan ${formData.items.length} Penerimaan`
                                                    : "Simpan Penerimaan"
                                        }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Peringatan Tutup Modal / Keluar Halaman Saat Mengisi -->
        <Teleport to="body">
            <div
                v-if="confirmDiscardOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="discard-penerimaan-title"
                @keydown.esc="cancelDiscardModal"
                class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-slate-950/65"
            >
                <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden text-xs">
                    <div class="px-5 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700 shrink-0">
                            <AlertTriangle class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="discard-penerimaan-title" class="text-sm font-extrabold text-slate-900">
                                {{ pendingNavigationVisit ? "Keluar dari Halaman Penerimaan?" : "Tutup Formulir Penerimaan?" }}
                            </h3>
                            <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                {{
                                    pendingNavigationVisit
                                        ? "Anda sedang mengisi data penerimaan barang. Jika berpindah halaman sekarang, semua isian dan foto yang belum disimpan akan hilang."
                                        : "Anda memiliki isian penerimaan barang yang belum disimpan. Yakin ingin menutup formulir dan membuang isian ini?"
                                }}
                            </p>
                        </div>
                    </div>
                    <div class="p-4 flex flex-wrap items-center justify-end gap-2 bg-slate-50">
                        <button
                            type="button"
                            @click="cancelDiscardModal"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-2xs transition-colors cursor-pointer"
                        >
                            Lanjutkan Mengisi
                        </button>
                        <button
                            type="button"
                            @click="confirmDiscardAndClose"
                            class="px-4 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold transition-colors cursor-pointer"
                        >
                            {{ pendingNavigationVisit ? "Ya, Buang & Keluar" : "Ya, Buang & Tutup" }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Konfirmasi Kompresi Foto Baru (> 100 KB) saat Create -->
        <Teleport to="body">
            <div
                v-if="queueCompressionPrompt"
                role="dialog"
                aria-modal="true"
                aria-labelledby="compress-queue-title"
                @keydown.esc="queueCompressionPrompt = null"
                class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/60"
            >
                <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden text-xs">
                    <div class="px-5 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700">
                            <Layers class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="compress-queue-title" class="text-sm font-extrabold text-slate-900">Ukuran Foto Melebihi 100 KB</h3>
                            <p class="text-[11px] text-slate-600 mt-0.5">
                                Terdapat {{ queueCompressionPrompt.oversizedFiles.length }} foto melebihi batas 100 KB. Kompres otomatis agar penyimpanan tetap hemat?
                            </p>
                        </div>
                    </div>
                    <div class="p-4 flex items-center justify-end gap-2 bg-slate-50">
                        <button
                            v-if="queueCompressionPrompt.validFiles.length > 0"
                            type="button"
                            @click="skipOversizedQueue"
                            class="px-3 py-2 rounded-xl border border-slate-200 bg-white font-semibold cursor-pointer"
                        >
                            Lewati yg Besar
                        </button>
                        <button
                            type="button"
                            @click="queueCompressionPrompt = null"
                            class="px-3 py-2 rounded-xl border border-slate-200 bg-white font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmCompressQueue"
                            :disabled="isCompressingQueue"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold cursor-pointer"
                        >
                            <Loader2 v-if="isCompressingQueue" class="h-3.5 w-3.5 animate-spin" />
                            <span>Kompres &amp; Tambahkan</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ─── MODAL DETAIL (HANYA LIHAT / READ-ONLY) ─────────────────────────── -->
        <Teleport to="body">
            <div
                v-if="detailItem"
                role="dialog"
                aria-modal="true"
                aria-labelledby="detail-penerimaan-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-950/60 overflow-y-auto"
                @click.self="detailItem = null"
                @keydown.esc="detailItem = null"
            >
                <div class="w-full max-w-3xl rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto max-h-[92vh] flex flex-col">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100 bg-slate-50 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <h2 id="detail-penerimaan-title" class="text-sm font-extrabold text-slate-900 break-words">{{ detailItem.nama_barang }}</h2>
                            <p class="text-[11px] text-slate-600">
                                {{ formatTanggalIndo(detailItem.tanggal_terima) }} &bull; {{ formatWaktuWita(detailItem.waktu_terima) }} &bull; {{ detailItem.kategori }}
                            </p>
                        </div>
                        <button type="button" @click="detailItem = null" aria-label="Tutup detail penerimaan" class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 cursor-pointer shrink-0">
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 space-y-4 overflow-y-auto flex-1 text-xs">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-600">Jumlah</span>
                                <p class="font-extrabold text-slate-900 mt-0.5 break-words">{{ detailItem.jumlah }} {{ detailItem.satuan }}</p>
                            </div>
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-600">Kondisi</span>
                                <p class="font-bold text-slate-800 mt-0.5 break-words">{{ detailItem.kondisi }}</p>
                            </div>
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-600">Supplier</span>
                                <p class="font-bold text-slate-800 mt-0.5 break-words">{{ detailItem.supplier_nama }}</p>
                            </div>
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-600">Penerima</span>
                                <p class="font-bold text-slate-800 mt-0.5 break-words">{{ detailItem.penerima_nama }}</p>
                            </div>
                        </div>

                        <div v-if="detailItem.work_order" class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-200 flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
                            <div class="min-w-0">
                                <span class="text-[10px] font-bold uppercase text-indigo-500">Terkait Work Order</span>
                                <p class="font-bold text-indigo-950 break-words">{{ detailItem.work_order.nomor_wo }} &bull; {{ detailItem.work_order.nama_menu }}</p>
                            </div>
                            <span class="text-[11px] font-mono text-indigo-700 shrink-0">{{ detailItem.work_order.tanggal_distribusi }}</span>
                        </div>

                        <div v-if="detailItem.keterangan" class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 text-slate-700">
                            <strong class="text-slate-900">Keterangan:</strong> {{ detailItem.keterangan }}
                        </div>

                        <WoDokumentasiPanel
                            :work-order="detailItem"
                            :min-photos="1"
                            :max-photos="10"
                            :read-only="true"
                            item-title="Foto Penerimaan"
                            item-subtitle="Klik foto untuk memperbesar pratinjau • Untuk tambah atau hapus foto gunakan menu Edit"
                            :item-code="detailItem.nama_barang"
                            :item-date="detailItem.tanggal_terima"
                            grid-cols-class="grid-cols-2 sm:grid-cols-5"
                        />
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Hapus Catatan -->
        <Teleport to="body">
            <div
                v-if="deletingItem"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-penerimaan-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                @click.self="!isDeletingItem && (deletingItem = null)"
                @keydown.esc="!isDeletingItem && (deletingItem = null)"
            >
                <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden text-xs">
                    <div class="p-5 flex items-start gap-3">
                        <div class="p-2.5 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                            <Trash2 class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="delete-penerimaan-title" class="text-sm font-extrabold text-slate-900">Hapus Catatan Penerimaan?</h3>
                            <p class="text-slate-600 mt-1">
                                Catatan penerimaan <strong>{{ deletingItem.nama_barang }}</strong> beserta seluruh foto bukti penerimaan akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="deletingItem = null"
                            :disabled="isDeletingItem"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmDeleteItem"
                            :disabled="isDeletingItem"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isDeletingItem" class="h-3.5 w-3.5 animate-spin" />
                            <span>Hapus Permanen</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Kamera Langsung saat Create -->
        <CameraCaptureModal
            :show="showCreateCamera"
            title="Foto Langsung Bukti Penerimaan"
            @close="showCreateCamera = false"
            @capture="onCapturedCameraModalFile"
            @fallback-file="nativeCreateCameraRef?.click()"
        />

        <!-- Modal QR Code Formulir Publik Penerimaan -->
        <KeamananQrModal
            :show="showPublicQrModal"
            :url="props.formPublicUrl || ''"
            title="QR Code Formulir Penerimaan Barang"
            subtitle="Scan dengan kamera HP petugas untuk langsung mencatat penerimaan bahan baku &amp; barang operasional"
            :unit-sppg="props.unitSppg"
            @close="showPublicQrModal = false"
        />

        <!-- Modal Konfirmasi Buat Ulang Link Unik -->
        <Teleport to="body">
            <div
                v-if="confirmRegenerateModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="regenerate-link-penerimaan-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                @click.self="!isRegeneratingToken && (confirmRegenerateModal = false)"
                @keydown.esc="!isRegeneratingToken && (confirmRegenerateModal = false)"
            >
                <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden text-xs">
                    <div class="px-5 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700 shrink-0">
                            <AlertTriangle class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="regenerate-link-penerimaan-title" class="text-sm font-extrabold text-slate-900">Buat Ulang Link Formulir?</h3>
                            <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                Tautan sebelumnya akan langsung <strong>dinonaktifkan</strong> dan petugas harus menggunakan link atau QR Code baru untuk mengisi penerimaan barang.
                            </p>
                        </div>
                    </div>
                    <div class="p-4 flex items-center justify-end gap-2 bg-slate-50">
                        <button
                            type="button"
                            @click="confirmRegenerateModal = false"
                            :disabled="isRegeneratingToken"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmRegenerateToken"
                            :disabled="isRegeneratingToken"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isRegeneratingToken" class="h-3.5 w-3.5 animate-spin" />
                            <span>Ya, Buat Ulang Link</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
