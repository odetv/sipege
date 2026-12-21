<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import Button from "@/Components/ui/Button.vue";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import {
    Image as ImageIcon,
    Upload,
    Camera,
    Trash2,
    AlertTriangle,
    Loader2,
    CheckCircle2,
    Minimize2,
    X,
    ZoomIn,
    ChevronLeft,
    ChevronRight,
} from "lucide-vue-next";
import { formatTanggalIndo } from "@/Services/exportLaporanMingguanHelper";
import {
    MAX_PHOTO_SIZE_BYTES,
    MIN_PHOTO_COUNT,
    MAX_PHOTO_COUNT,
    formatFileSize,
    formatEtaText,
    compressImageFile,
    compressAndReplaceStoredPhoto,
} from "@/Services/imageCompressionHelper";

const props = defineProps({
    workOrder: {
        type: Object,
        required: true,
    },
    showStoredOfferBanner: {
        type: Boolean,
        default: true,
    },
    gridColsClass: {
        type: String,
        default: "grid-cols-2 sm:grid-cols-4",
    },
    minPhotos: {
        type: Number,
        default: MIN_PHOTO_COUNT,
    },
    maxPhotos: {
        type: Number,
        default: MAX_PHOTO_COUNT,
    },
    enableCamera: {
        type: Boolean,
        default: false,
    },
    uploadRouteName: {
        type: String,
        default: "laporan.mingguan.dokumentasi.upload",
    },
    replaceRouteName: {
        type: String,
        default: "laporan.mingguan.dokumentasi.replace-compressed",
    },
    deleteRouteName: {
        type: String,
        default: "laporan.mingguan.dokumentasi.destroy",
    },
    itemTitle: {
        type: String,
        default: "Dokumentasi",
    },
    itemSubtitle: {
        type: String,
        default: "Wajib min. 4 foto • Maks. 8 foto • Maks. 100 KB/foto (termasuk foto menu)",
    },
    itemCode: {
        type: String,
        default: "",
    },
    itemDate: {
        type: String,
        default: "",
    },
    readOnly: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["files-changed"]);

const isUploading = ref(false);
const deletingFileUuid = ref(null);
const isDeletingAll = ref(false);
const confirmDeleteAllModal = ref(false);
const isDraggingOver = ref(false);
const localError = ref("");
const localSuccess = ref("");
const isCompressing = ref(false);
const compressionPrompt = ref(null);
const compressingStoredUuid = ref(null);
const isCompressingAllStored = ref(false);
const storedCompressionModal = ref(false);
const previewIndex = ref(null);
const operationProgress = ref(null);

function setOperationProgress({
    tone = "blue",
    phase,
    current,
    total,
    fileName = "",
    ratio = 0,
    startedAt = null,
}) {
    const clampedRatio = Math.max(0, Math.min(1, Number(ratio || 0)));
    operationProgress.value = {
        tone,
        phase,
        current,
        total,
        fileName,
        percent: Math.round(clampedRatio * 100),
        etaText: formatEtaText(startedAt, clampedRatio),
    };
}

const files = computed(() => props.workOrder?.dokumentasi_files || []);
const effectiveMinPhotos = computed(() => Number(props.minPhotos ?? MIN_PHOTO_COUNT));
const effectiveMaxPhotos = computed(() => Number(props.maxPhotos ?? MAX_PHOTO_COUNT));
const displayItemCode = computed(() => props.itemCode || props.workOrder?.nomor_wo || "");
const displayItemDate = computed(() => props.itemDate || props.workOrder?.tanggal_distribusi || "");
const showCameraModal = ref(false);
const nativeCameraInputRef = ref(null);
const isPanelBusy = computed(
    () =>
        isUploading.value ||
        isCompressing.value ||
        isDeletingAll.value ||
        isCompressingAllStored.value,
);
const oversizedStoredFiles = computed(() =>
    files.value.filter((f) => Number(f.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES),
);
const activePreviewFoto = computed(() => {
    if (previewIndex.value === null) return null;
    return files.value[previewIndex.value] || null;
});

function notifyFilesChanged() {
    emit("files-changed", props.workOrder?.dokumentasi_files || []);
}

async function executeUploadFiles(filesToSend, compressionSummaries = []) {
    if (!filesToSend.length || !props.workOrder) return;

    isUploading.value = true;
    localError.value = "";
    let uploadedCount = 0;
    const total = filesToSend.length;
    const startedAt = Date.now();

    try {
        for (let idx = 0; idx < total; idx++) {
            const file = filesToSend[idx];
            if (file.size > MAX_PHOTO_SIZE_BYTES) {
                throw new Error(
                    `Ukuran foto "${file.name}" (${formatFileSize(file.size)}) melebihi batas maksimal 100 KB.`,
                );
            }

            setOperationProgress({
                tone: "blue",
                phase: "Mengunggah foto",
                current: idx + 1,
                total,
                fileName: file.name,
                ratio: idx / total,
                startedAt,
            });

            const formData = new FormData();
            formData.append("file", file);

            const { data: json } = await window.axios.post(
                route(props.uploadRouteName, props.workOrder.id),
                formData,
                {
                    headers: { "Content-Type": "multipart/form-data" },
                    onUploadProgress: (progressEvent) => {
                        const fileFraction = progressEvent.total
                            ? Math.min(0.95, progressEvent.loaded / progressEvent.total)
                            : 0.45;
                        setOperationProgress({
                            tone: "blue",
                            phase: "Mengunggah foto",
                            current: idx + 1,
                            total,
                            fileName: file.name,
                            ratio: (idx + fileFraction) / total,
                            startedAt,
                        });
                    },
                },
            );

            if (!json?.success) {
                throw new Error(
                    json?.message || "Gagal mengunggah foto dokumentasi.",
                );
            }

            if (!Array.isArray(props.workOrder.dokumentasi_files)) {
                props.workOrder.dokumentasi_files = [];
            }
            props.workOrder.dokumentasi_files.push(json.file);
            uploadedCount++;

            setOperationProgress({
                tone: "blue",
                phase: "Mengunggah foto",
                current: idx + 1,
                total,
                fileName: file.name,
                ratio: (idx + 1) / total,
                startedAt,
            });
        }

        if (compressionSummaries.length > 0) {
            localSuccess.value = `${uploadedCount} foto berhasil diunggah (terkompresi: ${compressionSummaries.join(", ")}).`;
        } else if (uploadedCount > 0) {
            localSuccess.value = `${uploadedCount} foto dokumentasi berhasil diunggah.`;
        }
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal mengunggah foto.";
    } finally {
        isUploading.value = false;
        operationProgress.value = null;
    }
}

async function processRawFiles(rawFiles) {
    const imageFiles = Array.from(rawFiles || []).filter(
        (f) =>
            ["image/jpeg", "image/png", "image/webp"].includes(f.type) ||
            /\.(jpe?g|png|webp)$/i.test(f.name || ""),
    );
    if (!imageFiles.length) {
        localError.value =
            "Harap pilih atau jatuhkan berkas gambar (JPG, PNG, atau WEBP).";
        return;
    }

    localError.value = "";
    localSuccess.value = "";

    const remaining = Math.max(0, effectiveMaxPhotos.value - files.value.length);
    if (remaining === 0) {
        localError.value = `Maksimal ${effectiveMaxPhotos.value} foto sudah tercapai.`;
        return;
    }

    const filesToUpload = imageFiles.slice(0, remaining);
    if (imageFiles.length > remaining) {
        localError.value = `Hanya ${remaining} foto pertama yang diproses karena batas maksimal ${effectiveMaxPhotos.value} foto.`;
    }

    const validFiles = filesToUpload.filter(
        (f) => f.size <= MAX_PHOTO_SIZE_BYTES,
    );
    const oversizedFiles = filesToUpload.filter(
        (f) => f.size > MAX_PHOTO_SIZE_BYTES,
    );

    if (oversizedFiles.length > 0) {
        compressionPrompt.value = {
            validFiles,
            oversizedFiles,
        };
        return;
    }

    await executeUploadFiles(validFiles);
}

async function confirmCompressAndUpload() {
    const promptData = compressionPrompt.value;
    if (!promptData || isCompressing.value) return;

    isCompressing.value = true;
    localError.value = "";
    localSuccess.value = "";

    const totalCompress = promptData.oversizedFiles.length;
    const startedAt = Date.now();

    try {
        const compressedFiles = [];
        const summaries = [];
        for (let idx = 0; idx < totalCompress; idx++) {
            const rawFile = promptData.oversizedFiles[idx];
            setOperationProgress({
                tone: "amber",
                phase: "Mengompres foto ke ≤ 100 KB",
                current: idx + 1,
                total: totalCompress,
                fileName: rawFile.name,
                ratio: (idx + 0.25) / totalCompress,
                startedAt,
            });
            const res = await compressImageFile(rawFile, MAX_PHOTO_SIZE_BYTES);
            compressedFiles.push(res.file);
            summaries.push(
                `${rawFile.name} (${formatFileSize(res.originalSize)} menjadi ${formatFileSize(res.finalSize)})`,
            );
            setOperationProgress({
                tone: "amber",
                phase: "Mengompres foto ke ≤ 100 KB",
                current: idx + 1,
                total: totalCompress,
                fileName: rawFile.name,
                ratio: (idx + 1) / totalCompress,
                startedAt,
            });
        }

        const allReadyFiles = [...promptData.validFiles, ...compressedFiles];
        compressionPrompt.value = null;
        isCompressing.value = false;

        await executeUploadFiles(allReadyFiles, summaries);
    } catch (err) {
        localError.value = err?.message || "Gagal mengompresi foto.";
        compressionPrompt.value = null;
        operationProgress.value = null;
        isCompressing.value = false;
    }
}

async function skipOversizedAndUploadValid() {
    const promptData = compressionPrompt.value;
    if (!promptData || isCompressing.value) return;
    const { validFiles } = promptData;
    compressionPrompt.value = null;
    if (validFiles.length > 0) {
        await executeUploadFiles(validFiles);
    }
}

function cancelCompressionPrompt() {
    if (isCompressing.value) return;
    compressionPrompt.value = null;
}

async function handleCompressSingleStored(foto) {
    if (compressingStoredUuid.value || isCompressingAllStored.value) return;
    compressingStoredUuid.value = foto.uuid;
    localError.value = "";
    localSuccess.value = "";
    try {
        const result = await compressAndReplaceStoredPhoto(
            props.workOrder,
            foto,
            MAX_PHOTO_SIZE_BYTES,
            props.replaceRouteName,
        );
        localSuccess.value = `Foto "${result.name}" berhasil dikompresi (${formatFileSize(result.originalSize)} menjadi ${formatFileSize(result.finalSize)}) dan disimpan ulang.`;
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal mengompresi foto tersimpan.";
    } finally {
        compressingStoredUuid.value = null;
    }
}

async function handleCompressAllStored() {
    if (isCompressingAllStored.value || oversizedStoredFiles.value.length === 0)
        return;
    isCompressingAllStored.value = true;
    localError.value = "";
    localSuccess.value = "";

    const targets = [...oversizedStoredFiles.value];
    const total = targets.length;
    const startedAt = Date.now();
    let totalBefore = 0;
    let totalAfter = 0;
    let successCount = 0;

    try {
        for (let idx = 0; idx < total; idx++) {
            const foto = targets[idx];
            compressingStoredUuid.value = foto.uuid;
            setOperationProgress({
                tone: "sky",
                phase: "Mengompres & mengganti foto tersimpan",
                current: idx + 1,
                total,
                fileName: foto.original_name,
                ratio: (idx + 0.25) / total,
                startedAt,
            });
            const res = await compressAndReplaceStoredPhoto(
                props.workOrder,
                foto,
                MAX_PHOTO_SIZE_BYTES,
                props.replaceRouteName,
            );
            totalBefore += res.originalSize;
            totalAfter += res.finalSize;
            successCount++;
            setOperationProgress({
                tone: "sky",
                phase: "Mengompres & mengganti foto tersimpan",
                current: idx + 1,
                total,
                fileName: foto.original_name,
                ratio: (idx + 1) / total,
                startedAt,
            });
        }
        storedCompressionModal.value = false;
        localSuccess.value = `${successCount} foto tersimpan berhasil dikompresi (${formatFileSize(totalBefore)} menjadi ${formatFileSize(totalAfter)}) untuk menghemat ruang penyimpanan.`;
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Sebagian foto gagal dikompresi.";
    } finally {
        compressingStoredUuid.value = null;
        isCompressingAllStored.value = false;
        operationProgress.value = null;
    }
}

async function handleFileInputChange(event) {
    if (isPanelBusy.value) {
        if (event.target) event.target.value = "";
        return;
    }
    const selected = event.target?.files;
    if (selected?.length) {
        await processRawFiles(selected);
    }
    if (event.target) event.target.value = "";
}

function handleDragEnter() {
    if (isPanelBusy.value || files.value.length >= effectiveMaxPhotos.value) return;
    isDraggingOver.value = true;
}

function handleDragOver() {
    if (isPanelBusy.value || files.value.length >= effectiveMaxPhotos.value) return;
    if (!isDraggingOver.value) isDraggingOver.value = true;
}

function handleDragLeave(event) {
    if (!event.currentTarget?.contains(event.relatedTarget)) {
        isDraggingOver.value = false;
    }
}

async function handleDrop(event) {
    isDraggingOver.value = false;
    if (isPanelBusy.value || files.value.length >= effectiveMaxPhotos.value) return;
    const dropped = event.dataTransfer?.files;
    if (dropped?.length) {
        await processRawFiles(dropped);
    }
}

function openCameraCapture() {
    if (isPanelBusy.value || files.value.length >= effectiveMaxPhotos.value) return;
    const isCoarsePointer = typeof window !== "undefined" && window.matchMedia?.("(pointer: coarse)")?.matches;
    if (isCoarsePointer || !navigator.mediaDevices?.getUserMedia) {
        nativeCameraInputRef.value?.click();
        return;
    }
    showCameraModal.value = true;
}

async function handleCapturedCameraFile(file) {
    if (file) {
        await processRawFiles([file]);
    }
}

async function handleDeletePhoto(uuid) {
    deletingFileUuid.value = uuid;
    localError.value = "";
    localSuccess.value = "";
    try {
        const { data: json } = await window.axios.delete(
            route(props.deleteRouteName, uuid),
        );
        if (!json?.success) {
            throw new Error(json?.message || "Gagal menghapus foto.");
        }
        props.workOrder.dokumentasi_files = files.value.filter(
            (f) => f.uuid !== uuid,
        );
        if (previewIndex.value !== null) {
            if (files.value.length === 0) {
                previewIndex.value = null;
            } else if (previewIndex.value >= files.value.length) {
                previewIndex.value = files.value.length - 1;
            }
        }
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal menghapus foto.";
    } finally {
        deletingFileUuid.value = null;
    }
}

async function handleDeleteAllPhotos() {
    if (isDeletingAll.value || files.value.length === 0 || !props.workOrder) return;
    const targets = [...files.value];
    confirmDeleteAllModal.value = false;
    isDeletingAll.value = true;
    localError.value = "";
    localSuccess.value = "";

    const total = targets.length;
    const startedAt = Date.now();
    let removedCount = 0;

    try {
        for (let idx = 0; idx < total; idx++) {
            const foto = targets[idx];
            deletingFileUuid.value = foto.uuid;
            setOperationProgress({
                tone: "rose",
                phase: "Menghapus foto",
                current: idx + 1,
                total,
                fileName: foto.original_name,
                ratio: (idx + 0.25) / total,
                startedAt,
            });

            const { data: json } = await window.axios.delete(
                route(props.deleteRouteName, foto.uuid),
            );
            if (!json?.success) {
                throw new Error(json?.message || `Gagal menghapus foto "${foto.original_name}".`);
            }

            props.workOrder.dokumentasi_files = files.value.filter(
                (f) => f.uuid !== foto.uuid,
            );
            removedCount++;
            setOperationProgress({
                tone: "rose",
                phase: "Menghapus foto",
                current: idx + 1,
                total,
                fileName: foto.original_name,
                ratio: (idx + 1) / total,
                startedAt,
            });
        }

        previewIndex.value = null;
        localSuccess.value = `${removedCount} foto dokumentasi berhasil dihapus.`;
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal menghapus semua foto.";
        notifyFilesChanged();
    } finally {
        deletingFileUuid.value = null;
        isDeletingAll.value = false;
        operationProgress.value = null;
    }
}

function openPreview(idx) {
    if (!files.value.length) return;
    previewIndex.value = idx;
}

function closePreview() {
    previewIndex.value = null;
}

function prevPreview() {
    if (previewIndex.value === null || files.value.length <= 1) return;
    previewIndex.value =
        (previewIndex.value - 1 + files.value.length) % files.value.length;
}

function nextPreview() {
    if (previewIndex.value === null || files.value.length <= 1) return;
    previewIndex.value = (previewIndex.value + 1) % files.value.length;
}

function handleKeydown(e) {
    if (previewIndex.value === null) return;
    if (e.key === "Escape") closePreview();
    else if (e.key === "ArrowLeft") prevPreview();
    else if (e.key === "ArrowRight") nextPreview();
}

onMounted(() => {
    window.addEventListener("keydown", handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener("keydown", handleKeydown);
});

import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";
const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();
</script>

<template>
    <div class="space-y-2.5">
        <!-- Header Dokumentasi -->
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0 flex items-center gap-2 flex-wrap">
                <span
                    class="text-xs font-bold text-slate-700"
                >
                    {{ itemTitle }} ({{ files.length }}/{{ effectiveMaxPhotos }})
                </span>
                <span
                    v-if="files.length >= effectiveMinPhotos"
                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold"
                >
                    <CheckCircle2 class="h-2.5 w-2.5" />
                    Terpenuhi
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold"
                >
                    Kurang {{ effectiveMinPhotos - files.length }} Foto
                </span>
            </div>

            <div v-if="!readOnly" class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                <button
                    v-if="files.length > 0"
                    type="button"
                    @click="confirmDeleteAllModal = true"
                    :disabled="isPanelBusy"
                    title="Hapus semua foto"
                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition-colors cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:border-slate-200 disabled:cursor-not-allowed"
                >
                    <Loader2 v-if="isDeletingAll" class="h-3 w-3 animate-spin" />
                    <Trash2 v-else class="h-3 w-3" />
                    <span>Hapus Semua</span>
                </button>

                <button
                    v-if="enableCamera"
                    type="button"
                    @click="openCameraCapture"
                    :disabled="isPanelBusy || files.length >= effectiveMaxPhotos"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors cursor-pointer shrink-0 disabled:bg-slate-100 disabled:text-slate-400 disabled:border-slate-200 disabled:cursor-not-allowed"
                >
                    <Camera class="h-3 w-3" />
                    <span>Foto Langsung</span>
                </button>
                <input
                    v-if="enableCamera"
                    ref="nativeCameraInputRef"
                    type="file"
                    accept="image/*"
                    capture="environment"
                    class="hidden"
                    :disabled="isPanelBusy || files.length >= effectiveMaxPhotos"
                    @change="handleFileInputChange"
                />

                <label
                    :aria-disabled="isPanelBusy || files.length >= effectiveMaxPhotos"
                    :class="[
                        'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition-colors shrink-0',
                        isPanelBusy || files.length >= effectiveMaxPhotos
                            ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed opacity-75'
                            : 'bg-blue-50 hover:bg-blue-100 text-blue-700 border-blue-200 cursor-pointer',
                    ]"
                >
                    <Loader2 v-if="isUploading || isCompressing" class="h-3 w-3 animate-spin" />
                    <Upload v-else class="h-3 w-3" />
                    <span>{{
                        isUploading || isCompressing
                            ? "Mengunggah..."
                            : files.length >= effectiveMaxPhotos
                              ? `Maksimal ${effectiveMaxPhotos}`
                              : enableCamera
                                ? "Pilih Galeri"
                                : "Pilih Foto"
                    }}</span>
                    <input
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        multiple
                        class="hidden"
                        :disabled="isPanelBusy || files.length >= effectiveMaxPhotos"
                        @change="handleFileInputChange"
                    />
                </label>
            </div>
        </div>

        <!-- Inline Alert Feedback -->
        <div
            v-if="localSuccess && !localError"
            class="rounded-xl bg-emerald-50 border border-emerald-200 px-3 py-2 text-[11px] font-semibold text-emerald-800 flex items-center justify-between gap-2"
        >
            <div class="flex items-center gap-1.5 min-w-0">
                <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                <span class="truncate">{{ localSuccess }}</span>
            </div>
            <button
                type="button"
                @click="localSuccess = ''"
                aria-label="Tutup pesan sukses"
                class="text-emerald-700 hover:text-emerald-900 cursor-pointer shrink-0"
            >
                <X class="h-3 w-3" />
            </button>
        </div>

        <div
            v-if="localError"
            class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-[11px] font-semibold text-rose-700 flex items-center justify-between gap-2"
        >
            <div class="flex items-center gap-1.5 min-w-0">
                <AlertTriangle class="h-3.5 w-3.5 shrink-0" />
                <span>{{ localError }}</span>
            </div>
            <button
                type="button"
                @click="localError = ''"
                aria-label="Tutup pesan galat"
                class="text-rose-700 hover:text-rose-900 cursor-pointer shrink-0"
            >
                <X class="h-3 w-3" />
            </button>
        </div>

        <!-- Indikator Proses & Estimasi (Upload / Kompres / Hapus Semua) -->
        <div
            v-if="operationProgress"
            :class="[
                'rounded-xl border px-3 py-2.5 space-y-1.5',
                operationProgress.tone === 'rose'
                    ? 'bg-rose-50 border-rose-200 text-rose-900'
                    : operationProgress.tone === 'amber'
                      ? 'bg-amber-50 border-amber-200 text-amber-900'
                      : operationProgress.tone === 'sky'
                        ? 'bg-sky-50 border-sky-200 text-sky-900'
                        : 'bg-blue-50 border-blue-200 text-blue-950',
            ]"
        >
            <div class="flex items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-1.5 min-w-0 font-bold">
                    <Loader2 class="h-3.5 w-3.5 animate-spin shrink-0" />
                    <span class="truncate">
                        {{ operationProgress.phase }} ({{ operationProgress.current }}/{{ operationProgress.total }})
                    </span>
                </div>
                <span class="font-extrabold tabular-nums shrink-0">
                    {{ operationProgress.percent }}%
                </span>
            </div>
            <div class="h-1.5 w-full rounded-md bg-white overflow-hidden border border-black/5">
                <div
                    :class="[
                        'h-full transition-all duration-200 rounded-md',
                        operationProgress.tone === 'rose'
                            ? 'bg-rose-600'
                            : operationProgress.tone === 'amber'
                              ? 'bg-amber-600'
                              : operationProgress.tone === 'sky'
                                ? 'bg-sky-600'
                                : 'bg-blue-600',
                    ]"
                    :style="{ width: `${operationProgress.percent}%` }"
                ></div>
            </div>
            <div class="flex items-center justify-between gap-2 text-[10px] opacity-80">
                <span class="truncate">{{ operationProgress.fileName }}</span>
                <span class="shrink-0 font-semibold">{{ operationProgress.etaText }}</span>
            </div>
        </div>

        <!-- Penawaran Kompresi Foto Tersimpan (> 100 KB) untuk WO ini -->
        <div
            v-if="!readOnly && showStoredOfferBanner && oversizedStoredFiles.length > 0"
            class="rounded-xl bg-sky-50 border border-sky-200/90 px-3 py-2.5 text-[11px] text-sky-950 flex flex-wrap items-center justify-between gap-2"
        >
            <div class="flex items-start gap-2 min-w-0">
                <Minimize2 class="h-3.5 w-3.5 text-sky-700 shrink-0 mt-0.5" />
                <span>
                    Terdapat
                    <strong>{{ oversizedStoredFiles.length }} foto tersimpan</strong>
                    &gt; 100 KB. Kompres agar penyimpanan lebih hemat.
                </span>
            </div>
            <Button
                type="button"
                @click="storedCompressionModal = true"
                :disabled="isCompressingAllStored"
                class="h-7 px-2.5 rounded-lg text-[11px] font-bold gap-1 shrink-0 cursor-pointer bg-sky-700 hover:bg-sky-800 text-white"
            >
                <Loader2
                    v-if="isCompressingAllStored"
                    class="h-3 w-3 animate-spin"
                />
                <Minimize2 v-else class="h-3 w-3" />
                <span>Tinjau &amp; Kompres</span>
            </Button>
        </div>

        <!-- Dropzone Drag & Drop + Grid Thumbnail -->
        <div
            @dragenter.prevent="!readOnly && handleDragEnter($event)"
            @dragover.prevent="!readOnly && handleDragOver($event)"
            @dragleave.prevent="!readOnly && handleDragLeave($event)"
            @drop.prevent="!readOnly && handleDrop($event)"
            :class="[
                'rounded-xl p-2.5 transition-all space-y-2',
                readOnly
                    ? 'border border-slate-200 bg-slate-50/50'
                    : [
                          'border-2 border-dashed',
                          isDraggingOver
                              ? 'border-blue-500 bg-blue-50/80 ring-2 ring-blue-400/30'
                              : files.length < effectiveMinPhotos
                                ? 'border-amber-300/90 bg-amber-50/30'
                                : 'border-slate-200 bg-slate-50/50',
                      ],
            ]"
        >
            <div
                v-if="files.length > 0"
                :class="['grid gap-2', gridColsClass]"
            >
                <div
                    v-for="(foto, fIdx) in files"
                    :key="foto.uuid"
                    :class="[
                        'relative aspect-[4/3] rounded-lg overflow-hidden border bg-slate-100 group',
                        Number(foto.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES
                            ? 'border-amber-400 ring-1 ring-amber-300'
                            : 'border-slate-200',
                    ]"
                >
                    <button
                        type="button"
                        @click="openPreview(fIdx)"
                        :aria-label="`Pratinjau foto ${foto.original_name}`"
                        title="Klik untuk pratinjau foto"
                        class="w-full h-full block cursor-zoom-in relative"
                    >
                        <div
                            v-if="isMediaPending(foto.stream_url)"
                            class="absolute inset-0 bg-slate-200 flex items-center justify-center"
                        >
                            <Camera class="h-5 w-5 text-slate-600" />
                        </div>
                        <img
                            :ref="(el) => syncCachedMediaEl(el, foto.stream_url)"
                            :src="foto.stream_url"
                            :alt="foto.original_name"
                            width="240"
                            height="180"
                            loading="lazy"
                            decoding="async"
                            :class="[
                                'w-full h-full object-cover transition-all duration-200 group-hover:scale-105',
                                isMediaPending(foto.stream_url) ? 'opacity-0' : 'opacity-100',
                            ]"
                            @load="markMediaLoaded(foto.stream_url)"
                            @error="markMediaError(foto.stream_url)"
                        />
                        <div
                            class="pointer-events-none absolute inset-0 bg-slate-900/0 group-hover:bg-slate-900/20 transition-colors flex items-center justify-center"
                        >
                            <span
                                class="opacity-0 group-hover:opacity-100 transition-opacity h-7 w-7 rounded-md bg-slate-900/75 text-white flex items-center justify-center shadow-sm"
                            >
                                <ZoomIn class="h-3.5 w-3.5" />
                            </span>
                        </div>
                    </button>
                    <span
                        v-if="foto.size_bytes"
                        :class="[
                            'pointer-events-none absolute bottom-1 left-1 px-1.5 py-0.5 rounded text-[9px] font-bold',
                            Number(foto.size_bytes) > MAX_PHOTO_SIZE_BYTES
                                ? 'bg-amber-700 text-white'
                                : 'bg-slate-900/80 text-white',
                        ]"
                    >
                        {{ formatFileSize(foto.size_bytes) }}
                    </span>
                    <button
                        v-if="!readOnly && Number(foto.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES"
                        type="button"
                        @click.stop="handleCompressSingleStored(foto)"
                        :disabled="
                            isPanelBusy ||
                            compressingStoredUuid === foto.uuid
                        "
                        title="Kompres foto ke <= 100 KB"
                        class="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-sky-700 hover:bg-sky-800 text-white text-[9px] font-bold inline-flex items-center gap-1 cursor-pointer shadow-xs disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Loader2
                            v-if="compressingStoredUuid === foto.uuid"
                            class="h-2.5 w-2.5 animate-spin"
                        />
                        <Minimize2 v-else class="h-2.5 w-2.5" />
                        <span>Kompres</span>
                    </button>
                    <button
                        v-if="!readOnly"
                        type="button"
                        @click.stop="handleDeletePhoto(foto.uuid)"
                        aria-label="Hapus foto dokumentasi"
                        :disabled="isPanelBusy || deletingFileUuid === foto.uuid"
                        title="Hapus Foto"
                        class="absolute top-1 right-1 h-6 w-6 rounded-md bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 focus-visible:opacity-100 transition-opacity cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        <Trash2 class="h-3 w-3" />
                    </button>
                </div>
            </div>

            <div
                v-if="readOnly && files.length === 0"
                class="py-4 text-center text-xs text-slate-600 italic"
            >
                Belum ada foto bukti penerimaan yang diunggah.
            </div>
            <p
                v-else-if="readOnly"
                class="text-[11px] text-slate-600 text-center"
            >
                {{ itemSubtitle }}
            </p>

            <label
                v-if="!readOnly && files.length < effectiveMaxPhotos"
                :aria-disabled="isPanelBusy"
                :class="[
                    'flex flex-col items-center justify-center py-2.5 px-3 rounded-lg text-center transition-colors',
                    isPanelBusy
                        ? 'text-slate-500 cursor-not-allowed opacity-70'
                        : isDraggingOver
                          ? 'text-blue-700 cursor-pointer'
                          : 'text-slate-600 hover:text-blue-700 hover:bg-white/80 cursor-pointer',
                ]"
            >
                <div class="flex items-center gap-1.5 text-[11px] font-semibold">
                    <Loader2
                        v-if="isUploading || isCompressing"
                        class="h-3.5 w-3.5 animate-spin text-blue-600"
                    />
                    <ImageIcon v-else class="h-3.5 w-3.5 text-slate-600" />
                    <span>
                        {{
                            isUploading || isCompressing
                                ? "Sedang memproses unggahan foto..."
                                : isDraggingOver
                                  ? "Lepaskan foto di sini untuk mengunggah..."
                                  : "Tarik & lepas foto ke sini atau klik untuk unggah"
                        }}
                    </span>
                </div>
                <span class="text-[10.5px] text-slate-600 mt-0.5">
                    {{ itemSubtitle }}
                </span>
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    multiple
                    class="hidden"
                    :disabled="isPanelBusy"
                    @change="handleFileInputChange"
                />
            </label>
        </div>

        <!-- MODAL KONFIRMASI KOMPRESI FOTO BARU (> 100 KB) -->
        <Teleport to="body">
            <div
                v-if="compressionPrompt"
                role="dialog"
                aria-modal="true"
                aria-labelledby="wo-dok-compress-title"
                @keydown.esc="cancelCompressionPrompt"
                class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/60 p-4"
                @click.self="cancelCompressionPrompt"
            >
                <div
                    class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden"
                >
                    <div
                        class="px-5 py-4 bg-amber-50/80 border-b border-amber-200/70 flex items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div
                                class="h-9 w-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0"
                            >
                                <AlertTriangle class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 id="wo-dok-compress-title" class="text-sm font-extrabold text-slate-900">
                                    Ukuran Foto Melebihi 100 KB
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Maksimal ukuran tiap foto adalah
                                    <strong>100 KB</strong> agar penyimpanan
                                    tetap hemat. Kompres foto secara otomatis
                                    sebelum diunggah?
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="cancelCompressionPrompt"
                            aria-label="Tutup dialog kompresi foto"
                            :disabled="isCompressing"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-3">
                        <div
                            class="space-y-1.5 max-h-48 overflow-y-auto pr-1"
                        >
                            <div
                                v-for="(file, idx) in compressionPrompt.oversizedFiles"
                                :key="idx"
                                class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
                            >
                                <span
                                    class="font-medium text-slate-800 truncate"
                                    >{{ file.name }}</span
                                >
                                <span
                                    class="shrink-0 rounded-full bg-rose-100 text-rose-700 px-2 py-0.5 text-[10px] font-bold"
                                >
                                    {{ formatFileSize(file.size) }}
                                </span>
                            </div>
                        </div>

                        <p
                            v-if="compressionPrompt.validFiles.length > 0"
                            class="text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2 font-medium"
                        >
                            Terdapat
                            {{ compressionPrompt.validFiles.length }} foto lain
                            berukuran ≤ 100 KB yang juga siap diunggah.
                        </p>

                        <p class="text-[11px] text-slate-500 leading-relaxed">
                            Sistem akan mengecilkan dimensi &amp; kualitas
                            gambar otomatis hingga ukuran masing-masing berkas
                            berada di bawah <strong>100 KB</strong>, lalu
                            langsung mengunggah versi terkompresinya.
                        </p>

                        <div
                            v-if="isCompressing && operationProgress"
                            class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 space-y-1.5 text-amber-950"
                        >
                            <div class="flex items-center justify-between gap-2 text-[11px] font-bold">
                                <span class="truncate">
                                    {{ operationProgress.phase }} ({{ operationProgress.current }}/{{ operationProgress.total }})
                                </span>
                                <span class="tabular-nums shrink-0">{{ operationProgress.percent }}%</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-white overflow-hidden">
                                <div
                                    class="h-full bg-amber-500 transition-all duration-200 rounded-full"
                                    :style="{ width: `${operationProgress.percent}%` }"
                                ></div>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[10px] text-amber-800">
                                <span class="truncate">{{ operationProgress.fileName }}</span>
                                <span class="shrink-0 font-semibold">{{ operationProgress.etaText }}</span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            @click="cancelCompressionPrompt"
                            :disabled="isCompressing"
                            class="h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Batal
                        </Button>
                        <Button
                            v-if="compressionPrompt.validFiles.length > 0"
                            type="button"
                            variant="outline"
                            @click="skipOversizedAndUploadValid"
                            :disabled="isCompressing"
                            class="h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer border-slate-300"
                        >
                            Unggah ≤ 100 KB Saja ({{
                                compressionPrompt.validFiles.length
                            }})
                        </Button>
                        <Button
                            type="button"
                            @click="confirmCompressAndUpload"
                            :disabled="isCompressing"
                            class="h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer"
                        >
                            <Loader2
                                v-if="isCompressing"
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Minimize2 v-else class="h-3.5 w-3.5" />
                            <span>{{
                                isCompressing
                                    ? "Mengompres & Mengunggah..."
                                    : "Kompres & Unggah"
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- MODAL KOMPRESI FOTO TERSIMPAN (> 100 KB) -->
        <Teleport to="body">
            <div
                v-if="
                    storedCompressionModal && oversizedStoredFiles.length > 0
                "
                role="dialog"
                aria-modal="true"
                aria-labelledby="wo-dok-stored-compress-title"
                @keydown.esc="!isCompressingAllStored && (storedCompressionModal = false)"
                class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/60 p-4"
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
                                <h3 id="wo-dok-stored-compress-title" class="text-sm font-extrabold text-slate-900">
                                    Kompres Foto Tersimpan (&gt; 100 KB)
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Ditemukan
                                    <strong
                                        >{{
                                            oversizedStoredFiles.length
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
                            aria-label="Tutup modal kompresi foto tersimpan"
                            :disabled="isCompressingAllStored"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-3">
                        <div
                            class="space-y-1.5 max-h-56 overflow-y-auto pr-1"
                        >
                            <div
                                v-for="foto in oversizedStoredFiles"
                                :key="foto.uuid"
                                class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
                            >
                                <span
                                    class="font-semibold text-slate-800 truncate"
                                    >{{ foto.original_name }}</span
                                >
                                <span
                                    class="shrink-0 rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-bold"
                                >
                                    {{ formatFileSize(foto.size_bytes) }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="isCompressingAllStored && operationProgress"
                            class="rounded-xl bg-sky-50 border border-sky-200 px-3 py-2.5 space-y-1.5 text-sky-950"
                        >
                            <div class="flex items-center justify-between gap-2 text-[11px] font-bold">
                                <span class="truncate">
                                    {{ operationProgress.phase }} ({{ operationProgress.current }}/{{ operationProgress.total }})
                                </span>
                                <span class="tabular-nums shrink-0">{{ operationProgress.percent }}%</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-white overflow-hidden">
                                <div
                                    class="h-full bg-sky-600 transition-all duration-200 rounded-full"
                                    :style="{ width: `${operationProgress.percent}%` }"
                                ></div>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[10px] text-sky-800">
                                <span class="truncate">{{ operationProgress.fileName }}</span>
                                <span class="shrink-0 font-semibold">{{ operationProgress.etaText }}</span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            @click="storedCompressionModal = false"
                            :disabled="isCompressingAllStored"
                            class="h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Nanti Saja
                        </Button>
                        <Button
                            type="button"
                            @click="handleCompressAllStored"
                            :disabled="isCompressingAllStored"
                            class="h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer bg-sky-600 hover:bg-sky-700 text-white"
                        >
                            <Loader2
                                v-if="isCompressingAllStored"
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Minimize2 v-else class="h-3.5 w-3.5" />
                            <span>{{
                                isCompressingAllStored
                                    ? "Mengompres & Menyimpan..."
                                    : `Kompres Semua (${oversizedStoredFiles.length})`
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- MODAL LIGHTBOX PRATINJAU GAMBAR DOKUMENTASI -->
        <Teleport to="body">
            <div
                v-if="previewIndex !== null && activePreviewFoto"
                data-wo-lightbox="1"
                role="dialog"
                aria-modal="true"
                aria-label="Pratinjau gambar dokumentasi"
                class="fixed inset-0 z-[80] flex flex-col bg-slate-950/95"
                @click.self="closePreview"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-900 border-b border-white/10 text-white"
                >
                    <div class="min-w-0 flex items-center gap-3">
                        <span
                            class="px-2.5 py-1 rounded-lg bg-blue-600 text-xs font-extrabold shrink-0"
                        >
                            {{ previewIndex + 1 }} / {{ files.length }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs sm:text-sm font-bold truncate">
                                {{ activePreviewFoto.original_name }}
                            </p>
                            <p class="text-[11px] text-slate-300">
                                {{
                                    formatTanggalIndo(
                                        displayItemDate,
                                    )
                                }}
                                <template v-if="displayItemCode">
                                    • {{ displayItemCode }}
                                </template>
                            </p>
                        </div>
                        <span
                            v-if="activePreviewFoto.size_bytes"
                            :class="[
                                'px-2 py-0.5 rounded-md text-[10.5px] font-bold shrink-0',
                                Number(activePreviewFoto.size_bytes) >
                                MAX_PHOTO_SIZE_BYTES
                                    ? 'bg-amber-900/60 text-amber-200 border border-amber-400/40'
                                    : 'bg-emerald-900/60 text-emerald-200 border border-emerald-400/40',
                            ]"
                        >
                            {{ formatFileSize(activePreviewFoto.size_bytes) }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <Button
                            v-if="
                                !readOnly &&
                                Number(activePreviewFoto.size_bytes || 0) >
                                MAX_PHOTO_SIZE_BYTES
                            "
                            type="button"
                            @click="
                                handleCompressSingleStored(activePreviewFoto)
                            "
                            :disabled="
                                compressingStoredUuid ===
                                    activePreviewFoto.uuid ||
                                isCompressingAllStored
                            "
                            class="h-8 px-3 rounded-lg text-xs font-bold gap-1.5 bg-sky-700 hover:bg-sky-600 text-white cursor-pointer"
                        >
                            <Loader2
                                v-if="
                                    compressingStoredUuid ===
                                    activePreviewFoto.uuid
                                "
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Minimize2 v-else class="h-3.5 w-3.5" />
                            <span>Kompres &le; 100 KB</span>
                        </Button>
                        <button
                            type="button"
                            @click="closePreview"
                            aria-label="Tutup pratinjau gambar"
                            class="h-8 w-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer transition-colors"
                            title="Tutup Pratinjau (Esc)"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <div
                    class="relative flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0"
                    @click.self="closePreview"
                >
                    <button
                        v-if="files.length > 1"
                        type="button"
                        @click.stop="prevPreview"
                        aria-label="Foto sebelumnya"
                        title="Foto Sebelumnya"
                        class="absolute left-3 sm:left-6 z-10 h-10 w-10 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition-colors"
                    >
                        <ChevronLeft class="h-5 w-5" />
                    </button>

                    <img
                        :src="activePreviewFoto.stream_url"
                        :alt="activePreviewFoto.original_name"
                        width="1200"
                        height="900"
                        class="max-h-full max-w-full object-contain rounded-xl shadow-lg border border-white/10 select-none"
                    />

                    <button
                        v-if="files.length > 1"
                        type="button"
                        @click.stop="nextPreview"
                        aria-label="Foto berikutnya"
                        title="Foto Berikutnya"
                        class="absolute right-3 sm:right-6 z-10 h-10 w-10 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition-colors"
                    >
                        <ChevronRight class="h-5 w-5" />
                    </button>
                </div>

                <div
                    v-if="files.length > 1"
                    class="px-4 py-3 bg-slate-900 border-t border-white/10 flex items-center justify-center gap-2 overflow-x-auto"
                >
                    <button
                        v-for="(thumb, tIdx) in files"
                        :key="thumb.uuid"
                        type="button"
                        :aria-label="`Lihat foto ${tIdx + 1}`"
                        @click="previewIndex = tIdx"
                        :class="[
                            'h-12 w-16 rounded-lg overflow-hidden border-2 transition-all shrink-0 cursor-pointer',
                            tIdx === previewIndex
                                ? 'border-blue-400 ring-2 ring-blue-400/40 scale-105'
                                : 'border-white/20 opacity-60 hover:opacity-100',
                        ]"
                    >
                        <img
                            :src="thumb.stream_url"
                            :alt="thumb.original_name"
                            width="64"
                            height="48"
                            loading="lazy"
                            decoding="async"
                            class="w-full h-full object-cover"
                        />
                    </button>
                </div>
            </div>
        </Teleport>

        <!-- MODAL KONFIRMASI HAPUS SEMUA FOTO DOKUMENTASI -->
        <Teleport to="body">
            <div
                v-if="confirmDeleteAllModal && files.length > 0"
                role="dialog"
                aria-modal="true"
                aria-labelledby="wo-dok-delete-all-title"
                @keydown.esc="!isDeletingAll && (confirmDeleteAllModal = false)"
                class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/60 p-4"
                @click.self="!isDeletingAll && (confirmDeleteAllModal = false)"
            >
                <div
                    class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden"
                >
                    <div
                        class="px-5 py-4 bg-rose-50/90 border-b border-rose-200/80 flex items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div
                                class="h-9 w-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0"
                            >
                                <Trash2 class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 id="wo-dok-delete-all-title" class="text-sm font-extrabold text-slate-900">
                                    Hapus Semua Foto Dokumentasi?
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Seluruh <strong>{{ files.length }} foto</strong>
                                    <template v-if="displayItemCode">
                                        pada <span class="font-mono font-semibold">{{ displayItemCode }}</span>
                                    </template>
                                    <template v-if="displayItemDate">
                                        ({{ formatTanggalIndo(displayItemDate) }})
                                    </template>
                                    akan dihapus permanen dari penyimpanan.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="confirmDeleteAllModal = false"
                            aria-label="Tutup dialog konfirmasi hapus semua foto"
                            :disabled="isDeletingAll"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div
                        class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            @click="confirmDeleteAllModal = false"
                            :disabled="isDeletingAll"
                            class="h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            @click="handleDeleteAllPhotos"
                            :disabled="isDeletingAll"
                            class="h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer bg-rose-600 hover:bg-rose-700 text-white"
                        >
                            <Loader2
                                v-if="isDeletingAll"
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Trash2 v-else class="h-3.5 w-3.5" />
                            <span>{{
                                isDeletingAll
                                    ? "Menghapus..."
                                    : `Ya, Hapus Semua (${files.length})`
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <CameraCaptureModal
            v-if="enableCamera"
            :show="showCameraModal"
            title="Ambil Foto Bukti Penerimaan"
            @close="showCameraModal = false"
            @capture="handleCapturedCameraFile"
            @fallback-file="nativeCameraInputRef?.click()"
        />
    </div>
</template>
