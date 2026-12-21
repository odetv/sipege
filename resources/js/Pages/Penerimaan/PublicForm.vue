<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";
import {
    PackageCheck,
    Plus,
    Trash2,
    Camera,
    Upload,
    X,
    Loader2,
    CheckCircle2,
    AlertTriangle,
    Layers,
    Clock,
    Building2,
    Store,
    UserCheck,
    Send,
    Calendar,
    ZoomIn,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
} from "lucide-vue-next";
import {
    MAX_PHOTO_SIZE_BYTES,
    formatFileSize,
    formatEtaText,
    compressImageFile,
} from "@/Services/imageCompressionHelper";
import { SATUAN_LIST, SATUAN_VALUES } from "@/Services/satuanConfig";
import { formatTanggalIndo } from "@/Services/exportLaporanMingguanHelper";

const MAX_PENERIMAAN_PHOTOS = 10;
const MIN_PENERIMAAN_PHOTOS = 1;

const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();

const props = defineProps({
    unitSppg: { type: Object, default: () => ({}) },
    token: { type: String, required: true },
    todayDate: { type: String, default: "" },
    serverTimeWita: { type: String, default: "" },
    suppliersList: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    workOrdersList: { type: Array, default: () => [] },
    recentToday: { type: Array, default: () => [] },
});

const kondisiPresets = [
    "Sesuai",
    "Tidak Sesuai",
    "Kurang",
    "Sebagian Rusak",
    "Semua Rusak",
];

// ─── JAM & TANGGAL REALTIME WITA ────────────────────────────────────────────
const currentLiveDate = ref(new Date());
let liveTimer = null;

const liveTimeWita = computed(() => {
    const d = currentLiveDate.value;
    try {
        const timePart = new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hour12: false,
        })
            .format(d)
            .replace(/\./g, ":");
        return `${timePart} WITA`;
    } catch {
        const hh = String(d.getHours()).padStart(2, "0");
        const mm = String(d.getMinutes()).padStart(2, "0");
        const ss = String(d.getSeconds()).padStart(2, "0");
        return `${hh}:${mm}:${ss} WITA`;
    }
});

const liveDateWita = computed(() => {
    try {
        return new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            weekday: "long",
            day: "2-digit",
            month: "long",
            year: "numeric",
        }).format(currentLiveDate.value);
    } catch {
        return formatTanggalIndo(props.todayDate);
    }
});

function getCurrentTimeHHmmWita() {
    try {
        return new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
        }).format(new Date());
    } catch {
        return props.serverTimeWita || "08:00";
    }
}

function getDefaultDateWita() {
    try {
        return (
            props.todayDate ||
            new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Makassar" }).format(new Date())
        );
    } catch {
        return props.todayDate || new Date().toISOString().slice(0, 10);
    }
}

function formatWaktuWita(waktu) {
    const raw = String(waktu || "").trim();
    if (!raw || raw === "-") return "-";
    return /wita$/i.test(raw) ? raw : `${raw} WITA`;
}

function getKondisiBadgeClass(kondisi) {
    const k = String(kondisi || "").toLowerCase();
    if (k.includes("semua rusak")) return "bg-red-100 text-red-800 border-red-300";
    if (k.includes("sebagian rusak")) return "bg-orange-50 text-orange-700 border-orange-200";
    if (k.includes("tidak sesuai") || k.includes("rusak")) return "bg-rose-50 text-rose-700 border-rose-200";
    if (k.includes("kurang")) return "bg-amber-50 text-amber-700 border-amber-200";
    return "bg-emerald-50 text-emerald-700 border-emerald-200";
}

// ─── STATE FORM PENERIMAAN PUBLIK ───────────────────────────────────────────
function createEmptyBarangRow(defaultKategori = "Bahan Baku") {
    return {
        uid: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        nama_barang: "",
        kategori: defaultKategori,
        jumlah: "",
        satuan: "Kg",
        useCustomSatuan: false,
        kondisi: "Sesuai",
        queuedPhotos: [],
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

const formData = ref({
    supplier_id: "",
    supplier_nama: "",
    penerima_petugas_id: "",
    penerima_nama: "",
    tanggal_terima: getDefaultDateWita(),
    waktu_terima: getCurrentTimeHHmmWita(),
    work_order_id: "",
    keterangan: "",
    items: [createEmptyBarangRow()],
});

const useCustomSupplier = ref(props.suppliersList.length === 0);
const useCustomPenerima = ref(props.petugasList.length === 0);
const isSubmitting = ref(false);
const isCompressingQueue = ref(false);
const queueCompressionPrompt = ref(null);
const queueProgress = ref(null);
const showCameraModal = ref(false);
const cameraTargetRowUid = ref("");
const nativeCameraRef = ref(null);
const formError = ref("");
const successMessage = ref("");
const showRecentHistory = ref(false);

const totalQueuedPhotos = computed(() =>
    (formData.value.items || []).reduce((sum, r) => sum + (r.queuedPhotos?.length || 0), 0),
);

const hasUnsavedInput = computed(() => {
    if (isSubmitting.value) return false;
    if (totalQueuedPhotos.value > 0) return true;
    const d = formData.value;
    if (
        d.supplier_id ||
        d.supplier_nama.trim() ||
        d.penerima_petugas_id ||
        d.penerima_nama.trim() ||
        d.work_order_id ||
        d.keterangan.trim() ||
        (d.items?.length || 0) > 1
    ) {
        return true;
    }
    const first = d.items?.[0];
    return Boolean(first?.nama_barang?.trim() || first?.jumlah);
});

function clearRowPhotos(row) {
    if (!row?.queuedPhotos?.length) return;
    row.queuedPhotos.forEach((p) => {
        if (p.url) URL.revokeObjectURL(p.url);
    });
    row.queuedPhotos = [];
}

function resetFormState() {
    (formData.value.items || []).forEach(clearRowPhotos);
    formData.value = {
        supplier_id: "",
        supplier_nama: "",
        penerima_petugas_id: "",
        penerima_nama: "",
        tanggal_terima: getDefaultDateWita(),
        waktu_terima: getCurrentTimeHHmmWita(),
        work_order_id: "",
        keterangan: "",
        items: [createEmptyBarangRow()],
    };
    useCustomSupplier.value = props.suppliersList.length === 0;
    useCustomPenerima.value = props.petugasList.length === 0;
    cameraTargetRowUid.value = "";
}

function addBarangRow() {
    const lastKat = formData.value.items[formData.value.items.length - 1]?.kategori || "Bahan Baku";
    formData.value.items.push(createEmptyBarangRow(lastKat));
}

function removeBarangRow(idx) {
    if (formData.value.items.length <= 1) return;
    clearRowPhotos(formData.value.items[idx]);
    formData.value.items.splice(idx, 1);
}

function onSupplierSelectChange() {
    const found = props.suppliersList.find((s) => String(s.id) === String(formData.value.supplier_id));
    formData.value.supplier_nama = found ? found.nama_usaha : "";
}

function onPetugasSelectChange() {
    const found = props.petugasList.find((p) => String(p.id) === String(formData.value.penerima_petugas_id));
    formData.value.penerima_nama = found ? found.nama : "";
}

// ─── HANDLER FOTO PER ITEM ──────────────────────────────────────────────────
function findRowByUid(uid) {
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

    const targetRow = findRowByUid(data.rowUid);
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
    const targetRow = findRowByUid(data.rowUid);
    if (targetRow && data.validFiles.length > 0) pushValidFilesToRow(targetRow, data.validFiles);
    queueCompressionPrompt.value = null;
}

function removeRowPhoto(row, photoId) {
    if (!row?.queuedPhotos) return;
    const target = row.queuedPhotos.find((p) => p.id === photoId);
    if (target?.url) URL.revokeObjectURL(target.url);
    row.queuedPhotos = row.queuedPhotos.filter((p) => p.id !== photoId);
}

function openRowCamera(row) {
    if (!row || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS) return;
    cameraTargetRowUid.value = row.uid;
    const isCoarse = typeof window !== "undefined" && window.matchMedia?.("(pointer: coarse)")?.matches;
    if (isCoarse || !navigator.mediaDevices?.getUserMedia) {
        nativeCameraRef.value?.click();
        return;
    }
    showCameraModal.value = true;
}

async function onNativeCameraChange(e) {
    const targetRow = findRowByUid(cameraTargetRowUid.value);
    if (targetRow && e.target?.files?.length) {
        await processRowRawFiles(targetRow, e.target.files);
    }
    if (e.target) e.target.value = "";
}

async function onModalCameraCapture(file) {
    const targetRow = findRowByUid(cameraTargetRowUid.value);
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

// ─── SUBMIT PUBLIK ──────────────────────────────────────────────────────────
async function submitPublicForm() {
    formError.value = "";
    successMessage.value = "";
    const d = formData.value;
    const rows = d.items || [];

    if (!rows.length) {
        formError.value = "Minimal harus ada 1 bahan atau barang.";
        return;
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
        formError.value = "Nama petugas penerima wajib dipilih atau diisi.";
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
        if (!row.queuedPhotos || row.queuedPhotos.length < MIN_PENERIMAAN_PHOTOS) {
            formError.value = `${prefix}Wajib melampirkan minimal 1 foto bukti penerimaan.`;
            return;
        }
    }

    isSubmitting.value = true;
    const startedAt = Date.now();
    try {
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

        const { data: json } = await window.axios.post(
            route("penerimaan.public-store", { token: props.token }),
            fd,
            {
                headers: { "Content-Type": "multipart/form-data" },
                onUploadProgress: (ev) => {
                    const ratio = ev.total ? Math.min(0.98, ev.loaded / ev.total) : 0.4;
                    queueProgress.value = {
                        phase: `Mengirim ${rows.length} barang & ${totalQueuedPhotos.value} foto...`,
                        fileName: `${totalQueuedPhotos.value} foto bukti penerimaan`,
                        percent: Math.round(ratio * 100),
                        etaText: formatEtaText(startedAt, ratio),
                    };
                },
            },
        );
        if (!json?.success) throw new Error(json?.message || "Gagal mengirim penerimaan.");

        successMessage.value = json.message || "Data penerimaan berhasil dikirim & tersimpan.";
        resetFormState();
        router.reload({ only: ["recentToday"], preserveScroll: true });
        window.scrollTo({ top: 0, behavior: "smooth" });
    } catch (err) {
        const errs = err?.response?.data?.errors;
        if (errs) {
            const firstErr = Object.values(errs).flat()[0];
            formError.value = firstErr || err.response?.data?.message || "Validasi gagal.";
        } else {
            formError.value = err?.response?.data?.message || err?.message || "Terjadi kesalahan saat mengirim.";
        }
    } finally {
        isSubmitting.value = false;
        queueProgress.value = null;
    }
}

const previewContext = ref(null); // { item, index }

const activePreviewFile = computed(() => {
    const ctx = previewContext.value;
    if (!ctx || !ctx.item?.dokumentasi_files?.length) return null;
    return ctx.item.dokumentasi_files[ctx.index] || null;
});

function openHistoryPreview(item, idx = 0) {
    if (!item?.dokumentasi_files?.length) return;
    previewContext.value = { item, index: idx };
}

function closeHistoryPreview() {
    previewContext.value = null;
}

function prevHistoryPreview() {
    const ctx = previewContext.value;
    const len = ctx?.item?.dokumentasi_files?.length || 0;
    if (!ctx || len <= 1) return;
    previewContext.value = {
        ...ctx,
        index: (ctx.index - 1 + len) % len,
    };
}

function nextHistoryPreview() {
    const ctx = previewContext.value;
    const len = ctx?.item?.dokumentasi_files?.length || 0;
    if (!ctx || len <= 1) return;
    previewContext.value = {
        ...ctx,
        index: (ctx.index + 1) % len,
    };
}

function handleHistoryKeydown(e) {
    if (!previewContext.value) return;
    if (e.key === "Escape") closeHistoryPreview();
    else if (e.key === "ArrowLeft") prevHistoryPreview();
    else if (e.key === "ArrowRight") nextHistoryPreview();
}

function handleBeforeUnload(e) {
    if (!hasUnsavedInput.value) return;
    e.preventDefault();
    e.returnValue = "";
    return "";
}

onMounted(() => {
    liveTimer = setInterval(() => {
        currentLiveDate.value = new Date();
    }, 1000);
    window.addEventListener("beforeunload", handleBeforeUnload);
    window.addEventListener("keydown", handleHistoryKeydown);
});

onBeforeUnmount(() => {
    if (liveTimer) clearInterval(liveTimer);
    window.removeEventListener("beforeunload", handleBeforeUnload);
    window.removeEventListener("keydown", handleHistoryKeydown);
    (formData.value.items || []).forEach(clearRowPhotos);
});
</script>

<template>
    <Head :title="`Form Penerimaan Barang - ${unitSppg?.nama || 'SPPG'}`" />

    <div class="min-h-screen bg-slate-100 text-slate-900 pb-12 overflow-x-hidden">
        <!-- Header Unit SPPG -->
        <header class="bg-emerald-800 text-white shadow-sm">
            <div class="max-w-3xl mx-auto px-3.5 sm:px-4 py-4 sm:py-5 space-y-3">
                <div class="flex items-start justify-between gap-3 min-w-0">
                    <div class="flex items-start sm:items-center gap-3 min-w-0">
                        <div class="h-10 w-10 sm:h-11 sm:w-11 rounded-2xl bg-white/15 border border-white/25 flex items-center justify-center shrink-0">
                            <PackageCheck class="h-5 w-5 sm:h-6 sm:w-6 text-emerald-100" />
                        </div>
                        <div class="min-w-0">
                            <span class="inline-block px-2 py-0.5 rounded-md bg-emerald-900/60 border border-emerald-400/40 text-[10px] font-bold text-emerald-100">
                                Formulir Mandiri Penerimaan Barang
                            </span>
                            <h1 class="text-sm sm:text-lg font-extrabold tracking-tight mt-0.5 leading-snug break-words">
                                {{ unitSppg?.nama || "Satuan Pelayanan Pemenuhan Gizi" }}
                            </h1>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-white/15 text-[11px] text-emerald-100/90">
                    <div class="flex items-center gap-1.5 min-w-0 flex-1">
                        <Building2 class="h-3.5 w-3.5 shrink-0 text-emerald-300" />
                        <span class="truncate">{{ unitSppg?.alamat_lengkap || unitSppg?.kode_sppg || "SPPG" }}</span>
                    </div>
                    <div class="inline-flex flex-wrap items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-950/35 border border-white/15 font-mono text-[10.5px] sm:text-[11px] font-bold text-white max-w-full">
                        <Clock class="h-3.5 w-3.5 text-emerald-300 shrink-0" />
                        <span>{{ liveDateWita }} &bull; {{ liveTimeWita }}</span>
                    </div>
                </div>
            </div>
        </header>

        <!-- Konten Formulir -->
        <main class="max-w-3xl mx-auto px-3 sm:px-4 -mt-3 space-y-4">
            <!-- Notifikasi Berhasil -->
            <div
                v-if="successMessage"
                class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold flex items-center justify-between gap-2 shadow-sm"
            >
                <div class="flex items-center gap-2">
                    <CheckCircle2 class="h-5 w-5 text-emerald-600 shrink-0" />
                    <span>{{ successMessage }}</span>
                </div>
                <button type="button" @click="successMessage = ''" aria-label="Tutup pesan berhasil" class="text-emerald-700 cursor-pointer">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Alert Error -->
            <div
                v-if="formError"
                class="p-3.5 rounded-2xl bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold flex items-start justify-between gap-2 shadow-sm"
            >
                <div class="flex items-start gap-2">
                    <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                    <span>{{ formError }}</span>
                </div>
                <button type="button" @click="formError = ''" aria-label="Tutup pesan galat" class="text-rose-700 cursor-pointer shrink-0">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <form @submit.prevent="submitPublicForm" class="space-y-4">
                <!-- 1. INFORMASI PENERIMAAN -->
                <div class="rounded-2xl bg-white border border-slate-200 shadow-xs p-3.5 sm:p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-1 border-b border-slate-100 pb-2">
                        <span class="text-xs font-extrabold text-slate-700">
                            1. Informasi Penerimaan
                        </span>
                        <span class="text-[11px] text-slate-600">Wajib diisi</span>
                    </div>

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
                                    class="text-[10.5px] font-semibold text-blue-600 hover:underline cursor-pointer"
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
                                    class="text-[10.5px] font-semibold text-blue-600 hover:underline cursor-pointer"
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

                <!-- 2. DAFTAR BAHAN / BARANG + FOTO PER ITEM -->
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="text-xs font-extrabold text-slate-700">
                                2. Daftar Bahan / Barang Masuk
                            </span>
                            <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10.5px] font-extrabold shrink-0">
                                {{ formData.items.length }} Item
                            </span>
                        </div>
                        <button
                            type="button"
                            @click="addBarangRow"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold shadow-2xs cursor-pointer shrink-0"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            <span>Tambah Barang</span>
                        </button>
                    </div>

                    <div
                        v-for="(row, idx) in formData.items"
                        :key="row.uid"
                        class="rounded-2xl bg-white border border-slate-200 shadow-xs p-3.5 sm:p-4 space-y-3"
                    >
                        <div
                            v-if="formData.items.length > 1"
                            class="flex items-center justify-between pb-2 border-b border-slate-100"
                        >
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-slate-600 uppercase">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-800 font-mono">#{{ idx + 1 }}</span>
                                Item Barang
                            </span>
                            <button
                                type="button"
                                @click="removeBarangRow(idx)"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] font-bold text-rose-600 hover:bg-rose-50 cursor-pointer"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-12 gap-2.5">
                            <div class="col-span-12 sm:col-span-8 space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Nama Bahan / Barang <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="row.nama_barang"
                                    type="text"
                                    placeholder="Contoh: Beras Premium, Daging Ayam, Sabun Cuci..."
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
                                        class="text-[10px] font-semibold text-blue-600 hover:underline cursor-pointer whitespace-nowrap shrink-0"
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
                                    <option v-for="k in kondisiPresets" :key="k" :value="k">
                                        {{ k }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Foto Bukti Khusus Barang Ini -->
                        <div class="pt-2.5 border-t border-slate-100 space-y-2">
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
                                        @click="openRowCamera(row)"
                                        :disabled="isSubmitting || isCompressingQueue || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer disabled:opacity-50"
                                    >
                                        <Camera class="h-3.5 w-3.5 shrink-0" />
                                        <span>Foto Langsung</span>
                                    </button>

                                    <label
                                        :class="[
                                            'w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold',
                                            isSubmitting || isCompressingQueue || (row.queuedPhotos?.length || 0) >= MAX_PENERIMAAN_PHOTOS
                                                ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                                : 'bg-blue-50 hover:bg-blue-100 text-blue-700 border-blue-200 cursor-pointer',
                                        ]"
                                    >
                                        <Upload class="h-3.5 w-3.5 shrink-0" />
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
                                        class="relative aspect-[4/3] rounded-lg overflow-hidden border border-slate-200 bg-white"
                                    >
                                        <img :src="p.url" :alt="p.name" width="120" height="90" class="w-full h-full object-cover" />
                                        <span class="absolute bottom-1 left-1 px-1 py-0.5 rounded bg-slate-900/75 text-white text-[9px] font-bold">
                                            {{ formatFileSize(p.size) }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="removeRowPhoto(row, p.id)"
                                            aria-label="Hapus foto ini"
                                            class="absolute top-1 right-1 h-5 w-5 rounded bg-rose-600 text-white flex items-center justify-center cursor-pointer"
                                        >
                                            <X class="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>

                                <p class="text-center text-[11px] text-slate-600">
                                    Klik <strong>Foto Langsung</strong> / <strong>Pilih Galeri</strong> atau seret foto ke sini (Min. 1, Maks. 10 foto &bull; Maks. 100 KB/foto).
                                </p>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="addBarangRow"
                        class="w-full py-2.5 rounded-xl border border-dashed border-emerald-300 bg-white hover:bg-emerald-50 text-emerald-700 text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                    >
                        <Plus class="h-4 w-4" />
                        <span>Tambah Barang Lainnya</span>
                    </button>
                </div>

                <!-- Catatan Tambahan -->
                <div class="rounded-2xl bg-white border border-slate-200 shadow-xs p-4 space-y-1.5">
                    <label for="public-penerimaan-notes" class="block text-[11px] font-bold text-slate-700">
                        Catatan / Keterangan <span class="text-slate-600 font-normal">(Opsional)</span>
                    </label>
                    <textarea
                        id="public-penerimaan-notes"
                        v-model="formData.keterangan"
                        rows="2"
                        placeholder="Catatan kondisi pengiriman, nomor surat jalan, dll..."
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus-visible:outline-none resize-none"
                    />
                </div>

                <!-- Progress Kompres / Upload -->
                <div
                    v-if="queueProgress"
                    class="rounded-2xl border border-blue-200 bg-blue-50 px-4 py-3 space-y-1.5 text-blue-950 shadow-xs"
                >
                    <div class="flex items-center justify-between text-xs font-bold">
                        <span class="flex items-center gap-1.5">
                            <Loader2 class="h-4 w-4 animate-spin" />
                            {{ queueProgress.phase }}
                        </span>
                        <span>{{ queueProgress.percent }}%</span>
                    </div>
                    <div class="h-2 w-full rounded-md bg-white overflow-hidden">
                        <div class="h-full bg-blue-600 transition-all" :style="{ width: `${queueProgress.percent}%` }" />
                    </div>
                    <div class="flex items-center justify-between text-[10.5px]">
                        <span class="truncate">{{ queueProgress.fileName }}</span>
                        <span>{{ queueProgress.etaText }}</span>
                    </div>
                </div>

                <!-- Tombol Kirim -->
                <button
                    type="submit"
                    :disabled="isSubmitting || isCompressingQueue"
                    class="w-full py-3.5 px-5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-extrabold shadow-md flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-60"
                >
                    <Loader2 v-if="isSubmitting" class="h-4 w-4 animate-spin" />
                    <Send v-else class="h-4 w-4" />
                    <span>
                        {{
                            isSubmitting
                                ? "Mengirim Data Penerimaan..."
                                : formData.items.length > 1
                                  ? `Kirim ${formData.items.length} Data Penerimaan (${totalQueuedPhotos} Foto)`
                                  : "Kirim Data Penerimaan"
                        }}
                    </span>
                </button>

                <input
                    ref="nativeCameraRef"
                    type="file"
                    accept="image/*"
                    capture="environment"
                    class="hidden"
                    @change="onNativeCameraChange"
                />
            </form>

            <!-- Daftar Penerimaan Tercatat Hari Ini (Default Tersembunyi, Ada Tombol Tampilkan) -->
            <section class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden mt-6">
                <button
                    type="button"
                    @click="showRecentHistory = !showRecentHistory"
                    class="w-full px-3.5 sm:px-4 py-3 bg-slate-50 hover:bg-slate-100/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2 transition-colors cursor-pointer text-left"
                    :class="showRecentHistory ? 'border-b border-slate-100' : ''"
                >
                    <div class="flex items-start sm:items-center gap-2 min-w-0">
                        <Calendar class="h-4 w-4 text-emerald-600 shrink-0 mt-0.5 sm:mt-0" />
                        <div class="min-w-0">
                            <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 break-words leading-snug">
                                Riwayat Hari Ini ({{ formatTanggalIndo(todayDate) }})
                            </h2>
                            <p v-if="!showRecentHistory" class="text-[11px] text-slate-600 mt-0.5">
                                Klik untuk menampilkan riwayat &amp; foto bukti hari ini
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-2 w-full sm:w-auto shrink-0 pt-0.5 sm:pt-0">
                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10.5px] font-bold">
                            {{ recentToday.length }} Catatan
                        </span>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-bold text-slate-700 shadow-2xs">
                            <span>{{ showRecentHistory ? "Sembunyikan" : "Tampilkan" }}</span>
                            <ChevronDown
                                class="h-3.5 w-3.5 text-slate-600 transition-transform duration-200"
                                :class="showRecentHistory ? 'rotate-180' : ''"
                            />
                        </span>
                    </div>
                </button>

                <template v-if="showRecentHistory">
                    <Deferred data="recentToday">
                        <template #fallback>
                            <div class="p-4 space-y-3">
                                <div v-for="i in 3" :key="i" class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 space-y-2">
                                    <div class="flex items-center justify-between">
                                        <div class="h-4 w-40 rounded bg-slate-200"></div>
                                        <div class="h-5 w-16 rounded bg-slate-200"></div>
                                    </div>
                                    <div class="h-3 w-56 rounded bg-slate-100"></div>
                                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-1.5 pt-1">
                                        <div v-for="f in 3" :key="f" class="aspect-[4/3] rounded-lg bg-slate-200/80"></div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div v-if="recentToday.length === 0" class="p-6 text-center text-xs text-slate-600">
                            Belum ada penerimaan barang tercatat pada hari ini.
                        </div>

                    <div v-else class="divide-y divide-slate-100">
                    <div v-for="item in recentToday" :key="'rt-' + item.id" class="p-3.5 space-y-1.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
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
                                    <span class="text-[10.5px] text-slate-500 font-mono">
                                        {{ formatWaktuWita(item.waktu_terima) }}
                                    </span>
                                </div>
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 mt-1 break-words leading-snug">
                                    {{ item.nama_barang }}
                                </h3>
                            </div>
                            <span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-800 text-xs font-extrabold font-mono shrink-0">
                                {{ item.jumlah }} {{ item.satuan }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-600">
                            <span class="inline-flex items-center gap-1 min-w-0 break-words">
                                <Store class="h-3 w-3 text-slate-600 shrink-0" />
                                {{ item.supplier_nama }}
                            </span>
                            <span class="inline-flex items-center gap-1 min-w-0 break-words">
                                <UserCheck class="h-3 w-3 text-emerald-600 shrink-0" />
                                {{ item.penerima_nama }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                            <span :class="['px-2 py-0.5 rounded border text-[10px] font-bold', getKondisiBadgeClass(item.kondisi)]">
                                {{ item.kondisi }}
                            </span>
                            <span v-if="item.nomor_wo" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold font-mono">
                                {{ item.nomor_wo }}
                            </span>
                            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                {{ item.foto_count || 0 }} Foto
                            </span>
                        </div>

                        <!-- Galeri Thumbnail Foto Dokumentasi Riwayat -->
                        <div v-if="(item.dokumentasi_files?.length || 0) > 0" class="pt-1.5">
                            <div class="grid grid-cols-3 sm:grid-cols-6 gap-1.5">
                                <button
                                    v-for="(foto, fIdx) in item.dokumentasi_files"
                                    :key="foto.uuid"
                                    type="button"
                                    @click="openHistoryPreview(item, fIdx)"
                                    title="Klik untuk memperbesar foto"
                                    class="relative aspect-[4/3] rounded-lg overflow-hidden border border-slate-200 bg-slate-100 group cursor-zoom-in"
                                >
                                    <div
                                        v-if="isMediaPending(foto.stream_url)"
                                        class="absolute inset-0 bg-slate-200 flex items-center justify-center"
                                    >
                                        <Camera class="h-4 w-4 text-slate-600" />
                                    </div>
                                    <img
                                        :ref="(el) => syncCachedMediaEl(el, foto.stream_url)"
                                        :src="foto.stream_url"
                                        :alt="foto.original_name"
                                        width="160"
                                        height="120"
                                        loading="lazy"
                                        :class="[
                                            'w-full h-full object-cover transition-all duration-200 group-hover:scale-105',
                                            isMediaPending(foto.stream_url) ? 'opacity-0' : 'opacity-100',
                                        ]"
                                        @load="markMediaLoaded(foto.stream_url)"
                                        @error="markMediaError(foto.stream_url)"
                                    />
                                    <div class="pointer-events-none absolute inset-0 bg-slate-900/0 group-hover:bg-slate-900/25 transition-colors flex items-center justify-center">
                                        <span class="opacity-0 group-hover:opacity-100 transition-opacity h-6 w-6 rounded-md bg-slate-900/75 text-white flex items-center justify-center">
                                            <ZoomIn class="h-3 w-3" />
                                        </span>
                                    </div>
                                    <span
                                        v-if="foto.size_bytes"
                                        class="absolute bottom-0.5 left-0.5 px-1 py-0.2 rounded bg-slate-900/70 text-white text-[8.5px] font-bold"
                                    >
                                        {{ formatFileSize(foto.size_bytes) }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                    </div>
                    </Deferred>
                </template>
            </section>
        </main>

        <!-- Konfirmasi Kompresi Foto Baru (> 100 KB) -->
        <Teleport to="body">
            <div
                v-if="queueCompressionPrompt"
                role="dialog"
                aria-modal="true"
                aria-labelledby="public-compress-title"
                @keydown.esc="queueCompressionPrompt = null"
                class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/60"
            >
                <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden text-xs">
                    <div class="px-5 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700">
                            <Layers class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="public-compress-title" class="text-sm font-extrabold text-slate-900">Ukuran Foto Melebihi 100 KB</h3>
                            <p class="text-[11px] text-slate-600 mt-0.5">
                                Terdapat {{ queueCompressionPrompt.oversizedFiles.length }} foto melebihi batas 100 KB. Kompres otomatis sebelum dikirim?
                            </p>
                        </div>
                    </div>
                    <div class="p-4 flex flex-wrap items-center justify-end gap-2 bg-slate-50">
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

        <!-- Kamera Langsung -->
        <CameraCaptureModal
            :show="showCameraModal"
            title="Foto Langsung Bukti Penerimaan"
            @close="showCameraModal = false"
            @capture="onModalCameraCapture"
            @fallback-file="nativeCameraRef?.click()"
        />

        <!-- Lightbox Pratinjau Foto Riwayat -->
        <Teleport to="body">
            <div
                v-if="previewContext && activePreviewFile"
                role="dialog"
                aria-modal="true"
                aria-label="Pratinjau foto riwayat penerimaan"
                @keydown.esc="closeHistoryPreview"
                class="fixed inset-0 z-[80] flex flex-col bg-slate-950/95"
                @click.self="closeHistoryPreview"
            >
                <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-900 border-b border-white/10 text-white">
                    <div class="min-w-0 flex items-center gap-2.5">
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-700 text-xs font-extrabold shrink-0">
                            {{ previewContext.index + 1 }} / {{ previewContext.item.dokumentasi_files.length }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs sm:text-sm font-bold truncate">
                                {{ previewContext.item.nama_barang }}
                            </p>
                            <p class="text-[11px] text-slate-300 truncate">
                                {{ formatWaktuWita(previewContext.item.waktu_terima) }} &bull; {{ activePreviewFile.original_name }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeHistoryPreview"
                        aria-label="Tutup pratinjau foto"
                        class="h-8 w-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer shrink-0"
                        title="Tutup Pratinjau (Esc)"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div
                    class="relative flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0"
                    @click.self="closeHistoryPreview"
                >
                    <button
                        v-if="previewContext.item.dokumentasi_files.length > 1"
                        type="button"
                        aria-label="Foto sebelumnya"
                        @click.stop="prevHistoryPreview"
                        class="absolute left-2 sm:left-6 z-10 h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
                    >
                        <ChevronLeft class="h-5 w-5" />
                    </button>

                    <img
                        :src="activePreviewFile.stream_url"
                        :alt="activePreviewFile.original_name"
                        width="1200"
                        height="900"
                        class="max-h-full max-w-full object-contain rounded-xl shadow-lg border border-white/10 select-none"
                    />

                    <button
                        v-if="previewContext.item.dokumentasi_files.length > 1"
                        type="button"
                        aria-label="Foto berikutnya"
                        @click.stop="nextHistoryPreview"
                        class="absolute right-2 sm:right-6 z-10 h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
                    >
                        <ChevronRight class="h-5 w-5" />
                    </button>
                </div>

                <div
                    v-if="previewContext.item.dokumentasi_files.length > 1"
                    class="px-4 py-3 bg-slate-900 border-t border-white/10 flex items-center justify-center gap-2 overflow-x-auto"
                >
                    <button
                        v-for="(thumb, tIdx) in previewContext.item.dokumentasi_files"
                        :key="thumb.uuid"
                        type="button"
                        :aria-label="`Pilih foto ${tIdx + 1}`"
                        @click="previewContext.index = tIdx"
                        :class="[
                            'h-12 w-16 rounded-lg overflow-hidden border-2 transition-all shrink-0 cursor-pointer',
                            tIdx === previewContext.index
                                ? 'border-emerald-400 ring-2 ring-emerald-400/40 scale-105'
                                : 'border-white/20 opacity-60 hover:opacity-100',
                        ]"
                    >
                        <img :src="thumb.stream_url" :alt="thumb.original_name" width="64" height="48" class="w-full h-full object-cover" />
                    </button>
                </div>
            </div>
        </Teleport>
    </div>
</template>
