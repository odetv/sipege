<script setup>
import { ref, computed, watch } from "vue";
import axios from "axios";
import { router } from "@inertiajs/vue3";
import RichSuratEditor from "@/Components/RichSuratEditor.vue";
import {
    X,
    FileText,
    UploadCloud,
    AlertCircle,
    Loader2,
    RefreshCw,
    CheckCircle2,
    Download,
    RotateCcw,
    UserPlus,
} from "lucide-vue-next";
import {
    SURAT_TEMPLATES,
    buildTemplateHtml,
    ensureSuratHtml,
    exportSuratPdf,
    formatTanggalIndoSurat,
} from "@/Services/exportSuratPdfHelper";
import {
    compressAssetFileToMaxBytes,
    ASSET_MAX_IMAGE_BYTES,
    ASSET_MAX_PDF_BYTES,
    formatBytesReadable,
    isPdfFile,
    isImageFile,
} from "@/Services/fileCompressionHelper";

const props = defineProps({
    show: { type: Boolean, default: false },
    editingSurat: { type: Object, default: null },
    defaultJenis: { type: String, default: "keluar" },
    klasifikasiList: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    kopConfig: { type: Object, default: null },
    unitSppg: { type: Object, default: null },
    pejabatSppg: { type: Object, default: () => ({}) },
    nextNumbers: { type: Object, default: () => ({}) },
});

const emit = defineEmits(["close", "saved"]);

const todayIso = () => new Date().toISOString().slice(0, 10);

const richEditorRef = ref(null);
const form = ref(createInitialState());
const selectedFile = ref(null);
const removeExistingFile = ref(false);
const compressingFile = ref(false);
const compressionMessage = ref("");
const compressionError = ref("");
const loadingNumber = ref(false);
const numberFormatHint = ref("");
const autoArchivePdf = ref(true);
const submitting = ref(false);
const errors = ref({});
const autoFetchEnabled = ref(true);
const selectedInsertPetugasId = ref("");

function createInitialState() {
    const firstKlas =
        props.klasifikasiList.find((k) => k.is_default) ||
        props.klasifikasiList[0] ||
        { kode: "UM", nama: "Umum" };
    const jenis = props.defaultJenis === "masuk" ? "masuk" : "keluar";
    const presetNumber = props.nextNumbers?.[jenis] || null;
    const baseMeta = {
        jenis_surat: jenis,
        kategori_kode: firstKlas.kode,
        kategori_nama: firstKlas.nama,
        nomor_surat: jenis === "keluar" && presetNumber ? presetNumber.nomor_surat : "",
        nomor_urut: jenis === "keluar" && presetNumber ? presetNumber.nomor_urut : null,
        tanggal_surat: todayIso(),
        tanggal_diterima_dikirim: todayIso(),
        asal_atau_tujuan: "",
        perihal: "",
        lampiran: "-",
        ringkasan_isi: "",
        sifat_surat: "biasa",
        mode_pembuatan: jenis === "keluar" ? "generator" : "upload",
        template_kode: "undangan",
        status: jenis === "masuk" ? "diterima" : "draft",
        perlu_tindak_lanjut: jenis === "masuk",
        batas_tindak_lanjut: "",
        catatan_tindak_lanjut: "",
    };

    return {
        ...baseMeta,
        konten_generator: {
            body_html: buildTemplateHtml(
                "undangan",
                baseMeta,
                props.kopConfig,
                props.unitSppg,
                props.pejabatSppg,
            ),
            show_kop: true,
            page_margin: 20,
            paper_size: "a4",
            page_number_mode: "none",
            kop_override: null,
        },
    };
}

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        errors.value = {};
        selectedFile.value = null;
        removeExistingFile.value = false;
        compressionMessage.value = "";
        compressionError.value = "";
        submitting.value = false;
        selectedInsertPetugasId.value = "";

        if (props.editingSurat) {
            const s = props.editingSurat;
            autoFetchEnabled.value = false;
            const tplKode = s.template_kode || "undangan";
            const bodyHtml = ensureSuratHtml(
                s,
                props.kopConfig,
                props.unitSppg,
                props.pejabatSppg,
            );
            form.value = {
                jenis_surat: s.jenis_surat || "keluar",
                kategori_kode: s.kategori_kode || "UM",
                kategori_nama: s.kategori_nama || "Umum",
                nomor_surat: s.nomor_surat || "",
                nomor_urut: s.nomor_urut || null,
                tanggal_surat: s.tanggal_surat || todayIso(),
                tanggal_diterima_dikirim: s.tanggal_diterima_dikirim || s.tanggal_surat || todayIso(),
                asal_atau_tujuan: s.asal_atau_tujuan || "",
                perihal: s.perihal || "",
                lampiran: s.lampiran || "-",
                ringkasan_isi: s.ringkasan_isi || "",
                sifat_surat: s.sifat_surat || "biasa",
                mode_pembuatan: s.mode_pembuatan || "upload",
                template_kode: tplKode,
                konten_generator: {
                    body_html: bodyHtml,
                    show_kop: s.konten_generator?.show_kop !== false && s.konten_generator?.show_kop !== "0",
                    page_margin: Number(s.konten_generator?.page_margin || 20),
                    paper_size: s.konten_generator?.paper_size === "f4" ? "f4" : "a4",
                    page_number_mode: s.konten_generator?.page_number_mode || "none",
                    kop_override: s.konten_generator?.kop_override || null,
                },
                status: s.status || "diterima",
                perlu_tindak_lanjut: Boolean(s.perlu_tindak_lanjut),
                batas_tindak_lanjut: s.batas_tindak_lanjut || "",
                catatan_tindak_lanjut: s.catatan_tindak_lanjut || "",
            };
            autoArchivePdf.value = s.mode_pembuatan === "generator" && !s.file_uuid;
        } else {
            autoFetchEnabled.value = true;
            form.value = createInitialState();
            autoArchivePdf.value = true;
            if (form.value.jenis_surat === "keluar") {
                fetchNextNumber();
            }
        }
    },
);

// Sinkronisasi metadata ke placeholder [data-meta="..."] dalam editor teks secara real-time
watch(
    () => [
        form.value.nomor_surat,
        form.value.perihal,
        form.value.asal_atau_tujuan,
        form.value.tanggal_surat,
        form.value.lampiran,
        form.value.sifat_surat,
    ],
    () => {
        if (!props.show || form.value.mode_pembuatan !== "generator" || !richEditorRef.value) return;
        richEditorRef.value.syncMetaField("nomor_surat", form.value.nomor_surat || "001/SPPG/...");
        richEditorRef.value.syncMetaField("perihal", form.value.perihal || "Perihal Surat");
        richEditorRef.value.syncMetaField("tujuan", form.value.asal_atau_tujuan || "Bapak/Ibu Penerima Surat");
        richEditorRef.value.syncMetaField("tanggal_surat", formatTanggalIndoSurat(form.value.tanggal_surat));
        richEditorRef.value.syncMetaField("lampiran", form.value.lampiran || "-");
        const sVal = String(form.value.sifat_surat || "Biasa");
        richEditorRef.value.syncMetaField("sifat", sVal.charAt(0).toUpperCase() + sVal.slice(1));
    },
);

const isEditMode = computed(() => Boolean(props.editingSurat?.id));
const isKeluar = computed(() => form.value.jenis_surat === "keluar");
const isGenerator = computed(() => form.value.mode_pembuatan === "generator");

const activeKlasifikasiList = computed(() =>
    props.klasifikasiList.filter((k) => k.is_aktif !== false),
);

async function fetchNextNumber(forceReplace = false) {
    if (!forceReplace && !autoFetchEnabled.value && isEditMode.value) return;
    loadingNumber.value = true;
    try {
        const res = await axios.get(route("persuratan.next-number"), {
            params: {
                jenis_surat: form.value.jenis_surat,
                kategori_kode: form.value.kategori_kode,
                tanggal_surat: form.value.tanggal_surat,
                exclude_id: props.editingSurat?.id || undefined,
            },
        });
        if (res.data?.nomor_surat) {
            form.value.nomor_surat = res.data.nomor_surat;
            form.value.nomor_urut = res.data.nomor_urut;
            numberFormatHint.value = res.data.format_nomor || "";
        }
    } catch {
        // Abaikan
    } finally {
        loadingNumber.value = false;
    }
}

function handleJenisChange(jenis) {
    form.value.jenis_surat = jenis;
    if (!isEditMode.value) {
        if (jenis === "masuk") {
            form.value.mode_pembuatan = "upload";
            form.value.status = "diterima";
            form.value.perlu_tindak_lanjut = true;
            form.value.nomor_surat = "";
            form.value.nomor_urut = null;
        } else {
            form.value.mode_pembuatan = "generator";
            form.value.status = "draft";
            form.value.perlu_tindak_lanjut = false;
            fetchNextNumber(true);
        }
    }
}

function handleKlasifikasiChange() {
    const found = props.klasifikasiList.find(
        (k) => k.kode === form.value.kategori_kode,
    );
    if (found) {
        form.value.kategori_nama = found.nama;
    }
    if (!isEditMode.value && isKeluar.value) {
        fetchNextNumber(true);
    }
}

function applyTemplate(templateKode) {
    const tpl = SURAT_TEMPLATES.find((t) => t.kode === templateKode);
    form.value.template_kode = templateKode;
    form.value.konten_generator = {
        ...form.value.konten_generator,
        body_html: buildTemplateHtml(
            templateKode,
            form.value,
            props.kopConfig,
            props.unitSppg,
            props.pejabatSppg,
        ),
    };
    if (tpl?.kategori_kode && props.klasifikasiList.some((k) => k.kode === tpl.kategori_kode)) {
        form.value.kategori_kode = tpl.kategori_kode;
        handleKlasifikasiChange();
    }
}

function insertPetugasToEditor() {
    if (!selectedInsertPetugasId.value || !richEditorRef.value) return;
    const p = props.petugasList.find(
        (x) => String(x.id) === String(selectedInsertPetugasId.value),
    );
    if (!p) return;
    richEditorRef.value.insertHtmlSnippet(
        `<p><strong>${p.nama}</strong> (${p.jabatan || "Petugas SPPG"})${p.no_telp ? ` - Telp: ${p.no_telp}` : ""}</p>`,
    );
    selectedInsertPetugasId.value = "";
}

async function handleFileInput(event) {
    const file = event.target?.files?.[0];
    if (!file) return;
    compressionError.value = "";
    compressionMessage.value = "";

    const isPdf = isPdfFile(file);
    const isImg = isImageFile(file);
    if (!isPdf && !isImg) {
        compressionError.value = "Format berkas harus PDF, JPG, JPEG, PNG, atau WEBP.";
        return;
    }

    const limit = isPdf ? ASSET_MAX_PDF_BYTES : ASSET_MAX_IMAGE_BYTES;
    if (file.size <= limit) {
        selectedFile.value = file;
        removeExistingFile.value = false;
        compressionMessage.value = `Siap unggah: ${file.name} (${formatBytesReadable(file.size)})`;
        return;
    }

    compressingFile.value = true;
    compressionMessage.value = `Ukuran ${formatBytesReadable(file.size)} melebihi batas ${formatBytesReadable(limit)}. Sedang mengompres otomatis...`;
    try {
        const res = await compressAssetFileToMaxBytes(
            file,
            ASSET_MAX_IMAGE_BYTES,
            ASSET_MAX_PDF_BYTES,
            (msg) => {
                if (typeof msg === "string") compressionMessage.value = msg;
            },
        );
        selectedFile.value = res.file;
        removeExistingFile.value = false;
        compressionMessage.value = `Terkompresi: ${formatBytesReadable(res.originalSize)} -> ${formatBytesReadable(res.finalSize)}`;
    } catch (err) {
        compressionError.value = err?.message || "Gagal mengompres file. Pilih file yang lebih kecil.";
        selectedFile.value = null;
    } finally {
        compressingFile.value = false;
    }
}

async function previewDownloadPdf() {
    await exportSuratPdf(form.value, {
        kopConfig: props.kopConfig,
        unitSppg: props.unitSppg,
        pejabatSppg: props.pejabatSppg,
        skipLogoWarning: false,
        returnBlob: false,
    });
}

async function handleSubmit() {
    if (submitting.value || compressingFile.value) return;
    errors.value = {};
    submitting.value = true;

    try {
        let fileToUpload = selectedFile.value;

        if (!fileToUpload && isGenerator.value && autoArchivePdf.value) {
            const generated = await exportSuratPdf(form.value, {
                kopConfig: props.kopConfig,
                unitSppg: props.unitSppg,
                pejabatSppg: props.pejabatSppg,
                skipLogoWarning: true,
                returnBlob: true,
            });
            if (generated?.blob) {
                fileToUpload = new File([generated.blob], generated.filename, {
                    type: "application/pdf",
                });
            }
        }

        const fd = new FormData();
        if (isEditMode.value) {
            fd.append("_method", "PUT");
        }
        fd.append("jenis_surat", form.value.jenis_surat);
        fd.append("kategori_kode", form.value.kategori_kode);
        fd.append("kategori_nama", form.value.kategori_nama || "");
        fd.append("nomor_surat", form.value.nomor_surat || "");
        if (form.value.nomor_urut) {
            fd.append("nomor_urut", String(form.value.nomor_urut));
        }
        fd.append("tanggal_surat", form.value.tanggal_surat);
        if (form.value.tanggal_diterima_dikirim) {
            fd.append("tanggal_diterima_dikirim", form.value.tanggal_diterima_dikirim);
        }
        fd.append("asal_atau_tujuan", form.value.asal_atau_tujuan);
        fd.append("perihal", form.value.perihal);
        fd.append("lampiran", form.value.lampiran || "");
        fd.append("ringkasan_isi", form.value.ringkasan_isi || "");
        fd.append("sifat_surat", form.value.sifat_surat);
        fd.append("mode_pembuatan", form.value.mode_pembuatan);
        if (isGenerator.value) {
            fd.append("template_kode", form.value.template_kode || "custom");
            fd.append(
                "konten_generator[body_html]",
                form.value.konten_generator?.body_html || "",
            );
            fd.append(
                "konten_generator[show_kop]",
                form.value.konten_generator?.show_kop === false ? "0" : "1",
            );
            fd.append(
                "konten_generator[page_margin]",
                String(form.value.konten_generator?.page_margin || 20),
            );
            fd.append(
                "konten_generator[paper_size]",
                form.value.konten_generator?.paper_size || "a4",
            );
            fd.append(
                "konten_generator[page_number_mode]",
                form.value.konten_generator?.page_number_mode || "none",
            );
            if (form.value.konten_generator?.kop_override) {
                Object.entries(form.value.konten_generator.kop_override).forEach(([k, v]) => {
                    fd.append(`konten_generator[kop_override][${k}]`, v ?? "");
                });
            }
        }
        fd.append("status", form.value.status);
        fd.append("perlu_tindak_lanjut", form.value.perlu_tindak_lanjut ? "1" : "0");
        if (form.value.batas_tindak_lanjut) {
            fd.append("batas_tindak_lanjut", form.value.batas_tindak_lanjut);
        }
        fd.append("catatan_tindak_lanjut", form.value.catatan_tindak_lanjut || "");
        if (removeExistingFile.value) {
            fd.append("remove_file", "1");
        }
        if (fileToUpload) {
            fd.append("file", fileToUpload);
        }

        const url = isEditMode.value
            ? route("persuratan.update", props.editingSurat.id)
            : route("persuratan.store");

        await axios.post(url, fd, {
            headers: {
                Accept: "application/json",
                "Content-Type": "multipart/form-data",
            },
        });

        emit("saved");
        emit("close");
        router.reload({ preserveScroll: true });
    } catch (err) {
        if (err?.response?.status === 422 && err?.response?.data?.errors) {
            errors.value = err.response.data.errors;
        } else {
            errors.value = {
                general: [
                    err?.response?.data?.message ||
                        "Terjadi kesalahan saat menyimpan data surat.",
                ],
            };
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            role="dialog"
            aria-modal="true"
            aria-label="Form Surat Menyurat"
            tabindex="-1"
            @keydown.esc="emit('close')"
            class="fixed inset-0 z-[10000] flex items-center justify-center p-2 sm:p-4 bg-slate-900/65"
        >
        <div
            class="relative w-full max-w-5xl max-h-[95vh] flex flex-col bg-white rounded-xl shadow-lg border border-slate-200 overflow-hidden"
        >
            <!-- Header Modal -->
            <div
                class="flex items-center justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-200 bg-slate-50/80 shrink-0"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div
                        class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0"
                    >
                        <FileText class="w-5 h-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-base sm:text-lg font-bold text-slate-900 truncate">
                            {{
                                isEditMode
                                    ? `Edit ${isKeluar ? "Surat Keluar" : "Surat Masuk"}`
                                    : isKeluar
                                      ? "Buat Surat Keluar SPPG"
                                      : "Catat Surat Masuk Baru"
                            }}
                        </h3>
                        <p class="text-xs text-slate-500 truncate">
                            Tulis surat langsung di editor teks ber-Kop SPPG atau unggah arsip PDF/foto scan.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    aria-label="Tutup form surat"
                    @click="emit('close')"
                    class="p-2 rounded-lg text-slate-600 hover:text-slate-800 hover:bg-slate-200/70 transition-colors cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Body Scrollable -->
            <form @submit.prevent="handleSubmit" class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-5">
                <div
                    v-if="errors.general?.length"
                    class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start gap-2"
                >
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                    <span>{{ errors.general[0] }}</span>
                </div>

                <!-- Pilihan Jenis Surat & Mode Pembuatan -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Jenis Agenda Surat
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="handleJenisChange('masuk')"
                                :class="[
                                    'px-3 py-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer',
                                    form.jenis_surat === 'masuk'
                                        ? 'bg-emerald-50 border-emerald-500 text-emerald-800 shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                ]"
                            >
                                Surat Masuk
                            </button>
                            <button
                                type="button"
                                @click="handleJenisChange('keluar')"
                                :class="[
                                    'px-3 py-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer',
                                    form.jenis_surat === 'keluar'
                                        ? 'bg-blue-50 border-blue-500 text-blue-800 shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                ]"
                            >
                                Surat Keluar
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Metode Dokumen
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="form.mode_pembuatan = 'generator'"
                                :class="[
                                    'px-3 py-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-all cursor-pointer',
                                    isGenerator
                                        ? 'bg-indigo-50 border-indigo-500 text-indigo-800 shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                ]"
                            >
                                <FileText class="w-3.5 h-3.5" />
                                Editor Teks (Kop Resmi)
                            </button>
                            <button
                                type="button"
                                @click="form.mode_pembuatan = 'upload'"
                                :class="[
                                    'px-3 py-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-all cursor-pointer',
                                    !isGenerator
                                        ? 'bg-slate-900 border-slate-900 text-white shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                ]"
                            >
                                <UploadCloud class="w-3.5 h-3.5" />
                                Upload Scan / PDF
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Identitas Nomor, Klasifikasi & Tanggal -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Klasifikasi Surat *
                            </label>
                            <select
                                v-model="form.kategori_kode"
                                @change="handleKlasifikasiChange"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            >
                                <option
                                    v-for="k in activeKlasifikasiList"
                                    :key="k.id"
                                    :value="k.kode"
                                >
                                    {{ k.kode }} - {{ k.nama }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Tanggal Surat *
                            </label>
                            <input
                                v-model="form.tanggal_surat"
                                type="date"
                                required
                                @change="!isEditMode && isKeluar && fetchNextNumber(true)"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                {{ isKeluar ? "Tanggal Kirim" : "Tanggal Diterima" }}
                            </label>
                            <input
                                v-model="form.tanggal_diterima_dikirim"
                                type="date"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label class="text-xs font-semibold text-slate-700">
                                    Nomor Surat {{ isKeluar ? "*" : "(Kosongkan utk otomatis / isi sesuai pengirim)" }}
                                </label>
                                <button
                                    type="button"
                                    @click="fetchNextNumber(true)"
                                    :disabled="loadingNumber"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-primary hover:underline cursor-pointer"
                                >
                                    <RefreshCw :class="['w-3 h-3', loadingNumber ? 'animate-spin' : '']" />
                                    Ambil Nomor Otomatis
                                </button>
                            </div>
                            <input
                                v-model="form.nomor_surat"
                                type="text"
                                :required="isKeluar"
                                placeholder="Contoh: 001/SPPG-QQCV0LUG/UND/XII/2026"
                                class="w-full rounded-xl border-slate-300 text-sm font-mono focus:border-primary focus:ring-primary"
                            />
                            <p v-if="errors.nomor_surat" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ errors.nomor_surat[0] }}
                            </p>
                            <p v-else-if="numberFormatHint" class="mt-1 text-[11px] text-slate-500">
                                Pola aktif: <span class="font-mono">{{ numberFormatHint }}</span>
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Sifat / Prioritas Surat
                            </label>
                            <select
                                v-model="form.sifat_surat"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            >
                                <option value="biasa">Biasa</option>
                                <option value="penting">Penting</option>
                                <option value="segera">Segera / Mendesak</option>
                                <option value="rahasia">Rahasia (Admin Saja)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                {{ isKeluar ? "Tujuan / Penerima Surat *" : "Asal / Pengirim Surat *" }}
                            </label>
                            <input
                                v-model="form.asal_atau_tujuan"
                                type="text"
                                required
                                :placeholder="isKeluar ? 'Contoh: Kepala SDN 1 Tegallinggah / Dinas Pendidikan' : 'Contoh: Badan Gizi Nasional / Puskesmas Sukasada'"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            />
                            <p v-if="errors.asal_atau_tujuan" class="mt-1 text-xs text-rose-600">
                                {{ errors.asal_atau_tujuan[0] }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Lampiran
                            </label>
                            <input
                                v-model="form.lampiran"
                                type="text"
                                placeholder="- / 1 Berkas"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Perihal / Subjek Surat *
                        </label>
                        <input
                            v-model="form.perihal"
                            type="text"
                            required
                            placeholder="Contoh: Undangan Rapat Koordinasi Distribusi Menu MBG Periode 17"
                            class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                        />
                        <p v-if="errors.perihal" class="mt-1 text-xs text-rose-600">
                            {{ errors.perihal[0] }}
                        </p>
                    </div>
                </div>

                <!-- EDITOR TEKS SURAT RESMI (WYSIWYG BER-KOP SPPG) -->
                <div
                    v-if="isGenerator"
                    class="p-4 rounded-2xl border-2 border-indigo-200 bg-indigo-50/30 space-y-3.5"
                >
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-indigo-100 pb-3">
                        <div class="flex items-center gap-2">
                            <FileText class="w-4 h-4 text-indigo-600 shrink-0" />
                            <div>
                                <h4 class="text-sm font-bold text-slate-900">
                                    Editor Teks Surat Resmi Ber-Kop SPPG
                                </h4>
                                <p class="text-[11px] text-slate-600">
                                    Pilih template lalu sunting langsung naskah surat di kertas di bawah ini layaknya Microsoft Word.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="previewDownloadPdf"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-indigo-200 text-xs font-bold text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer shrink-0"
                        >
                            <Download class="w-3.5 h-3.5" />
                            Pratinjau / Download PDF
                        </button>
                    </div>

                    <!-- Template Selector + Quick Helper -->
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="tpl in SURAT_TEMPLATES"
                                :key="tpl.kode"
                                type="button"
                                @click="applyTemplate(tpl.kode)"
                                :class="[
                                    'px-3 py-1.5 rounded-xl text-xs font-semibold border transition-all cursor-pointer',
                                    form.template_kode === tpl.kode
                                        ? 'bg-indigo-600 border-indigo-600 text-white shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-700 hover:border-indigo-300',
                                ]"
                            >
                                {{ tpl.nama }}
                            </button>
                            <button
                                type="button"
                                @click="applyTemplate(form.template_kode || 'undangan')"
                                title="Reset naskah sesuai template terpilih"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 text-[11px] font-semibold text-slate-600 hover:text-indigo-700 cursor-pointer"
                            >
                                <RotateCcw class="w-3 h-3" />
                                Reset Template
                            </button>
                        </div>

                        <div v-if="petugasList.length" class="flex items-center gap-1.5 shrink-0">
                            <select
                                v-model="selectedInsertPetugasId"
                                class="rounded-xl border-slate-300 text-xs py-1.5 max-w-[200px]"
                            >
                                <option value="">+ Sisipkan Petugas...</option>
                                <option v-for="p in petugasList" :key="p.id" :value="p.id">
                                    {{ p.nama }} ({{ p.jabatan || "Petugas" }})
                                </option>
                            </select>
                            <button
                                type="button"
                                @click="insertPetugasToEditor"
                                :disabled="!selectedInsertPetugasId"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold disabled:opacity-40 cursor-pointer"
                            >
                                <UserPlus class="w-3.5 h-3.5" />
                                Sisipkan
                            </button>
                        </div>
                    </div>

                    <!-- Rich Text Document Editor -->
                    <RichSuratEditor
                        ref="richEditorRef"
                        v-model="form.konten_generator.body_html"
                        v-model:show-kop="form.konten_generator.show_kop"
                        v-model:margin-mm="form.konten_generator.page_margin"
                        v-model:paper-size="form.konten_generator.paper_size"
                        v-model:page-number-mode="form.konten_generator.page_number_mode"
                        v-model:kop-override="form.konten_generator.kop_override"
                        :kop-config="kopConfig"
                        :unit-sppg="unitSppg"
                        :pejabat-sppg="pejabatSppg"
                        @download-pdf="previewDownloadPdf"
                    />

                    <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border border-indigo-200 cursor-pointer">
                        <input
                            v-model="autoArchivePdf"
                            type="checkbox"
                            class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span class="text-xs text-slate-700">
                            <strong class="block text-slate-900">Arsipkan Otomatis PDF ke Aset Digital (Cloudflare R2) saat Disimpan</strong>
                            Hasil editor teks otomatis di-render ke PDF A4 ber-Kop SPPG dan disimpan sebagai arsip privat (muncul di Aset Digital -> Lainnya).
                        </span>
                    </label>
                </div>

                <!-- Ringkasan & Upload File Scan / Lampiran -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Ringkasan / Catatan Isi Surat
                        </label>
                        <textarea
                            v-model="form.ringkasan_isi"
                            rows="4"
                            placeholder="Ringkasan poin penting agar mudah dicari di Buku Agenda..."
                            class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                        ></textarea>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-semibold text-slate-700">
                            {{ isGenerator ? "Lampiran Tambahan (Opsional, menimpa PDF generator)" : "File Scan / PDF Surat (PDF maks. 5MB / Gambar maks. 100KB)" }}
                        </label>
                        <label
                            class="flex flex-col items-center justify-center p-4 rounded-xl border-2 border-dashed border-slate-300 hover:border-primary bg-slate-50/70 transition-colors cursor-pointer text-center"
                        >
                            <Loader2 v-if="compressingFile" class="w-6 h-6 text-primary animate-spin mb-1" />
                            <UploadCloud v-else class="w-6 h-6 text-slate-600 mb-1" />
                            <span class="text-xs font-semibold text-slate-700">
                                {{ selectedFile ? selectedFile.name : "Klik untuk pilih PDF atau Foto Scan" }}
                            </span>
                            <span class="text-[11px] text-slate-600 mt-0.5">
                                Otomatis dikompres jika melebihi batas ukuran
                            </span>
                            <input
                                type="file"
                                accept="application/pdf,image/jpeg,image/png,image/webp"
                                class="hidden"
                                @change="handleFileInput"
                            />
                        </label>
                        <p v-if="compressionMessage" class="text-[11px] text-emerald-700 font-medium">
                            {{ compressionMessage }}
                        </p>
                        <p v-if="compressionError || errors.file" class="text-[11px] text-rose-600 font-medium">
                            {{ compressionError || errors.file?.[0] }}
                        </p>
                        <div
                            v-if="editingSurat?.file_uuid && !selectedFile && !removeExistingFile"
                            class="flex items-center justify-between p-2 rounded-lg bg-slate-100 text-xs text-slate-700"
                        >
                            <span class="truncate">{{ editingSurat.file_nama_asli || "Berkas arsip tersimpan" }}</span>
                            <button
                                type="button"
                                @click="removeExistingFile = true"
                                class="text-rose-600 font-semibold hover:underline ml-2 shrink-0 cursor-pointer"
                            >
                                Hapus File
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Status & Pengingat Tindak Lanjut -->
                <div class="p-4 rounded-2xl bg-amber-50/60 border border-amber-200/80 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 items-end">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Status Surat *
                            </label>
                            <select
                                v-model="form.status"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-primary focus:ring-primary"
                            >
                                <option value="draft">Draft</option>
                                <option value="diterima">Diterima</option>
                                <option value="perlu_tindak_lanjut">Perlu Tindak Lanjut</option>
                                <option value="diproses">Diproses / Disposisi</option>
                                <option value="terkirim">Terkirim</option>
                                <option value="selesai">Selesai</option>
                                <option value="diarsipkan">Diarsipkan</option>
                            </select>
                        </div>

                        <div>
                            <label class="flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer pb-2">
                                <input
                                    v-model="form.perlu_tindak_lanjut"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                />
                                Pantau sebagai Pengingat Aktif
                            </label>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Batas Waktu / Tenggat (Deadline)
                            </label>
                            <input
                                v-model="form.batas_tindak_lanjut"
                                type="date"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-amber-500 focus:ring-amber-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Catatan Tindak Lanjut / Arahan Singkat
                        </label>
                        <input
                            v-model="form.catatan_tindak_lanjut"
                            type="text"
                            placeholder="Contoh: Harus dibalas paling lambat Jumat atau didisposisikan ke Staf Gizi"
                            class="w-full rounded-xl border-slate-300 text-sm"
                        />
                    </div>
                </div>
            </form>

            <!-- Footer -->
            <div
                class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 px-4 sm:px-6 py-3.5 border-t border-slate-200 bg-slate-50/90 shrink-0"
            >
                <button
                    type="button"
                    @click="emit('close')"
                    class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="handleSubmit"
                    :disabled="submitting || compressingFile"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 disabled:opacity-60 cursor-pointer"
                >
                    <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                    <CheckCircle2 v-else class="w-4 h-4" />
                    {{ submitting ? "Menyimpan..." : isEditMode ? "Simpan Perubahan" : "Simpan Agenda Surat" }}
                </button>
            </div>
        </div>
        </div>
    </Teleport>
</template>
