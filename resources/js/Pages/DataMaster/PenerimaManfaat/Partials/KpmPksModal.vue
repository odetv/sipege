<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";
import * as pdfjsLib from "pdfjs-dist";
import pdfWorkerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

import Modal from "@/Components/Modal.vue";
import {
    X,
    Download,
    Upload,
    FileSignature,
    FileText,
    ExternalLink,
    RotateCcw,
    CheckCircle2,
    Loader2,
    Eye,
    Save,
    Trash2,
} from "lucide-vue-next";
import { downloadKpmPksPdf } from "@/Services/exportKpmPksPdfHelper";
import {
    compressPdfToMaxBytes,
    formatBytesReadable,
    isPdfFile,
} from "@/Services/fileCompressionHelper";
import { useToast } from "@/Services/toast";

const toast = useToast();
const PKS_MAX_PDF_BYTES = 500 * 1024; // 500 KB

const props = defineProps({
    show: { type: Boolean, default: false },
    kpm: { type: Object, default: null },
    kpmIndex: { type: Number, default: 1 },
    unitSppg: { type: Object, default: null },
    kepalaSppg: { type: String, default: "" },
});

const emit = defineEmits(["close"]);

const isDownloading = ref(false);
const isCompressing = ref(false);
const compressionProgress = ref("");
const isUploading = ref(false);
const isDeleting = ref(false);
const confirmingDelete = ref(false);
const fileInputRef = ref(null);

const preparedFile = ref(null);
const previewUrl = ref("");
const previewPageCount = ref(0);
const isRenderingPreview = ref(false);
const previewContainerRef = ref(null);
const compressionInfo = ref(null);

const hasSignedPks = computed(() => Boolean(props.kpm?.pks_file));

function clearPreview() {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = "";
    }
    if (previewContainerRef.value) {
        previewContainerRef.value.innerHTML = "";
    }
    preparedFile.value = null;
    previewPageCount.value = 0;
    isRenderingPreview.value = false;
    confirmingDelete.value = false;
    compressionInfo.value = null;
    compressionProgress.value = "";
}

async function renderPdfPreviewPages(file) {
    if (!file) return;
    isRenderingPreview.value = true;
    await nextTick();
    const container = previewContainerRef.value;
    if (!container) {
        isRenderingPreview.value = false;
        return;
    }
    container.innerHTML = "";

    try {
        const arrayBuf = await file.arrayBuffer();
        const pdf = await pdfjsLib.getDocument({ data: arrayBuf }).promise;
        previewPageCount.value = pdf.numPages || 0;

        const dpr = Math.min(2, typeof window !== "undefined" ? (window.devicePixelRatio || 1) : 1);
        for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
            const page = await pdf.getPage(pageNum);
            const viewport = page.getViewport({ scale: 1.45 * dpr });
            const wrapper = document.createElement("div");
            wrapper.className = "bg-white rounded-lg shadow-xs border border-slate-200 overflow-hidden mx-auto w-full";

            const canvas = document.createElement("canvas");
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            canvas.className = "w-full h-auto block";

            const ctx = canvas.getContext("2d");
            await page.render({ canvasContext: ctx, viewport }).promise;

            const caption = document.createElement("div");
            caption.className = "px-3 py-1 bg-slate-50 border-t border-slate-100 text-[10px] font-semibold text-slate-500 text-right";
            caption.textContent = `Halaman ${pageNum} dari ${pdf.numPages}`;

            wrapper.appendChild(canvas);
            wrapper.appendChild(caption);
            container.appendChild(wrapper);
        }
    } catch {
        const msg = document.createElement("p");
        msg.className = "text-xs text-slate-600 text-center py-6";
        msg.textContent = "Pratinjau halaman tidak dapat dirender, namun berkas PDF siap disimpan.";
        container.appendChild(msg);
    } finally {
        isRenderingPreview.value = false;
    }
}

function handleClose() {
    clearPreview();
    emit("close");
}

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) {
            clearPreview();
        }
    }
);

onUnmounted(() => {
    clearPreview();
});

async function handleDownloadDraftPks() {
    if (!props.kpm || isDownloading.value) return;
    isDownloading.value = true;
    try {
        await downloadKpmPksPdf({
            kpm: props.kpm,
            kpmIndex: props.kpmIndex,
            unitSppg: props.unitSppg,
            kepalaSppg: props.kepalaSppg,
        });
        toast.success(`Draft SPK untuk ${props.kpm.nama_kelompok} berhasil diunduh.`);
    } catch (err) {
        console.error(err);
        toast.error(err?.message || "Gagal mengunduh draft SPK KPM.");
    } finally {
        isDownloading.value = false;
    }
}

async function handleFileSelected(event) {
    const file = event?.target?.files?.[0];
    if (event?.target) event.target.value = "";
    if (!file) return;

    if (!isPdfFile(file)) {
        toast.error("Berkas SPK harus berformat PDF (.pdf).");
        return;
    }

    clearPreview();
    isCompressing.value = true;
    compressionProgress.value = "Memeriksa ukuran berkas PDF...";
    try {
        const res = await compressPdfToMaxBytes(file, PKS_MAX_PDF_BYTES, (prog) => {
            if (prog?.sampling) {
                compressionProgress.value = `Menguji rasio kompresi (${prog.presetIndex}/${prog.totalPresets})...`;
            } else if (prog?.page && prog?.totalPages) {
                compressionProgress.value = `Mengompres halaman ${prog.page} dari ${prog.totalPages}...`;
            }
        });
        preparedFile.value = res.file;
        compressionInfo.value = {
            compressed: res.compressed,
            originalSize: res.originalSize,
            finalSize: res.finalSize,
        };
        previewUrl.value = URL.createObjectURL(res.file);
        await renderPdfPreviewPages(res.file);
    } catch (err) {
        toast.error(err?.message || "Gagal memproses berkas PDF SPK.");
        clearPreview();
    } finally {
        isCompressing.value = false;
        compressionProgress.value = "";
    }
}

function handleUploadSignedPks() {
    if (!props.kpm || !preparedFile.value || isUploading.value) return;
    isUploading.value = true;
    const formData = new FormData();
    formData.append("pks_file", preparedFile.value);

    router.post(
        route("penerima-manfaat.upload-pks", props.kpm.uid || props.kpm.id),
        formData,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                clearPreview();
                toast.success("Berkas PDF SPK berhasil disimpan.");
            },
            onError: (errors) => {
                const msg = errors?.pks_file || "Gagal mengunggah berkas PDF SPK.";
                toast.error(msg);
            },
            onFinish: () => {
                isUploading.value = false;
            },
        }
    );
}

function handleDeleteSignedPks() {
    if (!props.kpm || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(route("penerima-manfaat.delete-pks", props.kpm.uid || props.kpm.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmingDelete.value = false;
            toast.success("Berkas PDF SPK berhasil dihapus.");
        },
        onError: () => {
            toast.error("Gagal menghapus berkas PDF SPK.");
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}
</script>

<template>
    <Modal :show="show && Boolean(kpm)" @close="handleClose" max-width="3xl">
        <div v-if="kpm" class="flex flex-col max-h-[90vh] overflow-hidden">
            <!-- Header -->
            <div class="px-5 py-4 border-b border-slate-200 flex items-start justify-between gap-3 bg-slate-50/70">
                <div class="flex items-start gap-3 min-w-0">
                    <div class="h-10 w-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <FileSignature class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 truncate">
                            Dokumen SPK (Surat Pernyataan Kesediaan) — {{ kpm.nama_kelompok }}
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Unduh draft A4 (tanpa kop), lalu unggah kembali berkas PDF yang telah ditandatangani (maks. 500 KB).
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="handleClose"
                    class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200/70 hover:text-slate-900 cursor-pointer shrink-0"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Body -->
            <div class="p-5 space-y-4 overflow-y-auto flex-1 text-xs">
                <!-- Langkah 1: Unduh Draft SPK A4 Tanpa Kop -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-1">
                        <div class="text-xs font-extrabold text-slate-900 flex items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-md bg-slate-800 text-white text-[10px]">1</span>
                            <span>Unduh Draft Surat Pernyataan Kesediaan (PDF A4)</span>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Berisi identitas KPM, rekapitulasi calon penerima manfaat, keterangan tambahan, dan kolom tanda tangan (tanpa kop surat).
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="handleDownloadDraftPks"
                        :disabled="isDownloading"
                        class="h-10 px-4 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs flex items-center justify-center gap-2 shadow-xs cursor-pointer shrink-0 disabled:opacity-50"
                    >
                        <Loader2 v-if="isDownloading" class="h-4 w-4 animate-spin" />
                        <Download v-else class="h-4 w-4" />
                        <span>{{ isDownloading ? "Menyiapkan PDF..." : "Unduh Draft SPK" }}</span>
                    </button>
                </div>

                <!-- Status Berkas SPK Tersimpan -->
                <div v-if="hasSignedPks" class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <CheckCircle2 class="h-5 w-5 text-emerald-600 shrink-0 mt-0.5" />
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-emerald-900">Berkas SPK Tertandatangan Tersimpan</div>
                                <div class="text-[11px] text-emerald-800 truncate mt-0.5">
                                    {{ kpm.pks_file.original_name || "SPK_KPM.pdf" }}
                                    <span v-if="kpm.pks_file.size_kb" class="font-semibold">({{ kpm.pks_file.size_kb }} KB)</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <a
                                :href="kpm.pks_file.stream_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="px-3 py-1.5 rounded-lg bg-white hover:bg-sky-50 text-sky-700 border border-sky-200 font-bold text-[11px] inline-flex items-center gap-1.5"
                            >
                                <Eye class="h-3.5 w-3.5" />
                                <span>Lihat PDF</span>
                            </a>
                            <a
                                :href="kpm.pks_file.download_url"
                                class="px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-[11px] inline-flex items-center gap-1.5"
                            >
                                <Download class="h-3.5 w-3.5" />
                                <span>Unduh</span>
                            </a>
                            <button
                                v-if="!confirmingDelete"
                                type="button"
                                @click="confirmingDelete = true"
                                class="px-3 py-1.5 rounded-lg bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[11px] inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                                <span>Hapus</span>
                            </button>
                            <div v-else class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="handleDeleteSignedPks"
                                    :disabled="isDeleting"
                                    class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px] cursor-pointer disabled:opacity-50"
                                >
                                    {{ isDeleting ? "Menghapus..." : "Ya, Hapus" }}
                                </button>
                                <button
                                    type="button"
                                    @click="confirmingDelete = false"
                                    class="px-2.5 py-1.5 rounded-lg bg-white text-slate-600 border border-slate-200 font-bold text-[11px] cursor-pointer"
                                >
                                    Batal
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Langkah 2: Unggah / Ganti Berkas PKS Tertandatangan -->
                <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-extrabold text-slate-900 flex items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px]">2</span>
                                <span>{{ hasSignedPks ? "Ganti Berkas PDF SPK Tertandatangan" : "Unggah Berkas PDF SPK Tertandatangan" }}</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Format PDF maksimal 500 KB (jika lebih besar akan dikompres otomatis).
                            </p>
                        </div>

                        <label
                            class="h-10 px-4 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-xs inline-flex items-center justify-center gap-2 cursor-pointer shrink-0"
                            :class="{ 'opacity-50 pointer-events-none': isCompressing || isUploading }"
                        >
                            <Loader2 v-if="isCompressing" class="h-4 w-4 animate-spin" />
                            <Upload v-else class="h-4 w-4" />
                            <span>{{ isCompressing ? "Mengompres..." : "Pilih File PDF" }}</span>
                            <input
                                ref="fileInputRef"
                                type="file"
                                accept=".pdf,application/pdf"
                                class="hidden"
                                :disabled="isCompressing || isUploading"
                                @change="handleFileSelected"
                            />
                        </label>
                    </div>

                    <div v-if="isCompressing && compressionProgress" class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-semibold flex items-center gap-2">
                        <Loader2 class="h-4 w-4 animate-spin shrink-0" />
                        <span>{{ compressionProgress }}</span>
                    </div>

                    <div v-if="preparedFile" class="space-y-3">
                        <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-emerald-900 truncate flex items-center gap-1.5">
                                    <FileText class="h-4 w-4 text-emerald-600 shrink-0" />
                                    <span class="truncate">{{ preparedFile.name }}</span>
                                </div>
                                <div class="text-[11px] text-emerald-700 mt-0.5">
                                    Ukuran akhir: <b>{{ formatBytesReadable(preparedFile.size) }}</b>
                                    <span v-if="compressionInfo?.compressed">
                                        (dikompres dari {{ formatBytesReadable(compressionInfo.originalSize) }})
                                    </span>
                                    <span v-if="previewPageCount"> · {{ previewPageCount }} halaman</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    @click="clearPreview"
                                    class="px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-bold text-[11px] inline-flex items-center gap-1 cursor-pointer"
                                >
                                    <RotateCcw class="h-3.5 w-3.5" />
                                    <span>Batal</span>
                                </button>
                                <button
                                    type="button"
                                    @click="handleUploadSignedPks"
                                    :disabled="isUploading"
                                    class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] inline-flex items-center gap-1.5 shadow-xs cursor-pointer disabled:opacity-50"
                                >
                                    <Loader2 v-if="isUploading" class="h-3.5 w-3.5 animate-spin" />
                                    <Save v-else class="h-3.5 w-3.5" />
                                    <span>{{ isUploading ? "Menyimpan..." : "Simpan SPK" }}</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="isRenderingPreview" class="py-6 text-center text-slate-500 text-xs flex items-center justify-center gap-2">
                            <Loader2 class="h-4 w-4 animate-spin" />
                            <span>Memuat pratinjau halaman PDF...</span>
                        </div>
                        <div ref="previewContainerRef" class="space-y-3 max-h-72 overflow-y-auto p-2 rounded-xl bg-slate-100 border border-slate-200"></div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-5 py-3 border-t border-slate-200 bg-slate-50/70 flex justify-end">
                <button
                    type="button"
                    @click="handleClose"
                    class="px-4 py-2 text-xs font-bold rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </Modal>
</template>
