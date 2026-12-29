<script setup>
import { ref, computed } from "vue";
import { Camera, Upload, FileText, Eye, Trash2, Loader2, CheckCircle2, X } from "lucide-vue-next";
import { useToast } from "@/Services/toast";
import { getBuktiSlotsForKategori } from "@/Services/keuanganBuktiConfig";
import {
    KEUANGAN_MAX_PDF_BYTES,
    formatBytesReadable,
    isImageFile,
    isPdfFile,
    prepareKeuanganEvidencePdf,
    convertImagesToPdfMaxBytes,
} from "@/Services/fileCompressionHelper";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import Modal from "@/Components/Modal.vue";

const props = defineProps({
    kategori: {
        type: String,
        default: "Bahan Baku",
    },
    perluNpo: {
        type: Boolean,
        default: undefined,
    },
    slotsOverride: {
        type: Array,
        default: null,
    },
    modelValue: {
        type: Object,
        default: () => ({}),
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: "Bukti Transaksi (PDF Maks. 100 KB)",
    },
});

const emit = defineEmits(["update:modelValue"]);
const toast = useToast();

const slots = computed(() => {
    if (Array.isArray(props.slotsOverride) && props.slotsOverride.length > 0) {
        return props.slotsOverride;
    }
    return getBuktiSlotsForKategori(props.kategori, { perluNpo: props.perluNpo });
});
const processingKey = ref(null);
const cameraModalOpen = ref(false);
const cameraTargetKey = ref(null);
const cameraTargetLabel = ref("");

const MAX_PHOTOS_PER_SLOT = 4;

function getSlotState(key) {
    return props.modelValue?.[key] || { file: null, photos: [], existing: null, remove: false, previewUrl: "" };
}

function updateSlot(key, patch) {
    const current = { ...(props.modelValue || {}) };
    current[key] = { ...getSlotState(key), ...patch };
    emit("update:modelValue", current);
}

async function rebuildPhotoPdfForSlot(key, nextPhotos) {
    processingKey.value = key;
    try {
        if (!nextPhotos || nextPhotos.length === 0) {
            const state = getSlotState(key);
            if (state.previewUrl && state.previewUrl.startsWith("blob:")) {
                URL.revokeObjectURL(state.previewUrl);
            }
            updateSlot(key, {
                file: null,
                photos: [],
                previewUrl: "",
                remove: Boolean(state.existing),
            });
            return;
        }

        const result = await convertImagesToPdfMaxBytes(nextPhotos, KEUANGAN_MAX_PDF_BYTES);
        const oldPreview = getSlotState(key).previewUrl;
        if (oldPreview && oldPreview.startsWith("blob:")) {
            URL.revokeObjectURL(oldPreview);
        }
        const previewUrl = URL.createObjectURL(result.file);
        updateSlot(key, {
            file: result.file,
            photos: nextPhotos,
            remove: false,
            previewUrl,
        });
        toast.success(
            `${nextPhotos.length} foto otomatis dijadikan PDF (${formatBytesReadable(result.finalSize)}).`,
        );
    } catch (err) {
        toast.error(err?.message || "Gagal memproses foto bukti transaksi.");
    } finally {
        processingKey.value = null;
    }
}

async function handleIncomingFiles(key, rawFiles) {
    const fileList = Array.from(rawFiles || []).filter(Boolean);
    if (fileList.length === 0) return;

    const imageFiles = fileList.filter((f) => isImageFile(f));
    const pdfFiles = fileList.filter((f) => isPdfFile(f));

    if (imageFiles.length > 0 && pdfFiles.length > 0) {
        toast.error("Pilih PDF saja atau gambar saja (maks. 4 foto) dalam satu kali unggah.");
        return;
    }

    if (imageFiles.length > 0) {
        const existingPhotos = Array.isArray(getSlotState(key).photos) ? getSlotState(key).photos : [];
        const combined = [...existingPhotos, ...imageFiles];
        if (combined.length > MAX_PHOTOS_PER_SLOT) {
            toast.error(`Maksimal ${MAX_PHOTOS_PER_SLOT} foto per kolom bukti.`);
            return;
        }
        await rebuildPhotoPdfForSlot(key, combined);
        return;
    }

    const rawFile = pdfFiles[0] || fileList[0];
    processingKey.value = key;
    try {
        const result = await prepareKeuanganEvidencePdf(rawFile, KEUANGAN_MAX_PDF_BYTES);
        const oldPreview = getSlotState(key).previewUrl;
        if (oldPreview && oldPreview.startsWith("blob:")) {
            URL.revokeObjectURL(oldPreview);
        }
        const previewUrl = URL.createObjectURL(result.file);
        updateSlot(key, {
            file: result.file,
            photos: [],
            remove: false,
            previewUrl,
        });

        if (result.convertedFromImage) {
            toast.success(
                `Foto/gambar otomatis dijadikan PDF (${formatBytesReadable(result.finalSize)}).`,
            );
        } else if (result.compressed) {
            toast.success(
                `PDF dikompres dari ${formatBytesReadable(result.originalSize)} menjadi ${formatBytesReadable(result.finalSize)}.`,
            );
        } else {
            toast.success(`PDF siap diunggah (${formatBytesReadable(result.finalSize)}).`);
        }
    } catch (err) {
        toast.error(err?.message || "Gagal memproses berkas bukti transaksi.");
    } finally {
        processingKey.value = null;
    }
}

function onFileInputChange(key, event) {
    const files = event?.target?.files ? Array.from(event.target.files) : [];
    if (event?.target) event.target.value = "";
    if (files.length > 0) {
        handleIncomingFiles(key, files);
    }
}

function openCameraForSlot(slot) {
    const existingPhotos = Array.isArray(getSlotState(slot.key).photos) ? getSlotState(slot.key).photos : [];
    if (existingPhotos.length >= MAX_PHOTOS_PER_SLOT) {
        toast.warning(`Maksimal ${MAX_PHOTOS_PER_SLOT} foto untuk "${slot.label}".`);
        return;
    }
    cameraTargetKey.value = slot.key;
    cameraTargetLabel.value = `Foto ${slot.label} (${existingPhotos.length + 1}/${MAX_PHOTOS_PER_SLOT})`;
    cameraModalOpen.value = true;
}

async function onCameraCaptured(payload) {
    const key = cameraTargetKey.value;
    cameraModalOpen.value = false;
    const file = payload instanceof File ? payload : payload?.file;
    if (key && file) {
        const existingPhotos = Array.isArray(getSlotState(key).photos) ? getSlotState(key).photos : [];
        if (existingPhotos.length >= MAX_PHOTOS_PER_SLOT) {
            toast.error(`Maksimal ${MAX_PHOTOS_PER_SLOT} foto per kolom bukti.`);
            return;
        }
        await rebuildPhotoPdfForSlot(key, [...existingPhotos, file]);
    }
}

async function removePhotoAt(key, photoIdx) {
    const existingPhotos = Array.isArray(getSlotState(key).photos) ? getSlotState(key).photos : [];
    const nextPhotos = existingPhotos.filter((_, idx) => idx !== photoIdx);
    await rebuildPhotoPdfForSlot(key, nextPhotos);
}

function previewSlot(key) {
    const state = getSlotState(key);
    const url = state.previewUrl || state.existing?.url;
    if (url) {
        window.open(url, "_blank", "noopener,noreferrer");
    }
}

const showDeleteConfirmModal = ref(false);
const deleteConfirmTarget = ref({
    type: "",
    key: "",
    label: "",
    photoIdx: -1,
});

function askClearSlot(slot) {
    deleteConfirmTarget.value = {
        type: "slot",
        key: slot.key,
        label: slot.label || slot.key,
        photoIdx: -1,
    };
    showDeleteConfirmModal.value = true;
}

function askRemovePhotoAt(slot, photoIdx) {
    deleteConfirmTarget.value = {
        type: "photo",
        key: slot.key,
        label: `${slot.label || slot.key} (Foto ${photoIdx + 1})`,
        photoIdx,
    };
    showDeleteConfirmModal.value = true;
}

function closeDeleteConfirm() {
    showDeleteConfirmModal.value = false;
    deleteConfirmTarget.value = { type: "", key: "", label: "", photoIdx: -1 };
}

async function executeDeleteConfirm() {
    const target = deleteConfirmTarget.value;
    if (!target?.key) {
        closeDeleteConfirm();
        return;
    }
    if (target.type === "photo" && target.photoIdx >= 0) {
        await removePhotoAt(target.key, target.photoIdx);
    } else {
        clearSlot(target.key);
    }
    closeDeleteConfirm();
}

function clearSlot(key) {
    const state = getSlotState(key);
    if (state.previewUrl && state.previewUrl.startsWith("blob:")) {
        URL.revokeObjectURL(state.previewUrl);
    }
    updateSlot(key, {
        file: null,
        photos: [],
        previewUrl: "",
        remove: Boolean(state.existing),
    });
}
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                <FileText class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                <span>{{ title }}</span>
            </div>
            <span class="text-[10.5px] font-semibold text-slate-500">
                Gambar otomatis dijadikan PDF &amp; dikompres &le; 100 KB
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div
                v-for="(slot, sIdx) in slots"
                :key="slot.key"
                :class="[
                    'rounded-xl border border-slate-200 bg-white p-2.5 flex flex-col justify-between gap-2',
                    slots.length % 2 === 1 && sIdx === slots.length - 1 ? 'sm:col-span-2' : ''
                ]"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5 flex-wrap">
                            <span>{{ slot.label }}</span>
                            <span
                                v-if="slot.optional"
                                class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-slate-100 text-slate-600"
                            >
                                Opsional
                            </span>
                        </div>
                        <div
                            v-if="getSlotState(slot.key).file"
                            class="mt-1 flex items-center gap-1 text-[10.5px] font-semibold text-emerald-700 truncate"
                        >
                            <CheckCircle2 class="h-3 w-3 shrink-0" />
                            <span class="truncate">{{ getSlotState(slot.key).file.name }}</span>
                            <span class="shrink-0">({{ formatBytesReadable(getSlotState(slot.key).file.size) }})</span>
                        </div>
                        <div
                            v-else-if="getSlotState(slot.key).existing && !getSlotState(slot.key).remove"
                            class="mt-1 flex items-center gap-1 text-[10.5px] font-semibold text-sky-700 truncate"
                        >
                            <CheckCircle2 class="h-3 w-3 shrink-0" />
                            <span class="truncate">{{ getSlotState(slot.key).existing.name || 'Dokumen tersimpan.pdf' }}</span>
                            <span v-if="getSlotState(slot.key).existing.size" class="shrink-0">
                                ({{ formatBytesReadable(getSlotState(slot.key).existing.size) }})
                            </span>
                        </div>
                        <div v-else class="mt-1 text-[10.5px] text-slate-400 italic">
                            Belum ada berkas PDF
                        </div>
                    </div>

                    <div
                        v-if="getSlotState(slot.key).file || (getSlotState(slot.key).existing && !getSlotState(slot.key).remove)"
                        class="flex items-center gap-1 shrink-0"
                    >
                        <button
                            type="button"
                            @click="previewSlot(slot.key)"
                            class="p-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 cursor-pointer transition-colors"
                            title="Lihat PDF"
                        >
                            <Eye class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            :disabled="disabled || processingKey === slot.key"
                            @click="askClearSlot(slot)"
                            class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 cursor-pointer transition-colors disabled:opacity-50"
                            title="Hapus Berkas"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <div
                    v-if="Array.isArray(getSlotState(slot.key).photos) && getSlotState(slot.key).photos.length > 0"
                    class="flex flex-wrap items-center gap-1.5 pt-1"
                >
                    <span
                        v-for="(_, pIdx) in getSlotState(slot.key).photos"
                        :key="`${slot.key}-p-${pIdx}`"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200"
                    >
                        <span>Foto {{ pIdx + 1 }}</span>
                        <button
                            type="button"
                            :disabled="disabled || processingKey === slot.key"
                            @click="askRemovePhotoAt(slot, pIdx)"
                            class="text-emerald-700 hover:text-rose-700 cursor-pointer disabled:opacity-50"
                            :title="`Hapus Foto ${pIdx + 1}`"
                        >
                            <X class="h-3 w-3" />
                        </button>
                    </span>
                </div>

                <div class="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                    <label
                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer transition-colors"
                        :class="{ 'opacity-50 pointer-events-none': disabled || processingKey === slot.key }"
                    >
                        <Loader2 v-if="processingKey === slot.key" class="h-3.5 w-3.5 animate-spin" />
                        <Upload v-else class="h-3.5 w-3.5 text-emerald-600" />
                        <span>{{ processingKey === slot.key ? 'Memproses...' : 'Pilih File' }}</span>
                        <input
                            type="file"
                            accept=".pdf,image/*"
                            multiple
                            class="hidden"
                            :disabled="disabled || processingKey === slot.key"
                            @change="onFileInputChange(slot.key, $event)"
                        />
                    </label>

                    <button
                        type="button"
                        :disabled="disabled || processingKey === slot.key || (getSlotState(slot.key).photos?.length || 0) >= MAX_PHOTOS_PER_SLOT"
                        @click="openCameraForSlot(slot)"
                        class="inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 cursor-pointer transition-colors disabled:opacity-50"
                        :title="(getSlotState(slot.key).photos?.length || 0) >= MAX_PHOTOS_PER_SLOT ? 'Maksimal 4 foto tercapai' : 'Ambil foto kamera (maks. 4 foto)'"
                    >
                        <Camera class="h-3.5 w-3.5" />
                        <span>
                            {{
                                (getSlotState(slot.key).photos?.length || 0) > 0
                                    ? `Foto (${getSlotState(slot.key).photos.length}/${MAX_PHOTOS_PER_SLOT})`
                                    : 'Foto'
                            }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <CameraCaptureModal
            :show="cameraModalOpen"
            :title="cameraTargetLabel || 'Foto Bukti Transaksi'"
            z-index-class="z-[100000]"
            @close="cameraModalOpen = false"
            @capture="onCameraCaptured"
        />

        <Modal
            :show="showDeleteConfirmModal"
            @close="closeDeleteConfirm"
            max-width="sm"
        >
            <div class="p-5 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="h-9 w-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <Trash2 class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-black text-slate-900">
                            Konfirmasi Hapus Berkas
                        </h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Yakin ingin menghapus berkas <span class="font-bold text-slate-800">{{ deleteConfirmTarget.label }}</span>?
                        </p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeDeleteConfirm"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDeleteConfirm"
                        class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white cursor-pointer"
                    >
                        Ya, Hapus
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
