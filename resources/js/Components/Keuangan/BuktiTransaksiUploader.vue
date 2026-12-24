<script setup>
import { ref, computed } from "vue";
import { Camera, Upload, FileText, Eye, Trash2, Loader2, CheckCircle2 } from "lucide-vue-next";
import { useToast } from "@/Services/toast";
import { getBuktiSlotsForKategori } from "@/Services/keuanganBuktiConfig";
import {
    KEUANGAN_MAX_PDF_BYTES,
    formatBytesReadable,
    prepareKeuanganEvidencePdf,
} from "@/Services/fileCompressionHelper";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";

const props = defineProps({
    kategori: {
        type: String,
        default: "Bahan Baku",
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

const slots = computed(() => getBuktiSlotsForKategori(props.kategori));
const processingKey = ref(null);
const cameraModalOpen = ref(false);
const cameraTargetKey = ref(null);
const cameraTargetLabel = ref("");

function getSlotState(key) {
    return props.modelValue?.[key] || { file: null, existing: null, remove: false, previewUrl: "" };
}

function updateSlot(key, patch) {
    const current = { ...(props.modelValue || {}) };
    current[key] = { ...getSlotState(key), ...patch };
    emit("update:modelValue", current);
}

async function handleIncomingFile(key, rawFile) {
    if (!rawFile) return;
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
    const file = event?.target?.files?.[0];
    if (event?.target) event.target.value = "";
    if (file) {
        handleIncomingFile(key, file);
    }
}

function openCameraForSlot(slot) {
    cameraTargetKey.value = slot.key;
    cameraTargetLabel.value = `Foto ${slot.label}`;
    cameraModalOpen.value = true;
}

function onCameraCaptured(payload) {
    const key = cameraTargetKey.value;
    cameraModalOpen.value = false;
    const file = payload instanceof File ? payload : payload?.file;
    if (key && file) {
        handleIncomingFile(key, file);
    }
}

function previewSlot(key) {
    const state = getSlotState(key);
    const url = state.previewUrl || state.existing?.url;
    if (url) {
        window.open(url, "_blank", "noopener,noreferrer");
    }
}

function clearSlot(key) {
    const state = getSlotState(key);
    if (state.previewUrl && state.previewUrl.startsWith("blob:")) {
        URL.revokeObjectURL(state.previewUrl);
    }
    updateSlot(key, {
        file: null,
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
                v-for="slot in slots"
                :key="slot.key"
                class="rounded-xl border border-slate-200 bg-white p-2.5 flex flex-col justify-between gap-2"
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
                            @click="clearSlot(slot.key)"
                            class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 cursor-pointer transition-colors disabled:opacity-50"
                            title="Hapus Berkas"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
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
                            class="hidden"
                            :disabled="disabled || processingKey === slot.key"
                            @change="onFileInputChange(slot.key, $event)"
                        />
                    </label>

                    <button
                        type="button"
                        :disabled="disabled || processingKey === slot.key"
                        @click="openCameraForSlot(slot)"
                        class="inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 cursor-pointer transition-colors disabled:opacity-50"
                    >
                        <Camera class="h-3.5 w-3.5" />
                        <span>Foto</span>
                    </button>
                </div>
            </div>
        </div>

        <CameraCaptureModal
            :show="cameraModalOpen"
            :title="cameraTargetLabel || 'Foto Bukti Transaksi'"
            :teleport="false"
            z-index-class="z-[100000]"
            @close="cameraModalOpen = false"
            @captured="onCameraCaptured"
        />
    </div>
</template>
