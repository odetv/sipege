<script setup>
import { ref, computed } from "vue";
import { router } from "@inertiajs/vue3";
import {
    X,
    FileText,
    Download,
    ExternalLink,
    Send,
    Clock,
    CheckCircle2,
    Trash2,
    UserCheck,
    AlertTriangle,
    Calendar,
    Printer,
} from "lucide-vue-next";
import {
    ensureSuratHtml,
    exportSuratPdf,
    formatTanggalIndoSurat,
} from "@/Services/exportSuratPdfHelper";

const props = defineProps({
    show: { type: Boolean, default: false },
    surat: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
    currentUserId: { type: Number, default: null },
    userList: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    kopConfig: { type: Object, default: null },
    unitSppg: { type: Object, default: null },
    pejabatSppg: { type: Object, default: () => ({}) },
});

const emit = defineEmits(["close", "edit"]);

const newDisp = ref({
    targetMode: "user", // 'user' | 'petugas' | 'manual'
    ke_user_id: "",
    ke_petugas_id: "",
    ke_nama: "",
    instruksi: "",
    batas_waktu: "",
});
const submittingDisp = ref(false);
const updatingDispId = ref(null);
const editNoteMap = ref({});

const fileStreamUrl = computed(() =>
    props.surat?.file_uuid
        ? route("persuratan.file.stream", props.surat.file_uuid)
        : null,
);
const fileDownloadUrl = computed(() =>
    props.surat?.file_uuid
        ? route("persuratan.file.stream", { uuid: props.surat.file_uuid, download: 1 })
        : null,
);

const isImageAttachment = computed(() => {
    const name = String(props.surat?.file_nama_asli || "").toLowerCase();
    return /\.(jpg|jpeg|png|webp|gif)$/.test(name);
});

const safeBodyHtmlPreview = computed(() => {
    if (!props.surat || props.surat.mode_pembuatan !== "generator") return "";
    const raw = ensureSuratHtml(
        props.surat,
        props.kopConfig,
        props.unitSppg,
        props.pejabatSppg,
    );
    if (typeof DOMParser === "undefined") return "";
    const doc = new DOMParser().parseFromString(raw, "text/html");
    doc.querySelectorAll("script, style, iframe, object, embed").forEach((el) => el.remove());
    doc.body.querySelectorAll("*").forEach((el) => {
        Array.from(el.attributes).forEach((attr) => {
            if (attr.name.toLowerCase().startsWith("on")) {
                el.removeAttribute(attr.name);
            }
        });
    });
    return doc.body.innerHTML;
});

const dispStatusBadgeMap = {
    menunggu: { label: "Menunggu", cls: "bg-slate-100 text-slate-700 border-slate-200" },
    dibaca: { label: "Dibaca", cls: "bg-sky-50 text-sky-700 border-sky-200" },
    dikerjakan: { label: "Dikerjakan", cls: "bg-amber-50 text-amber-800 border-amber-200" },
    selesai: { label: "Selesai", cls: "bg-emerald-50 text-emerald-700 border-emerald-200" },
};

function canUpdateDisposisi(d) {
    return props.canManage || Number(d.ke_user_id) === Number(props.currentUserId);
}

function submitDisposisi() {
    if (!props.surat?.id || submittingDisp.value) return;
    if (!newDisp.value.instruksi.trim()) return;

    const payload = {
        instruksi: newDisp.value.instruksi.trim(),
        batas_waktu: newDisp.value.batas_waktu || props.surat.batas_tindak_lanjut || null,
        ke_user_id: newDisp.value.targetMode === "user" ? newDisp.value.ke_user_id || null : null,
        ke_petugas_id:
            newDisp.value.targetMode === "petugas" ? newDisp.value.ke_petugas_id || null : null,
        ke_nama: newDisp.value.targetMode === "manual" ? newDisp.value.ke_nama : "",
    };

    submittingDisp.value = true;
    router.post(route("persuratan.disposisi.store", props.surat.id), payload, {
        preserveScroll: true,
        onSuccess: () => {
            newDisp.value = {
                targetMode: "user",
                ke_user_id: "",
                ke_petugas_id: "",
                ke_nama: "",
                instruksi: "",
                batas_waktu: "",
            };
        },
        onFinish: () => {
            submittingDisp.value = false;
        },
    });
}

function changeDisposisiStatus(d, nextStatus) {
    if (updatingDispId.value) return;
    updatingDispId.value = d.id;
    const catatan =
        editNoteMap.value[d.id] !== undefined
            ? editNoteMap.value[d.id]
            : d.catatan_hasil || "";

    router.patch(
        route("persuratan.disposisi.update", d.id),
        {
            status_disposisi: nextStatus,
            catatan_hasil: catatan,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                updatingDispId.value = null;
            },
        },
    );
}

function deleteDisposisi(d) {
    router.delete(route("persuratan.disposisi.destroy", d.id), {
        preserveScroll: true,
    });
}

function markSuratDone() {
    if (!props.surat?.id) return;
    router.patch(
        route("persuratan.status", props.surat.id),
        { status: "selesai" },
        { preserveScroll: true },
    );
}

async function downloadGeneratedPdf() {
    if (!props.surat) return;
    await exportSuratPdf(props.surat, {
        kopConfig: props.kopConfig,
        unitSppg: props.unitSppg,
        pejabatSppg: props.pejabatSppg,
    });
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && surat"
            role="dialog"
            aria-modal="true"
            aria-label="Detail dan Disposisi Surat"
            tabindex="-1"
            @keydown.esc="emit('close')"
            class="fixed inset-0 z-[10000] flex items-center justify-center p-2 sm:p-4 bg-slate-900/65"
        >
        <div
            class="relative w-full max-w-4xl max-h-[94vh] flex flex-col bg-white rounded-xl shadow-lg border border-slate-200 overflow-hidden"
        >
            <!-- Header -->
            <div
                class="flex items-start justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-200 bg-slate-50/90 shrink-0"
            >
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-md text-[11px] font-bold uppercase',
                                surat.jenis_surat === 'masuk'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-blue-100 text-blue-800',
                            ]"
                        >
                            Surat {{ surat.jenis_surat }}
                        </span>
                        <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-200/80 text-slate-700">
                            {{ surat.kategori_kode }} - {{ surat.kategori_nama }}
                        </span>
                        <span class="px-2 py-0.5 rounded-md text-[11px] font-mono bg-white border border-slate-200 text-slate-700">
                            {{ surat.nomor_surat }}
                        </span>
                    </div>
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 leading-snug">
                        {{ surat.perihal }}
                    </h3>
                </div>
                <button
                    type="button"
                    aria-label="Tutup modal detail surat"
                    @click="emit('close')"
                    class="p-2 rounded-lg text-slate-600 hover:text-slate-800 hover:bg-slate-200/70 cursor-pointer shrink-0"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-5">
                <!-- Metadata & Actions -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 rounded-2xl bg-slate-50 border border-slate-200/80 text-xs">
                    <div>
                        <span class="block text-slate-500 font-medium">
                            {{ surat.jenis_surat === "masuk" ? "Pengirim / Asal" : "Tujuan Penerima" }}
                        </span>
                        <span class="font-bold text-slate-900 mt-0.5 block">{{ surat.asal_atau_tujuan }}</span>
                    </div>
                    <div>
                        <span class="block text-slate-500 font-medium">Tanggal Surat</span>
                        <span class="font-bold text-slate-900 mt-0.5 block">{{ formatTanggalIndoSurat(surat.tanggal_surat) }}</span>
                    </div>
                    <div>
                        <span class="block text-slate-500 font-medium">Batas Tindak Lanjut</span>
                        <span class="font-bold text-slate-900 mt-0.5 block">
                            {{ surat.batas_tindak_lanjut ? formatTanggalIndoSurat(surat.batas_tindak_lanjut) : "Tidak ditentukan" }}
                        </span>
                    </div>
                    <div>
                        <span class="block text-slate-500 font-medium">Status & Sifat</span>
                        <span class="font-bold text-slate-900 mt-0.5 block capitalize">
                            {{ String(surat.status || "").replaceAll("_", " ") }} ({{ surat.sifat_surat }})
                        </span>
                    </div>
                </div>

                <!-- Ringkasan / Catatan -->
                <div v-if="surat.ringkasan_isi || surat.catatan_tindak_lanjut" class="p-4 rounded-2xl border border-slate-200 space-y-2 text-xs">
                    <div v-if="surat.ringkasan_isi">
                        <span class="font-bold text-slate-700 block mb-0.5">Ringkasan Isi Surat:</span>
                        <p class="text-slate-600 whitespace-pre-line leading-relaxed">{{ surat.ringkasan_isi }}</p>
                    </div>
                    <div v-if="surat.catatan_tindak_lanjut" class="pt-2 border-t border-slate-100">
                        <span class="font-bold text-amber-800 block mb-0.5">Arahan / Catatan Tindak Lanjut:</span>
                        <p class="text-amber-700">{{ surat.catatan_tindak_lanjut }}</p>
                    </div>
                </div>

                <!-- Lampiran Arsip Digital & Export PDF -->
                <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <FileText class="w-4 h-4 text-primary" />
                            <h4 class="text-sm font-bold text-slate-900">Arsip Digital & Cetak Resmi</h4>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="surat.mode_pembuatan === 'generator'"
                                type="button"
                                @click="downloadGeneratedPdf"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 cursor-pointer"
                            >
                                <Printer class="w-3.5 h-3.5" />
                                Download Surat PDF (Kop SPPG)
                            </button>
                            <a
                                v-if="fileDownloadUrl"
                                :href="fileDownloadUrl"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800"
                            >
                                <Download class="w-3.5 h-3.5" />
                                Unduh Berkas
                            </a>
                            <a
                                v-if="fileStreamUrl"
                                :href="fileStreamUrl"
                                target="_blank"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50"
                            >
                                <ExternalLink class="w-3.5 h-3.5" />
                                Buka Tab Baru
                            </a>
                        </div>
                    </div>

                    <div v-if="fileStreamUrl" class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100">
                        <img
                            v-if="isImageAttachment"
                            :src="fileStreamUrl"
                            alt="Lampiran Surat"
                            width="640"
                            height="480"
                            class="max-h-80 w-auto mx-auto object-contain"
                        />
                        <iframe
                            v-else
                            :src="fileStreamUrl"
                            class="w-full h-72 sm:h-80 bg-white"
                            title="Pratinjau Dokumen Surat"
                        ></iframe>
                    </div>
                    <div
                        v-else-if="safeBodyHtmlPreview"
                        class="p-4 sm:p-6 rounded-xl border border-slate-200 bg-slate-50 max-h-96 overflow-y-auto"
                    >
                        <div
                            class="bg-white p-5 sm:p-6 border border-slate-200 rounded-sm text-xs sm:text-sm leading-relaxed text-slate-900 shadow-2xs"
                            style="font-family: 'Times New Roman', Times, serif;"
                            v-html="safeBodyHtmlPreview"
                        ></div>
                    </div>
                    <p v-else class="text-xs text-slate-500 italic">
                        Belum ada file scan/PDF terlampir.
                        {{ surat.mode_pembuatan === "generator" ? "Gunakan tombol Download Surat PDF di atas untuk mengunduh versi cetak ber-Kop SPPG." : "" }}
                    </p>
                </div>

                <!-- Disposisi & Tindak Lanjut -->
                <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <UserCheck class="w-4 h-4 text-primary" />
                            <h4 class="text-sm font-bold text-slate-900">
                                Lembar Disposisi & Pelacakan Tindak Lanjut ({{ surat.disposisis?.length || 0 }})
                            </h4>
                        </div>
                        <button
                            v-if="canManage && surat.status !== 'selesai'"
                            type="button"
                            @click="markSuratDone"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 cursor-pointer"
                        >
                            <CheckCircle2 class="w-3.5 h-3.5" />
                            Tandai Agenda Surat Selesai
                        </button>
                    </div>

                    <!-- Form Tambah Disposisi (Admin) -->
                    <div
                        v-if="canManage"
                        class="p-3.5 rounded-xl bg-white border border-slate-200 space-y-3"
                    >
                        <div class="text-xs font-bold text-slate-800">Teruskan / Disposisikan ke Staf</div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <select
                                v-model="newDisp.targetMode"
                                class="rounded-xl border-slate-300 text-xs"
                            >
                                <option value="user">Pilih Akun Pengguna Sistem</option>
                                <option value="petugas">Pilih Personel / Petugas SPPG</option>
                                <option value="manual">Tulis Nama Manual</option>
                            </select>

                            <select
                                v-if="newDisp.targetMode === 'user'"
                                v-model="newDisp.ke_user_id"
                                class="rounded-xl border-slate-300 text-xs"
                            >
                                <option value="">-- Pilih Akun Staf --</option>
                                <option v-for="u in userList" :key="u.id" :value="u.id">
                                    {{ u.nama_lengkap || u.nama }} ({{ u.role }})
                                </option>
                            </select>

                            <select
                                v-else-if="newDisp.targetMode === 'petugas'"
                                v-model="newDisp.ke_petugas_id"
                                class="rounded-xl border-slate-300 text-xs"
                            >
                                <option value="">-- Pilih Petugas SPPG --</option>
                                <option v-for="p in petugasList" :key="p.id" :value="p.id">
                                    {{ p.nama }} - {{ p.jabatan || "Petugas" }}
                                </option>
                            </select>

                            <input
                                v-else
                                v-model="newDisp.ke_nama"
                                type="text"
                                placeholder="Nama penerima disposisi..."
                                class="rounded-xl border-slate-300 text-xs"
                            />

                            <input
                                v-model="newDisp.batas_waktu"
                                type="date"
                                title="Batas waktu disposisi"
                                class="rounded-xl border-slate-300 text-xs"
                            />
                        </div>

                        <div class="flex flex-col sm:flex-row gap-2">
                            <input
                                v-model="newDisp.instruksi"
                                type="text"
                                placeholder="Tuliskan instruksi tindak lanjut (mis. Verifikasi peserta didik & balas sebelum Jumat)..."
                                class="flex-1 rounded-xl border-slate-300 text-xs"
                            />
                            <button
                                type="button"
                                @click="submitDisposisi"
                                :disabled="submittingDisp || !newDisp.instruksi.trim()"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 disabled:opacity-50 cursor-pointer shrink-0"
                            >
                                <Send class="w-3.5 h-3.5" />
                                Kirim Disposisi
                            </button>
                        </div>
                    </div>

                    <!-- Daftar Disposisi -->
                    <div v-if="surat.disposisis?.length" class="space-y-2.5">
                        <div
                            v-for="d in surat.disposisis"
                            :key="d.id"
                            class="p-3.5 rounded-xl bg-white border border-slate-200 space-y-2.5"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-bold text-slate-900">Kepada: {{ d.ke_nama }}</span>
                                        <span
                                            :class="[
                                                'px-2 py-0.5 rounded-md border text-[10px] font-bold uppercase',
                                                dispStatusBadgeMap[d.status_disposisi]?.cls || 'bg-slate-100 text-slate-700',
                                            ]"
                                        >
                                            {{ dispStatusBadgeMap[d.status_disposisi]?.label || d.status_disposisi }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        Dari {{ d.dari_nama || "Admin" }}
                                        <span v-if="d.batas_waktu"> • Tenggat: {{ formatTanggalIndoSurat(d.batas_waktu) }}</span>
                                    </p>
                                </div>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    aria-label="Hapus disposisi"
                                    @click="deleteDisposisi(d)"
                                    class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 cursor-pointer"
                                    title="Hapus Disposisi"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>

                            <p class="text-xs text-slate-800 bg-slate-50 rounded-lg px-3 py-2 border border-slate-100">
                                "{{ d.instruksi }}"
                            </p>

                            <div v-if="canUpdateDisposisi(d)" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 pt-1">
                                <input
                                    :value="editNoteMap[d.id] !== undefined ? editNoteMap[d.id] : d.catatan_hasil || ''"
                                    @input="editNoteMap[d.id] = $event.target.value"
                                    type="text"
                                    placeholder="Catatan progres / hasil pelaksanaan..."
                                    class="flex-1 rounded-lg border-slate-300 text-xs"
                                />
                                <div class="flex flex-wrap items-center gap-1">
                                    <button
                                        v-for="st in ['dibaca', 'dikerjakan', 'selesai']"
                                        :key="st"
                                        type="button"
                                        @click="changeDisposisiStatus(d, st)"
                                        :disabled="updatingDispId === d.id"
                                        :class="[
                                            'px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer capitalize',
                                            d.status_disposisi === st
                                                ? 'bg-primary text-white border-primary'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        {{ st }}
                                    </button>
                                </div>
                            </div>
                            <p v-else-if="d.catatan_hasil" class="text-[11px] text-emerald-700 font-medium">
                                Hasil: {{ d.catatan_hasil }}
                            </p>
                        </div>
                    </div>
                    <p v-else class="text-xs text-slate-500 text-center py-3">
                        Belum ada catatan disposisi untuk surat ini.
                    </p>
                </div>
            </div>

            <!-- Footer -->
            <div
                class="flex flex-wrap items-center justify-between gap-2 px-4 sm:px-6 py-3.5 border-t border-slate-200 bg-slate-50/90 shrink-0"
            >
                <button
                    v-if="canManage"
                    type="button"
                    @click="emit('edit', surat)"
                    class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                >
                    Edit Data Surat
                </button>
                <button
                    type="button"
                    @click="emit('close')"
                    class="ml-auto px-5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
        </div>
    </Teleport>
</template>
