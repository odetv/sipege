<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import Button from "@/Components/ui/Button.vue";
import {
    Image as ImageIcon,
    Upload,
    Trash2,
    AlertTriangle,
    Loader2,
    CheckCircle2,
    Sparkles,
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

const files = computed(() => props.workOrder?.dokumentasi_files || []);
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

    try {
        for (const file of filesToSend) {
            if (file.size > MAX_PHOTO_SIZE_BYTES) {
                throw new Error(
                    `Ukuran foto "${file.name}" (${formatFileSize(file.size)}) melebihi batas maksimal 100 KB.`,
                );
            }

            const formData = new FormData();
            formData.append("file", file);

            const { data: json } = await window.axios.post(
                route("laporan.mingguan.dokumentasi.upload", props.workOrder.id),
                formData,
                {
                    headers: { "Content-Type": "multipart/form-data" },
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

    const remaining = Math.max(0, MAX_PHOTO_COUNT - files.value.length);
    if (remaining === 0) {
        localError.value = `Maksimal ${MAX_PHOTO_COUNT} foto dokumentasi per Work Order sudah tercapai.`;
        return;
    }

    const filesToUpload = imageFiles.slice(0, remaining);
    if (imageFiles.length > remaining) {
        localError.value = `Hanya ${remaining} foto pertama yang diproses karena batas maksimal ${MAX_PHOTO_COUNT} foto per Work Order.`;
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

    try {
        const compressedFiles = [];
        const summaries = [];
        for (const rawFile of promptData.oversizedFiles) {
            const res = await compressImageFile(rawFile, MAX_PHOTO_SIZE_BYTES);
            compressedFiles.push(res.file);
            summaries.push(
                `${rawFile.name} (${formatFileSize(res.originalSize)} → ${formatFileSize(res.finalSize)})`,
            );
        }

        const allReadyFiles = [...promptData.validFiles, ...compressedFiles];
        compressionPrompt.value = null;

        await executeUploadFiles(allReadyFiles, summaries);
    } catch (err) {
        localError.value = err?.message || "Gagal mengompresi foto.";
        compressionPrompt.value = null;
    } finally {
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
        );
        localSuccess.value = `Foto "${result.name}" berhasil dikompresi (${formatFileSize(result.originalSize)} → ${formatFileSize(result.finalSize)}) dan disimpan ulang.`;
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
    let totalBefore = 0;
    let totalAfter = 0;
    let successCount = 0;

    try {
        for (const foto of targets) {
            compressingStoredUuid.value = foto.uuid;
            const res = await compressAndReplaceStoredPhoto(
                props.workOrder,
                foto,
                MAX_PHOTO_SIZE_BYTES,
            );
            totalBefore += res.originalSize;
            totalAfter += res.finalSize;
            successCount++;
        }
        storedCompressionModal.value = false;
        localSuccess.value = `${successCount} foto tersimpan berhasil dikompresi (${formatFileSize(totalBefore)} → ${formatFileSize(totalAfter)}) untuk menghemat ruang penyimpanan.`;
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Sebagian foto gagal dikompresi.";
    } finally {
        compressingStoredUuid.value = null;
        isCompressingAllStored.value = false;
    }
}

async function handleFileInputChange(event) {
    const selected = event.target?.files;
    if (selected?.length) {
        await processRawFiles(selected);
    }
    if (event.target) event.target.value = "";
}

function handleDragEnter() {
    if (files.value.length >= MAX_PHOTO_COUNT) return;
    isDraggingOver.value = true;
}

function handleDragOver() {
    if (files.value.length >= MAX_PHOTO_COUNT) return;
    if (!isDraggingOver.value) isDraggingOver.value = true;
}

function handleDragLeave(event) {
    if (!event.currentTarget?.contains(event.relatedTarget)) {
        isDraggingOver.value = false;
    }
}

async function handleDrop(event) {
    isDraggingOver.value = false;
    const dropped = event.dataTransfer?.files;
    if (dropped?.length) {
        await processRawFiles(dropped);
    }
}

async function handleDeletePhoto(uuid) {
    deletingFileUuid.value = uuid;
    localError.value = "";
    localSuccess.value = "";
    try {
        const { data: json } = await window.axios.delete(
            route("laporan.mingguan.dokumentasi.destroy", uuid),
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
    isDeletingAll.value = true;
    localError.value = "";
    localSuccess.value = "";
    try {
        const { data: json } = await window.axios.delete(
            route("laporan.mingguan.dokumentasi.destroy-all", props.workOrder.id),
        );
        if (!json?.success) {
            throw new Error(json?.message || "Gagal menghapus semua foto.");
        }
        const removedCount = Number(json.deleted_count ?? files.value.length);
        props.workOrder.dokumentasi_files = [];
        previewIndex.value = null;
        confirmDeleteAllModal.value = false;
        localSuccess.value = `${removedCount} foto dokumentasi berhasil dihapus.`;
        notifyFilesChanged();
    } catch (err) {
        localError.value =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal menghapus semua foto.";
        confirmDeleteAllModal.value = false;
    } finally {
        isDeletingAll.value = false;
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
</script>

<template>
    <div class="space-y-2.5">
        <!-- Header Dokumentasi -->
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0 flex items-center gap-2 flex-wrap">
                <span
                    class="text-xs font-bold uppercase tracking-wider text-slate-400"
                >
                    Dokumentasi ({{ files.length }}/{{ MAX_PHOTO_COUNT }})
                </span>
                <span
                    v-if="files.length >= MIN_PHOTO_COUNT"
                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold"
                >
                    <CheckCircle2 class="h-2.5 w-2.5" />
                    Terpenuhi
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold"
                >
                    Kurang {{ MIN_PHOTO_COUNT - files.length }} Foto
                </span>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button
                    v-if="files.length > 0"
                    type="button"
                    @click="confirmDeleteAllModal = true"
                    :disabled="isDeletingAll || isUploading"
                    title="Hapus semua foto dokumentasi Work Order ini"
                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-50"
                >
                    <Loader2 v-if="isDeletingAll" class="h-3 w-3 animate-spin" />
                    <Trash2 v-else class="h-3 w-3" />
                    <span>Hapus Semua</span>
                </button>

                <label
                    :class="[
                        'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition-colors shrink-0',
                        files.length >= MAX_PHOTO_COUNT
                            ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                            : 'bg-blue-50 hover:bg-blue-100 text-blue-700 border-blue-200 cursor-pointer',
                    ]"
                >
                    <Loader2 v-if="isUploading" class="h-3 w-3 animate-spin" />
                    <Upload v-else class="h-3 w-3" />
                    <span>{{
                        files.length >= MAX_PHOTO_COUNT
                            ? `Maksimal ${MAX_PHOTO_COUNT}`
                            : "Pilih Foto"
                    }}</span>
                    <input
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        multiple
                        class="hidden"
                        :disabled="isUploading || files.length >= MAX_PHOTO_COUNT"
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
                class="text-emerald-600 hover:text-emerald-800 cursor-pointer shrink-0"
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
                class="text-rose-500 hover:text-rose-700 cursor-pointer shrink-0"
            >
                <X class="h-3 w-3" />
            </button>
        </div>

        <!-- Penawaran Kompresi Foto Tersimpan (> 100 KB) untuk WO ini -->
        <div
            v-if="showStoredOfferBanner && oversizedStoredFiles.length > 0"
            class="rounded-xl bg-sky-50 border border-sky-200/90 px-3 py-2.5 text-[11px] text-sky-950 flex flex-wrap items-center justify-between gap-2"
        >
            <div class="flex items-start gap-2 min-w-0">
                <Sparkles class="h-3.5 w-3.5 text-sky-600 shrink-0 mt-0.5" />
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
                class="h-7 px-2.5 rounded-lg text-[11px] font-bold gap-1 shrink-0 cursor-pointer bg-sky-600 hover:bg-sky-700 text-white"
            >
                <Loader2
                    v-if="isCompressingAllStored"
                    class="h-3 w-3 animate-spin"
                />
                <Sparkles v-else class="h-3 w-3" />
                <span>Tinjau &amp; Kompres</span>
            </Button>
        </div>

        <!-- Dropzone Drag & Drop + Grid Thumbnail -->
        <div
            @dragenter.prevent="handleDragEnter"
            @dragover.prevent="handleDragOver"
            @dragleave.prevent="handleDragLeave"
            @drop.prevent="handleDrop"
            :class="[
                'rounded-xl border-2 border-dashed p-2 transition-all space-y-2',
                isDraggingOver
                    ? 'border-blue-500 bg-blue-50/80 ring-2 ring-blue-400/30'
                    : files.length < MIN_PHOTO_COUNT
                      ? 'border-amber-300/90 bg-amber-50/30'
                      : 'border-slate-200 bg-slate-50/50',
            ]"
        >
            <div
                v-if="files.length > 0"
                :class="['grid gap-2', gridColsClass]"
            >
                <div
                    v-for="(foto, fIdx) in files"
                    :key="foto.uuid"
                    @click="openPreview(fIdx)"
                    title="Klik untuk pratinjau foto"
                    :class="[
                        'relative aspect-[4/3] rounded-lg overflow-hidden border bg-slate-100 group cursor-zoom-in',
                        Number(foto.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES
                            ? 'border-amber-400 ring-1 ring-amber-300'
                            : 'border-slate-200',
                    ]"
                >
                    <img
                        :src="foto.stream_url"
                        :alt="foto.original_name"
                        class="w-full h-full object-cover transition-transform duration-200 group-hover:scale-105"
                    />
                    <div
                        class="pointer-events-none absolute inset-0 bg-slate-900/0 group-hover:bg-slate-900/20 transition-colors flex items-center justify-center"
                    >
                        <span
                            class="opacity-0 group-hover:opacity-100 transition-opacity h-7 w-7 rounded-full bg-slate-900/70 text-white flex items-center justify-center shadow-sm"
                        >
                            <ZoomIn class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <span
                        v-if="foto.size_bytes"
                        :class="[
                            'absolute bottom-1 left-1 px-1.5 py-0.5 rounded text-[9px] font-bold backdrop-blur-xs',
                            Number(foto.size_bytes) > MAX_PHOTO_SIZE_BYTES
                                ? 'bg-amber-600/90 text-white'
                                : 'bg-slate-900/65 text-white',
                        ]"
                    >
                        {{ formatFileSize(foto.size_bytes) }}
                    </span>
                    <button
                        v-if="
                            Number(foto.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES
                        "
                        type="button"
                        @click.stop="handleCompressSingleStored(foto)"
                        :disabled="
                            compressingStoredUuid === foto.uuid ||
                            isCompressingAllStored
                        "
                        title="Kompres foto ke ≤ 100 KB"
                        class="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-sky-600/95 hover:bg-sky-700 text-white text-[9px] font-bold inline-flex items-center gap-1 cursor-pointer shadow-xs disabled:opacity-60"
                    >
                        <Loader2
                            v-if="compressingStoredUuid === foto.uuid"
                            class="h-2.5 w-2.5 animate-spin"
                        />
                        <Sparkles v-else class="h-2.5 w-2.5" />
                        <span>Kompres</span>
                    </button>
                    <button
                        type="button"
                        @click.stop="handleDeletePhoto(foto.uuid)"
                        :disabled="deletingFileUuid === foto.uuid"
                        title="Hapus Foto"
                        class="absolute top-1 right-1 h-6 w-6 rounded-md bg-rose-600/90 hover:bg-rose-700 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity cursor-pointer"
                    >
                        <Trash2 class="h-3 w-3" />
                    </button>
                </div>
            </div>

            <label
                v-if="files.length < MAX_PHOTO_COUNT"
                :class="[
                    'flex flex-col items-center justify-center py-2.5 px-3 rounded-lg text-center transition-colors cursor-pointer',
                    isDraggingOver
                        ? 'text-blue-700'
                        : 'text-slate-500 hover:text-blue-700 hover:bg-white/80',
                ]"
            >
                <div class="flex items-center gap-1.5 text-[11px] font-semibold">
                    <Loader2
                        v-if="isUploading"
                        class="h-3.5 w-3.5 animate-spin text-blue-600"
                    />
                    <ImageIcon v-else class="h-3.5 w-3.5 text-slate-400" />
                    <span>
                        {{
                            isDraggingOver
                                ? "Lepaskan foto di sini untuk mengunggah..."
                                : "Tarik & lepas foto ke sini atau klik untuk unggah"
                        }}
                    </span>
                </div>
                <span class="text-[10px] text-slate-400 mt-0.5">
                    Wajib min. 4 foto • Maks. 8 foto • Maks. 100 KB/foto (termasuk foto menu)
                </span>
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    multiple
                    class="hidden"
                    :disabled="isUploading"
                    @change="handleFileInputChange"
                />
            </label>
        </div>

        <!-- MODAL KONFIRMASI KOMPRESI FOTO BARU (> 100 KB) -->
        <Teleport to="body">
            <div
                v-if="compressionPrompt"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-4"
                @click.self="cancelCompressionPrompt"
            >
                <div
                    class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden"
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
                                <h3 class="text-sm font-extrabold text-slate-900">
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
                            :disabled="isCompressing"
                            class="text-slate-400 hover:text-slate-700 cursor-pointer disabled:opacity-50"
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
                            <Sparkles v-else class="h-3.5 w-3.5" />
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
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-4"
                @click.self="
                    !isCompressingAllStored && (storedCompressionModal = false)
                "
            >
                <div
                    class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden"
                >
                    <div
                        class="px-5 py-4 bg-sky-50/90 border-b border-sky-200/80 flex items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div
                                class="h-9 w-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0"
                            >
                                <Sparkles class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900">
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
                                    ≤ 100 KB?
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="storedCompressionModal = false"
                            :disabled="isCompressingAllStored"
                            class="text-slate-400 hover:text-slate-700 cursor-pointer disabled:opacity-50"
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
                            <Sparkles v-else class="h-3.5 w-3.5" />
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
                class="fixed inset-0 z-50 flex flex-col bg-slate-950/90 backdrop-blur-sm"
                @click.self="closePreview"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-900/70 border-b border-white/10 text-white"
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
                                        workOrder.tanggal_distribusi,
                                    )
                                }}
                                • {{ workOrder.nomor_wo }}
                            </p>
                        </div>
                        <span
                            v-if="activePreviewFoto.size_bytes"
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10.5px] font-bold shrink-0',
                                Number(activePreviewFoto.size_bytes) >
                                MAX_PHOTO_SIZE_BYTES
                                    ? 'bg-amber-500/20 text-amber-300 border border-amber-400/40'
                                    : 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40',
                            ]"
                        >
                            {{ formatFileSize(activePreviewFoto.size_bytes) }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <Button
                            v-if="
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
                            class="h-8 px-3 rounded-lg text-xs font-bold gap-1.5 bg-sky-600 hover:bg-sky-500 text-white cursor-pointer"
                        >
                            <Loader2
                                v-if="
                                    compressingStoredUuid ===
                                    activePreviewFoto.uuid
                                "
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Sparkles v-else class="h-3.5 w-3.5" />
                            <span>Kompres ≤ 100 KB</span>
                        </Button>
                        <button
                            type="button"
                            @click="closePreview"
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
                        title="Foto Sebelumnya (←)"
                        class="absolute left-3 sm:left-6 z-10 h-10 w-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center backdrop-blur-xs cursor-pointer transition-colors"
                    >
                        <ChevronLeft class="h-5 w-5" />
                    </button>

                    <img
                        :src="activePreviewFoto.stream_url"
                        :alt="activePreviewFoto.original_name"
                        class="max-h-full max-w-full object-contain rounded-xl shadow-2xl border border-white/10 select-none"
                    />

                    <button
                        v-if="files.length > 1"
                        type="button"
                        @click.stop="nextPreview"
                        title="Foto Berikutnya (→)"
                        class="absolute right-3 sm:right-6 z-10 h-10 w-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center backdrop-blur-xs cursor-pointer transition-colors"
                    >
                        <ChevronRight class="h-5 w-5" />
                    </button>
                </div>

                <div
                    v-if="files.length > 1"
                    class="px-4 py-3 bg-slate-900/70 border-t border-white/10 flex items-center justify-center gap-2 overflow-x-auto"
                >
                    <button
                        v-for="(thumb, tIdx) in files"
                        :key="thumb.uuid"
                        type="button"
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
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-4"
                @click.self="!isDeletingAll && (confirmDeleteAllModal = false)"
            >
                <div
                    class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden"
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
                                <h3 class="text-sm font-extrabold text-slate-900">
                                    Hapus Semua Foto Dokumentasi?
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Seluruh <strong>{{ files.length }} foto</strong> pada
                                    <span class="font-mono font-semibold">{{ workOrder.nomor_wo }}</span>
                                    ({{ formatTanggalIndo(workOrder.tanggal_distribusi) }}) akan dihapus permanen dari penyimpanan dan juga hilang di Laporan Harian maupun Mingguan.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="confirmDeleteAllModal = false"
                            :disabled="isDeletingAll"
                            class="text-slate-400 hover:text-slate-700 cursor-pointer disabled:opacity-50"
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
    </div>
</template>
