<script setup>
import { ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import axios from "axios";
import {
    X,
    FileSpreadsheet,
    Download,
    Upload,
    UploadCloud,
    AlertCircle,
    CheckCircle2,
    ShieldCheck,
    Info,
    Loader2,
} from "lucide-vue-next";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: "Import Data Excel",
    },
    subtitle: {
        type: String,
        default: "Unggah berkas Excel (.xlsx / .xls) sesuai template resmi SIPEGE.",
    },
    templateUrl: {
        type: String,
        required: true,
    },
    importUrl: {
        type: String,
        required: true,
    },
    supportsHistory: {
        type: Boolean,
        default: false,
    },
    notes: {
        type: Array,
        default: () => [],
    },
    submitLabel: {
        type: String,
        default: "Proses Import Excel",
    },
});

const emit = defineEmits(["close"]);

const fileInputRef = ref(null);
const clientError = ref("");
const isValidating = ref(false);
const validationResult = ref(null);

const todayIso = () => new Date().toISOString().slice(0, 10);

const form = useForm({
    file: null,
    mode: "upsert",
    berlaku_mulai: todayIso(),
    alasan_perubahan: "",
});

watch(
    () => props.show,
    (open) => {
        if (open) {
            clientError.value = "";
            isValidating.value = false;
            validationResult.value = null;
            form.reset();
            form.clearErrors();
            form.mode = "upsert";
            form.berlaku_mulai = todayIso();
            form.alasan_perubahan = "";
            if (fileInputRef.value) {
                fileInputRef.value.value = "";
            }
        }
    }
);

watch(
    () => [form.mode, form.berlaku_mulai, form.alasan_perubahan],
    () => {
        if (validationResult.value) {
            validationResult.value = null;
        }
    }
);

function formatFileSize(bytes) {
    const size = Number(bytes) || 0;
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(2)} MB`;
}

function handleFileChange(e) {
    clientError.value = "";
    validationResult.value = null;
    form.clearErrors("file");
    const file = e.target?.files?.[0] || null;
    if (!file) {
        form.file = null;
        return;
    }
    const lower = (file.name || "").toLowerCase();
    if (!lower.endsWith(".xlsx") && !lower.endsWith(".xls")) {
        clientError.value = "Format file harus Excel (.xlsx atau .xls).";
        form.file = null;
        if (fileInputRef.value) fileInputRef.value.value = "";
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        clientError.value = "Ukuran file Excel maksimal 5 MB.";
        form.file = null;
        if (fileInputRef.value) fileInputRef.value.value = "";
        return;
    }
    form.file = file;
}

function clearFile() {
    form.file = null;
    clientError.value = "";
    validationResult.value = null;
    form.clearErrors("file");
    if (fileInputRef.value) {
        fileInputRef.value.value = "";
    }
}

function closeModal() {
    if (form.processing || isValidating.value) return;
    emit("close");
}

async function runValidation() {
    if (isValidating.value || form.processing) return;
    clientError.value = "";
    if (!form.file) {
        clientError.value = "Silakan pilih berkas Excel (.xlsx / .xls) terlebih dahulu.";
        return;
    }

    isValidating.value = true;
    validationResult.value = null;

    const fd = new FormData();
    fd.append("file", form.file);
    fd.append("mode", form.mode || "upsert");
    fd.append("validate_only", "1");
    if (props.supportsHistory) {
        if (form.berlaku_mulai) fd.append("berlaku_mulai", form.berlaku_mulai);
        if (form.alasan_perubahan) fd.append("alasan_perubahan", form.alasan_perubahan);
    }

    try {
        const resp = await axios.post(props.importUrl, fd, {
            headers: { Accept: "application/json" },
        });
        validationResult.value = {
            valid: Boolean(resp?.data?.valid),
            summary: resp?.data?.summary || {},
        };
    } catch (err) {
        const msg =
            err?.response?.data?.message ||
            err?.response?.data?.errors?.file?.[0] ||
            "Validasi berkas Excel gagal. Periksa kembali format kolom dan isi data.";
        validationResult.value = {
            valid: false,
            message: msg,
        };
    } finally {
        isValidating.value = false;
    }
}

function submitImport() {
    if (form.processing || isValidating.value) return;
    clientError.value = "";
    if (!form.file) {
        clientError.value = "Silakan pilih berkas Excel (.xlsx / .xls) terlebih dahulu.";
        return;
    }
    if (!validationResult.value?.valid) {
        clientError.value = "Lakukan validasi berkas terlebih dahulu sebelum mengimpor data.";
        return;
    }

    form.post(props.importUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (resp) => {
            const flashErr = resp?.props?.flash?.error;
            if (flashErr) {
                validationResult.value = { valid: false, message: flashErr };
                return;
            }
            emit("close");
        },
    });
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            tabindex="-1"
            @keydown.esc="closeModal"
            @click.self="closeModal"
            class="fixed inset-0 z-[99999] overflow-y-auto bg-slate-950/60 flex items-center justify-center p-3 sm:p-5"
        >
            <div class="w-full max-w-lg bg-white rounded-2xl border border-slate-200 shadow-lg overflow-hidden max-h-[92dvh] flex flex-col my-auto">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="h-10 w-10 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0">
                            <FileSpreadsheet class="w-5 h-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm sm:text-base font-bold text-slate-900 truncate">{{ title }}</h3>
                            <p class="text-xs text-slate-600 mt-0.5 line-clamp-1">{{ subtitle }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal import Excel"
                        :disabled="form.processing || isValidating"
                        @click="closeModal"
                        class="min-h-[36px] min-w-[36px] rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 inline-flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <X class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <!-- Body Form -->
                <form @submit.prevent="submitImport" class="flex-1 min-h-0 flex flex-col overflow-hidden">
                    <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1 min-h-0">
                        <!-- Step 1: Template -->
                        <div class="rounded-xl border border-blue-200 bg-blue-50/80 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-blue-950">Unduh Template Resmi (.xlsx)</p>
                                <p class="text-[11px] text-blue-800 mt-0.5 leading-relaxed">
                                    Berisi header &amp; dropdown terkunci agar seluruh kolom terbaca presisi.
                                </p>
                            </div>
                            <a
                                :href="templateUrl"
                                class="min-h-[36px] inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-semibold shadow-2xs shrink-0 transition-colors"
                            >
                                <Download class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Template .xlsx</span>
                            </a>
                        </div>

                        <!-- Step 2: Upload Dropzone -->
                        <div class="space-y-2">
                            <label class="block text-xs font-semibold text-slate-800">
                                Pilih Berkas Excel (.xlsx / .xls) <span class="text-rose-600">*</span>
                            </label>

                            <div
                                v-if="form.file"
                                class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2.5"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <FileSpreadsheet class="w-5 h-5 text-emerald-700 shrink-0" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-emerald-950 truncate">{{ form.file.name }}</p>
                                        <p class="text-[11px] text-emerald-800">{{ formatFileSize(form.file.size) }} • Siap divalidasi</p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    aria-label="Hapus file terpilih"
                                    :disabled="form.processing || isValidating"
                                    @click="clearFile"
                                    class="p-1.5 rounded-lg hover:bg-emerald-100 text-emerald-800 cursor-pointer shrink-0 disabled:opacity-50"
                                >
                                    <X class="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>

                            <label
                                :class="[
                                    'flex flex-col items-center justify-center gap-1.5 w-full rounded-xl border-2 border-dashed py-5 px-4 text-center cursor-pointer transition-colors',
                                    clientError || form.errors.file
                                        ? 'border-rose-400 bg-rose-50/40 text-rose-700'
                                        : 'border-slate-300 bg-slate-50/60 hover:bg-blue-50/40 hover:border-primary/50 text-slate-700',
                                ]"
                            >
                                <UploadCloud class="w-6 h-6 text-primary" aria-hidden="true" />
                                <span class="text-xs font-bold">
                                    {{ form.file ? "Ganti Berkas Excel" : "Klik untuk Memilih Berkas Excel (.xlsx / .xls)" }}
                                </span>
                                <span class="text-[11px] text-slate-500">
                                    Maksimal 5 MB • Mendukung format Template Resmi &amp; Export Excel SIPEGE
                                </span>
                                <input
                                    ref="fileInputRef"
                                    type="file"
                                    accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                                    class="hidden"
                                    @change="handleFileChange"
                                />
                            </label>

                            <p v-if="clientError || form.errors.file" class="flex items-center gap-1.5 text-[11px] font-semibold text-rose-600">
                                <AlertCircle class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ clientError || form.errors.file }}</span>
                            </p>
                        </div>

                        <!-- Step 3: Mode & History -->
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-800 mb-1.5">Mode Sinkronisasi</label>
                                <select
                                    v-model="form.mode"
                                    class="min-h-[40px] w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                >
                                    <option value="upsert">Perbarui data yang cocok &amp; tambah data baru (Upsert)</option>
                                    <option value="create_only">Hanya tambah data baru (lewati yang sudah ada)</option>
                                </select>
                            </div>

                            <div v-if="supportsHistory" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-800 mb-1.5">Tanggal Berlaku Efektif</label>
                                    <input
                                        v-model="form.berlaku_mulai"
                                        type="date"
                                        class="min-h-[40px] w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-800 mb-1.5">Catatan Riwayat</label>
                                    <input
                                        v-model="form.alasan_perubahan"
                                        type="text"
                                        placeholder="Contoh: Import semester 1"
                                        class="min-h-[40px] w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Alur 2 Tahap -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div
                                :class="[
                                    'p-3 rounded-xl border transition-colors',
                                    validationResult?.valid
                                        ? 'bg-emerald-50/70 border-emerald-300'
                                        : 'bg-blue-50/60 border-blue-200',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        :class="[
                                            'h-5 w-5 rounded-full text-[11px] font-bold inline-flex items-center justify-center shrink-0',
                                            validationResult?.valid ? 'bg-emerald-600 text-white' : 'bg-primary text-white',
                                        ]"
                                    >
                                        1
                                    </span>
                                    <p class="font-bold text-slate-900 text-xs">Validasi Berkas (Wajib)</p>
                                </div>
                                <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                    Periksa header, dropdown, format email, dan kelengkapan baris sebelum disimpan.
                                </p>
                            </div>

                            <div
                                :class="[
                                    'p-3 rounded-xl border transition-colors',
                                    validationResult?.valid
                                        ? 'bg-blue-50/60 border-blue-300'
                                        : 'bg-slate-50 border-slate-200 opacity-75',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        :class="[
                                            'h-5 w-5 rounded-full text-[11px] font-bold inline-flex items-center justify-center shrink-0',
                                            validationResult?.valid ? 'bg-primary text-white' : 'bg-slate-300 text-slate-700',
                                        ]"
                                    >
                                        2
                                    </span>
                                    <p class="font-bold text-slate-900 text-xs">Import ke Database</p>
                                </div>
                                <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                    {{ validationResult?.valid ? 'Validasi lolos 100%, siap diimpor ke database.' : 'Terkunci hingga Langkah 1 dinyatakan valid.' }}
                                </p>
                            </div>
                        </div>

                        <!-- Hasil Validasi Sukses -->
                        <div
                            v-if="validationResult?.valid"
                            role="status"
                            class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2"
                        >
                            <div class="flex items-center gap-2 text-emerald-900 font-bold text-xs">
                                <CheckCircle2 class="w-4 h-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                <span>Validasi Berkas Lolos — Siap Diimpor</span>
                            </div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="p-2 rounded-lg bg-white border border-emerald-200/80">
                                    <p class="text-[10px] font-semibold uppercase text-slate-500">Total Baris</p>
                                    <p class="text-sm font-bold text-slate-900 tabular-nums">{{ validationResult.summary?.total ?? validationResult.summary?.total_processed ?? 0 }}</p>
                                </div>
                                <div class="p-2 rounded-lg bg-white border border-emerald-200/80">
                                    <p class="text-[10px] font-semibold uppercase text-emerald-700">Tambah Baru</p>
                                    <p class="text-sm font-bold text-emerald-800 tabular-nums">+{{ validationResult.summary?.created ?? 0 }}</p>
                                </div>
                                <div class="p-2 rounded-lg bg-white border border-emerald-200/80">
                                    <p class="text-[10px] font-semibold uppercase text-blue-700">Diperbarui</p>
                                    <p class="text-sm font-bold text-blue-800 tabular-nums">{{ validationResult.summary?.updated ?? 0 }}</p>
                                </div>
                            </div>
                            <p
                                v-if="(validationResult.summary?.skipped ?? 0) > 0 || (validationResult.summary?.rincian_count ?? 0) > 0 || (validationResult.summary?.alergi_count ?? 0) > 0 || validationResult.summary?.saldo_updated"
                                class="text-[11px] text-emerald-900 font-medium"
                            >
                                <span v-if="(validationResult.summary?.skipped ?? 0) > 0">Dilewati: {{ validationResult.summary.skipped }} baris. </span>
                                <span v-if="(validationResult.summary?.rincian_count ?? 0) > 0">Rincian Sub Kategori: {{ validationResult.summary.rincian_count }} baris. </span>
                                <span v-if="(validationResult.summary?.alergi_count ?? 0) > 0">Rincian Alergi: {{ validationResult.summary.alergi_count }} baris. </span>
                                <span v-if="validationResult.summary?.saldo_updated">Saldo Awal ikut disinkronkan.</span>
                            </p>
                        </div>

                        <!-- Hasil Validasi Gagal -->
                        <div
                            v-else-if="validationResult && !validationResult.valid"
                            role="alert"
                            class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 space-y-1 text-rose-900"
                        >
                            <div class="flex items-center gap-2 font-bold text-xs">
                                <AlertCircle class="w-4 h-4 text-rose-700 shrink-0" aria-hidden="true" />
                                <span>Validasi Gagal — Data Belum Dapat Diimpor</span>
                            </div>
                            <p class="text-[11px] leading-relaxed">{{ validationResult.message }}</p>
                        </div>

                        <!-- Notes -->
                        <div v-if="notes && notes.length" class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-700 flex items-start gap-2">
                            <Info class="w-4 h-4 text-primary shrink-0 mt-0.5" aria-hidden="true" />
                            <ul class="list-disc pl-3.5 space-y-1">
                                <li v-for="(note, i) in notes" :key="i">{{ note }}</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 shrink-0">
                        <button
                            type="button"
                            :disabled="form.processing || isValidating"
                            @click="closeModal"
                            class="min-h-[40px] w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold transition-colors cursor-pointer disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="!form.file || isValidating || form.processing"
                            @click="runValidation"
                            class="min-h-[40px] w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs sm:text-sm font-semibold transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <Loader2 v-if="isValidating" class="w-4 h-4 animate-spin" aria-hidden="true" />
                            <ShieldCheck v-else class="w-4 h-4" aria-hidden="true" />
                            <span>{{ isValidating ? "Memvalidasi..." : "1. Validasi Berkas" }}</span>
                        </button>
                        <button
                            type="submit"
                            :disabled="!validationResult?.valid || form.processing || isValidating"
                            class="min-h-[40px] w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs sm:text-sm font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" aria-hidden="true" />
                            <Upload v-else class="w-4 h-4" aria-hidden="true" />
                            <span>{{ form.processing ? "Mengimpor..." : `2. ${submitLabel}` }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
