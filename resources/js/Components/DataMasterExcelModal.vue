<script setup>
import { ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import {
    X,
    FileSpreadsheet,
    Download,
    Upload,
    AlertCircle,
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
});

const emit = defineEmits(["close"]);

const fileInputRef = ref(null);
const clientError = ref("");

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

function handleFileChange(e) {
    clientError.value = "";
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

function submitImport() {
    if (form.processing) return;
    clientError.value = "";
    if (!form.file) {
        clientError.value = "Silakan pilih berkas Excel (.xlsx / .xls) terlebih dahulu.";
        return;
    }

    form.post(props.importUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (resp) => {
            const flashErr = resp?.props?.flash?.error;
            if (flashErr) {
                clientError.value = flashErr;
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
            class="fixed inset-0 z-[99990] flex items-center justify-center p-3 sm:p-4 bg-slate-900/50 backdrop-blur-[2px]"
            @click.self="!form.processing && emit('close')"
        >
            <div class="w-full max-w-lg bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden max-h-[92dvh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-start justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-emerald-100 text-emerald-700 shrink-0">
                            <FileSpreadsheet class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">{{ title }}</h3>
                            <p class="text-[11px] text-slate-600 mt-0.5">{{ subtitle }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        :disabled="form.processing"
                        @click="emit('close')"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200/60 cursor-pointer"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="submitImport" class="p-5 overflow-y-auto space-y-4 text-xs">
                    <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-3.5 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-sky-950">Gunakan Template Resmi</p>
                            <p class="text-[11px] text-sky-800 mt-0.5">Unduh template agar seluruh kolom terbaca presisi.</p>
                        </div>
                        <a
                            :href="templateUrl"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-sky-300 text-sky-800 font-bold hover:bg-sky-100 shrink-0 transition-colors"
                        >
                            <Download class="w-3.5 h-3.5" />
                            <span>Unduh Template</span>
                        </a>
                    </div>

                    <ul v-if="notes && notes.length" class="list-disc pl-4 space-y-1 text-[11px] text-slate-600">
                        <li v-for="(note, i) in notes" :key="i">{{ note }}</li>
                    </ul>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1.5">Pilih File Excel (.xlsx / .xls) *</label>
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                            @change="handleFileChange"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 border border-slate-200 rounded-xl p-1.5 cursor-pointer"
                        />
                        <p v-if="clientError || form.errors.file" class="mt-1.5 flex items-center gap-1 text-rose-600 font-medium">
                            <AlertCircle class="w-3.5 h-3.5 shrink-0" />
                            <span>{{ clientError || form.errors.file }}</span>
                        </p>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1.5">Mode Sinkronisasi</label>
                        <select v-model="form.mode" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
                            <option value="upsert">Perbarui data yang cocok &amp; tambah data baru (Upsert)</option>
                            <option value="create_only">Hanya tambah data baru (lewati yang sudah ada)</option>
                        </select>
                    </div>

                    <div v-if="supportsHistory" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tanggal Berlaku Efektif</label>
                            <input v-model="form.berlaku_mulai" type="date" class="w-full px-3 py-2 rounded-xl border border-slate-200" />
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Catatan Riwayat</label>
                            <input v-model="form.alasan_perubahan" type="text" placeholder="Contoh: Import semester 1" class="w-full px-3 py-2 rounded-xl border border-slate-200" />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="emit('close')"
                            class="px-4 py-2 rounded-xl border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" />
                            <Upload v-else class="w-3.5 h-3.5" />
                            <span>{{ form.processing ? "Mengimpor..." : "Proses Import Excel" }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
