<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";
import * as pdfjsLib from "pdfjs-dist";
import pdfWorkerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;
import {
    X,
    Download,
    Upload,
    FileSignature,
    FileText,
    ExternalLink,
    RotateCcw,
    CheckCircle2,
    AlertTriangle,
    Loader2,
    Eye,
    Save,
    Trash2,
} from "lucide-vue-next";
import {
    buildSupplierPksForm,
    downloadSupplierPksPdf,
} from "@/Services/exportSupplierPksPdfHelper";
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
    supplier: { type: Object, default: null },
    unitSppg: { type: Object, default: null },
    kopConfig: { type: Object, default: null },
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

const hasSignedPks = computed(() => Boolean(props.supplier?.pks_file));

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
        // fallback message if pdf.js fails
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
    if (!props.supplier || isDownloading.value) return;
    isDownloading.value = true;
    try {
        const unit = props.unitSppg || {};
        const isPerseorangan =
            String(unit.jenis_legalitas || "").toLowerCase() === "perseorangan";
        const missingMitra = !unit.mitra_nama_pimpinan;
        const missingYayasan =
            !isPerseorangan &&
            (!unit.yayasan_nama_ketua ||
                !unit.yayasan_alamat_lengkap ||
                !unit.yayasan_nib);

        if (missingMitra || missingYayasan) {
            toast.warning(
                isPerseorangan
                    ? "Data Mitra SPPG di Dashboard belum lengkap. Bagian Pihak Kesatu yang kosong perlu dilengkapi terlebih dahulu."
                    : "Data Yayasan / Mitra SPPG di Dashboard belum lengkap. Bagian Pihak Kesatu yang kosong perlu dilengkapi terlebih dahulu."
            );
        }

        const formPayload = buildSupplierPksForm(
            props.supplier,
            unit,
            props.kepalaSppg
        );
        await downloadSupplierPksPdf(formPayload, props.kopConfig, unit);
    } catch (e) {
        toast.error(
            "Gagal membuat PDF PKS: " + (e?.message || "Terjadi kesalahan.")
        );
    } finally {
        isDownloading.value = false;
    }
}

function triggerFileSelect() {
    if (isUploading.value || isCompressing.value) return;
    if (fileInputRef.value) {
        fileInputRef.value.value = "";
        fileInputRef.value.click();
    }
}

async function handleFileChange(e) {
    const file = e.target.files?.[0];
    if (!file || !props.supplier) return;

    if (!isPdfFile(file)) {
        toast.error("Berkas PKS harus berformat PDF.");
        return;
    }

    clearPreview();
    isCompressing.value = true;
    compressionProgress.value =
        file.size > PKS_MAX_PDF_BYTES
            ? "Mengompresi berkas PDF ke maksimal 500 KB..."
            : "Menyiapkan pratinjau berkas PDF...";

    try {
        const result = await compressPdfToMaxBytes(
            file,
            PKS_MAX_PDF_BYTES,
            (prog) => {
                if (prog?.totalPages) {
                    compressionProgress.value = `Mengompresi PDF (Halaman ${prog.page}/${prog.totalPages})...`;
                }
            }
        );

        preparedFile.value = result.file;
        previewUrl.value = URL.createObjectURL(result.file);
        compressionInfo.value = {
            compressed: Boolean(result.compressed),
            originalSize: result.originalSize,
            finalSize: result.finalSize,
        };

        if (result.compressed) {
            toast.success(
                `PDF berhasil dikompres dari ${formatBytesReadable(result.originalSize)} menjadi ${formatBytesReadable(result.finalSize)}. Silakan periksa pratinjau sebelum menyimpan.`
            );
        }
        isCompressing.value = false;
        compressionProgress.value = "";
        await renderPdfPreviewPages(result.file);
    } catch (err) {
        toast.error(
            err?.message ||
                "Gagal mengompresi berkas PDF agar di bawah 500 KB."
        );
        clearPreview();
    } finally {
        isCompressing.value = false;
        compressionProgress.value = "";
    }
}

function confirmUploadPreparedPks() {
    if (!preparedFile.value || !props.supplier || isUploading.value) return;

    isUploading.value = true;
    router.post(
        route("supplier.upload-pks", props.supplier.id),
        { pks_file: preparedFile.value },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                handleClose();
            },
            onError: (errors) => {
                toast.error(
                    errors?.pks_file || "Gagal mengunggah berkas PDF PKS."
                );
            },
            onFinish: () => {
                isUploading.value = false;
            },
        }
    );
}

function confirmDeletePks() {
    if (!props.supplier || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(route("supplier.delete-pks", props.supplier.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmingDelete.value = false;
            handleClose();
        },
        onError: () => {
            toast.error("Gagal menghapus berkas PDF PKS.");
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && supplier"
            class="fixed inset-0 z-[9990] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[1px]"
            @click.self="handleClose"
        >
            <div
                :class="[
                    'w-full rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden flex flex-col max-h-[90dvh]',
                    preparedFile ? 'max-w-2xl' : 'max-w-lg',
                ]"
            >
                <!-- Header -->
                <div
                    class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/70 shrink-0"
                >
                    <div class="flex items-center gap-3 min-w-0">
                        <div
                            :class="[
                                'w-10 h-10 rounded-xl flex items-center justify-center shrink-0',
                                hasSignedPks
                                    ? 'bg-emerald-100 text-emerald-700'
                                    : 'bg-indigo-100 text-indigo-700',
                            ]"
                        >
                            <FileSignature class="w-5 h-5" />
                        </div>
                        <div class="min-w-0">
                            <h3
                                class="text-sm sm:text-base font-bold text-slate-900 truncate"
                            >
                                Dokumen PKS Supplier
                            </h3>
                            <p class="text-xs text-slate-600 truncate">
                                {{ supplier.nama_usaha || supplier.nama_pemilik }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="handleClose"
                        class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 flex items-center justify-center transition-colors cursor-pointer"
                        aria-label="Tutup modal PKS"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Loading Kompresi -->
                <div
                    v-if="isCompressing"
                    class="p-8 flex flex-col items-center justify-center gap-3 text-center"
                >
                    <Loader2 class="w-8 h-8 animate-spin text-blue-600" />
                    <div>
                        <p class="text-sm font-bold text-slate-800">
                            Memproses Berkas PDF...
                        </p>
                        <p class="text-xs text-slate-600 mt-1">
                            {{ compressionProgress }}
                        </p>
                    </div>
                </div>

                <!-- Pratinjau PDF Sebelum Simpan -->
                <div
                    v-else-if="preparedFile && previewUrl"
                    class="p-5 space-y-4 overflow-y-auto"
                >
                    <div
                        class="rounded-xl bg-blue-50 border border-blue-200/80 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                    >
                        <div class="flex items-start gap-2.5 min-w-0">
                            <Eye class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                            <div class="min-w-0 text-xs text-blue-900">
                                <p class="font-bold">
                                    Pratinjau Berkas PKS Sebelum Disimpan
                                </p>
                                <p class="mt-0.5 text-blue-800 truncate">
                                    {{ preparedFile.name }} — Ukuran akhir:
                                    <strong>{{ formatBytesReadable(compressionInfo?.finalSize) }}</strong>
                                    <span v-if="compressionInfo?.compressed">
                                        (dikompres dari
                                        {{ formatBytesReadable(compressionInfo.originalSize) }})
                                    </span>
                                </p>
                            </div>
                        </div>
                        <span
                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-100 text-emerald-800 shrink-0"
                        >
                            &le; 500 KB
                        </span>
                    </div>

                    <div
                        class="rounded-xl border border-slate-200 bg-slate-100 h-[360px] sm:h-[420px] overflow-y-auto p-3 space-y-3"
                    >
                        <div
                            v-if="isRenderingPreview"
                            class="flex items-center justify-center gap-2 py-8 text-xs font-semibold text-slate-600"
                        >
                            <Loader2 class="w-4 h-4 animate-spin text-blue-600" />
                            <span>Memuat pratinjau halaman PDF...</span>
                        </div>
                        <div ref="previewContainerRef" class="space-y-3"></div>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            @click="triggerFileSelect"
                            :disabled="isUploading"
                            class="w-full sm:w-auto h-10 px-4 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer disabled:opacity-60"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            <span>Pilih File Lain</span>
                        </button>
                        <button
                            type="button"
                            @click="confirmUploadPreparedPks"
                            :disabled="isUploading"
                            class="w-full sm:w-auto h-10 px-5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer disabled:opacity-60"
                        >
                            <Loader2
                                v-if="isUploading"
                                class="w-4 h-4 animate-spin"
                            />
                            <Save v-else class="w-4 h-4" />
                            <span>Simpan &amp; Unggah PKS</span>
                        </button>
                    </div>
                </div>

                <!-- Body: Belum ada PKS -->
                <div v-else-if="!hasSignedPks" class="p-5 space-y-4">
                    <div
                        class="rounded-xl bg-amber-50 border border-amber-200/80 p-3.5 flex items-start gap-3"
                    >
                        <AlertTriangle
                            class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"
                        />
                        <div class="text-xs text-amber-900 leading-relaxed">
                            <p class="font-bold">
                                Berkas PKS Tertandatangan Belum Diunggah
                            </p>
                            <p class="mt-0.5 text-amber-800">
                                Unduh draf PKS (PDF) terlebih dahulu, lalu unggah
                                kembali setelah ditandatangani. Berkas &gt; 500 KB
                                akan dikompres otomatis dan ditampilkan pratinjau
                                sebelum disimpan.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button
                            type="button"
                            @click="handleDownloadDraftPks"
                            :disabled="isDownloading"
                            class="flex flex-col items-center justify-center gap-2 p-4 rounded-xl border border-indigo-200 bg-indigo-50/70 hover:bg-indigo-100/80 text-indigo-800 transition-all cursor-pointer disabled:opacity-60"
                        >
                            <Loader2
                                v-if="isDownloading"
                                class="w-6 h-6 animate-spin text-indigo-600"
                            />
                            <Download v-else class="w-6 h-6 text-indigo-600" />
                            <div class="text-center">
                                <div class="text-xs font-bold">
                                    Unduh Draf PKS
                                </div>
                                <div class="text-[11px] text-indigo-600/90 mt-0.5">
                                    Format PDF A4
                                </div>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="triggerFileSelect"
                            :disabled="isUploading"
                            class="flex flex-col items-center justify-center gap-2 p-4 rounded-xl border border-blue-200 bg-blue-600 hover:bg-blue-700 text-white transition-all cursor-pointer disabled:opacity-60"
                        >
                            <Upload class="w-6 h-6" />
                            <div class="text-center">
                                <div class="text-xs font-bold">
                                    Unggah PKS (PDF)
                                </div>
                                <div class="text-[11px] text-blue-100 mt-0.5">
                                    Maks. 500 KB (kompres otomatis)
                                </div>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Body: Sudah ada PKS -->
                <div v-else class="p-5 space-y-4">
                    <div
                        class="rounded-xl bg-emerald-50 border border-emerald-200/80 p-3.5 flex items-start gap-3"
                    >
                        <CheckCircle2
                            class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5"
                        />
                        <div class="min-w-0 flex-1 text-xs text-emerald-900">
                            <p class="font-bold">
                                Berkas PKS Tertandatangan Tersedia
                            </p>
                            <p class="mt-0.5 text-emerald-800 truncate">
                                {{ supplier.pks_file.original_name }}
                                <span v-if="supplier.pks_file.size_kb">
                                    ({{ supplier.pks_file.size_kb }} KB)
                                </span>
                            </p>
                        </div>
                    </div>

                    <div
                        class="rounded-xl border border-slate-200 p-3.5 flex items-center justify-between gap-3 bg-slate-50/60"
                    >
                        <div class="flex items-center gap-2.5 min-w-0">
                            <FileText
                                class="w-5 h-5 text-emerald-600 shrink-0"
                            />
                            <div class="min-w-0">
                                <p
                                    class="text-xs font-bold text-slate-800 truncate"
                                >
                                    {{ supplier.pks_file.original_name }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    Berkas PDF PKS aktif
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <a
                                :href="supplier.pks_file.stream_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 transition-colors"
                            >
                                <ExternalLink class="w-3.5 h-3.5" />
                                <span>Lihat</span>
                            </a>
                            <a
                                :href="supplier.pks_file.download_url"
                                class="h-8 px-2.5 rounded-lg bg-slate-200/80 hover:bg-slate-300/80 text-slate-800 text-xs font-bold inline-flex items-center gap-1 transition-colors"
                                title="Unduh Berkas PKS Tertandatangan"
                            >
                                <Download class="w-3.5 h-3.5" />
                            </a>
                            <button
                                type="button"
                                @click="confirmingDelete = true"
                                :disabled="isDeleting"
                                class="h-8 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold inline-flex items-center gap-1 transition-colors cursor-pointer disabled:opacity-60"
                                title="Hapus Berkas PKS"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="confirmingDelete"
                        class="rounded-xl bg-rose-50 border border-rose-200 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                    >
                        <p class="text-xs font-semibold text-rose-900">
                            Hapus berkas PDF PKS ini? Anda dapat mengunggah ulang setelah dihapus.
                        </p>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                @click="confirmingDelete = false"
                                :disabled="isDeleting"
                                class="h-8 px-3 rounded-lg bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="confirmDeletePks"
                                :disabled="isDeleting"
                                class="h-8 px-3 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold inline-flex items-center gap-1 transition-colors cursor-pointer disabled:opacity-60"
                            >
                                <Loader2 v-if="isDeleting" class="w-3.5 h-3.5 animate-spin" />
                                <Trash2 v-else class="w-3.5 h-3.5" />
                                <span>Ya, Hapus</span>
                            </button>
                        </div>
                    </div>

                    <div class="pt-1 border-t border-slate-100 space-y-2">
                        <p class="text-[11px] font-semibold text-slate-500">
                            Perlu pembaruan perjanjian? (Maks. 500 KB, kompres otomatis)
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <button
                                type="button"
                                @click="handleDownloadDraftPks"
                                :disabled="isDownloading"
                                class="h-10 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer disabled:opacity-60"
                            >
                                <Loader2
                                    v-if="isDownloading"
                                    class="w-4 h-4 animate-spin"
                                />
                                <RotateCcw v-else class="w-4 h-4" />
                                <span>Buat Ulang PKS</span>
                            </button>

                            <button
                                type="button"
                                @click="triggerFileSelect"
                                :disabled="isUploading"
                                class="h-10 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer disabled:opacity-60"
                            >
                                <Upload class="w-4 h-4" />
                                <span>Unggah Pengganti (PDF)</span>
                            </button>
                        </div>
                    </div>
                </div>

                <input
                    ref="fileInputRef"
                    type="file"
                    accept="application/pdf"
                    class="hidden"
                    @change="handleFileChange"
                />
            </div>
        </div>
    </Teleport>
</template>
