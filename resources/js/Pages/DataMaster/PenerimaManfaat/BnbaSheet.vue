<script setup>
import { ref, computed } from "vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/Layouts/AppLayout.vue";
import Modal from "@/Components/Modal.vue";
import BnbaSpreadsheetGrid from "@/Components/Bnba/BnbaSpreadsheetGrid.vue";
import {
    ArrowLeft,
    Share2,
    Copy,
    Check,
    RefreshCw,
    Trash2,
    Plus,
    X,
    Link2,
    Shield,
    FileSpreadsheet,
    FileText,
} from "lucide-vue-next";
import { downloadBnbaExport } from "@/Services/exportBnbaHelper";
import {
    checkAndDownloadSipgn,
    getSipgnOptionsForKpm,
} from "@/Services/exportSipgnHelper";

const props = defineProps({
    kelompok: { type: Object, required: true },
    schema: { type: Object, required: true },
    rowsBySheet: { type: Object, required: true },
    shareLinks: { type: Array, default: () => [] },
    asOfDate: { type: String, default: null },
    syncTimestamp: { type: String, required: true },
});

const page = usePage();
const currentUserName = computed(() => page.props?.auth?.user?.name || "Admin SPPG");

const links = ref([...props.shareLinks]);
const liveTotalFilled = ref(
    Object.values(props.rowsBySheet || {}).reduce(
        (sum, arr) => sum + (Array.isArray(arr) ? arr.length : 0),
        0
    )
);
const activeValidLinks = computed(() => links.value.filter((l) => l.is_valid));
const showShareModal = ref(false);
const showCreateForm = ref(false);
const copiedUid = ref(null);
const creating = ref(false);
const editingLinkUid = ref(null);
const savingEdit = ref(false);
const editTujuanMode = ref("pic");
const editForm = ref({
    label: "",
    permission: "full",
    sub_kategori_scopes: [],
    mask_nik: false,
    require_pin: true,
    expires_at: "",
});

function toggleScopeItem(targetForm, sheetName) {
    const arr = targetForm.sub_kategori_scopes || [];
    const idx = arr.indexOf(sheetName);
    if (idx !== -1) {
        arr.splice(idx, 1);
    } else {
        arr.push(sheetName);
    }
}

function startEditLink(link) {
    if (editingLinkUid.value === link.uid) {
        editingLinkUid.value = null;
        return;
    }
    editingLinkUid.value = link.uid;
    const isDefaultPic =
        !link.label ||
        link.label === defaultTujuanLabel.value ||
        link.label === "Link Akses BNBA";
    editTujuanMode.value = isDefaultPic ? "pic" : "custom";
    editForm.value = {
        label: isDefaultPic ? "" : link.label,
        permission: link.permission === "edit" ? "full" : link.permission,
        sub_kategori_scopes: Array.isArray(link.sub_kategori_scopes)
            ? [...link.sub_kategori_scopes]
            : [],
        mask_nik: Boolean(link.mask_nik),
        require_pin: Boolean(link.require_pin ?? true),
        expires_at: link.expires_at || "",
    };
}

async function saveEditLink(link) {
    savingEdit.value = true;
    try {
        const finalLabel =
            editTujuanMode.value === "pic"
                ? defaultTujuanLabel.value
                : editForm.value.label.trim() || defaultTujuanLabel.value;
        const payload = {
            ...editForm.value,
            label: finalLabel,
            mask_nik:
                editForm.value.permission === "view"
                    ? editForm.value.mask_nik
                    : false,
        };
        const { data } = await axios.patch(
            route("penerima-manfaat.bnba.share-links.update", [
                props.kelompok.uid,
                link.uid,
            ]),
            payload
        );
        const idx = links.value.findIndex((l) => l.uid === link.uid);
        if (idx !== -1) links.value[idx] = data.link;
        editingLinkUid.value = null;
    } finally {
        savingEdit.value = false;
    }
}

const PERMISSION_LABELS = {
    view: "Lihat Saja",
    edit_only: "Edit Saja",
    edit_delete: "Edit & Hapus",
    full: "Penuh (Tambah, Edit, Hapus)",
    edit: "Penuh (Tambah, Edit, Hapus)",
};

function getPermLabel(perm) {
    return PERMISSION_LABELS[perm] || "Lihat Saja";
}

const defaultTujuanLabel = computed(
    () => `PIC ${props.kelompok?.nama_kelompok || "KPM"}`
);

const newLinkTujuanMode = ref("pic");
const newLink = ref({
    label: "",
    permission: "full",
    sub_kategori_scopes: [],
    mask_nik: false,
    require_pin: true,
    expires_at: "",
});

const sheetOptions = computed(() => Object.keys(props.schema?.sheets || {}));

async function createShareLink() {
    creating.value = true;
    try {
        const finalLabel =
            newLinkTujuanMode.value === "pic"
                ? defaultTujuanLabel.value
                : newLink.value.label.trim() || defaultTujuanLabel.value;
        const payload = {
            ...newLink.value,
            label: finalLabel,
            mask_nik:
                newLink.value.permission === "view"
                    ? newLink.value.mask_nik
                    : false,
        };
        const { data } = await axios.post(
            route("penerima-manfaat.bnba.share-links.store", props.kelompok.uid),
            payload
        );
        links.value.unshift(data.link);
        newLinkTujuanMode.value = "pic";
        newLink.value = {
            label: "",
            permission: "full",
            sub_kategori_scopes: [],
            mask_nik: false,
            require_pin: true,
            expires_at: "",
        };
        showCreateForm.value = false;
    } finally {
        creating.value = false;
    }
}

async function toggleMaskNik(link) {
    const { data } = await axios.patch(
        route("penerima-manfaat.bnba.share-links.update", [
            props.kelompok.uid,
            link.uid,
        ]),
        { mask_nik: !link.mask_nik }
    );
    const idx = links.value.findIndex((l) => l.uid === link.uid);
    if (idx !== -1) links.value[idx] = data.link;
}

async function toggleLinkActive(link) {
    const { data } = await axios.patch(
        route("penerima-manfaat.bnba.share-links.update", [
            props.kelompok.uid,
            link.uid,
        ]),
        { is_active: !link.is_active }
    );
    const idx = links.value.findIndex((l) => l.uid === link.uid);
    if (idx !== -1) links.value[idx] = data.link;
}

async function updateLinkPermission(link, permission) {
    const { data } = await axios.patch(
        route("penerima-manfaat.bnba.share-links.update", [
            props.kelompok.uid,
            link.uid,
        ]),
        {
            permission,
            mask_nik: permission === "view" ? link.mask_nik : false,
        }
    );
    const idx = links.value.findIndex((l) => l.uid === link.uid);
    if (idx !== -1) links.value[idx] = data.link;
}

async function regenerateLink(link) {
    const { data } = await axios.post(
        route("penerima-manfaat.bnba.share-links.regenerate", [
            props.kelompok.uid,
            link.uid,
        ])
    );
    const idx = links.value.findIndex((l) => l.uid === link.uid);
    if (idx !== -1) links.value[idx] = data.link;
}

async function deleteLink(link) {
    await axios.delete(
        route("penerima-manfaat.bnba.share-links.destroy", [
            props.kelompok.uid,
            link.uid,
        ])
    );
    links.value = links.value.filter((l) => l.uid !== link.uid);
}

const exportingFormat = ref(null);
const showSipgnMenu = ref(false);

async function handleExport(format) {
    if (exportingFormat.value) return;
    exportingFormat.value = format;
    try {
        const url = route(
            "penerima-manfaat.bnba.export-data",
            props.asOfDate
                ? {
                      penerima_manfaat: props.kelompok.uid,
                      tanggal: props.asOfDate,
                  }
                : props.kelompok.uid
        );
        await downloadBnbaExport(url, format);
    } finally {
        exportingFormat.value = null;
    }
}

const sipgnIssueModal = ref({
    open: false,
    message: "",
    issues: [],
    suggestedTemplate: null,
    suggestedScope: null,
    suggestedLabel: null,
});

async function handleExportSipgn(templateKey, scope = "") {
    showSipgnMenu.value = false;
    if (exportingFormat.value) return;
    exportingFormat.value = `sipgn:${templateKey}:${scope}`;
    try {
        const baseParams = props.asOfDate
            ? {
                  penerima_manfaat: props.kelompok.uid,
                  template: templateKey,
                  scope,
                  tanggal: props.asOfDate,
              }
            : {
                  penerima_manfaat: props.kelompok.uid,
                  template: templateKey,
                  scope,
              };
        const checkUrl = route("penerima-manfaat.bnba.export-sipgn", {
            ...baseParams,
            check: 1,
        });
        const downloadUrl = route("penerima-manfaat.bnba.export-sipgn", baseParams);
        const res = await checkAndDownloadSipgn(checkUrl, downloadUrl);
        if (!res?.ok) {
            sipgnIssueModal.value = {
                open: true,
                message: res?.message || "Data belum memenuhi syarat template SIPGN.",
                issues: res?.issues || [],
                suggestedTemplate: res?.suggested_template || null,
                suggestedScope: res?.suggested_scope || null,
                suggestedLabel: res?.suggested_label || null,
            };
        }
    } finally {
        exportingFormat.value = null;
    }
}

async function copyUrl(link) {
    await navigator.clipboard?.writeText(link.url);
    copiedUid.value = link.uid;
    setTimeout(() => {
        if (copiedUid.value === link.uid) copiedUid.value = null;
    }, 1500);
}
</script>

<template>
    <Head :title="`BNBA - ${kelompok.nama_kelompok}`" />

    <AppLayout :title="`Daftar BNBA - ${kelompok.nama_kelompok}`">
        <div class="w-full space-y-4">
            <!-- Header -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="
                            asOfDate
                                ? route('penerima-manfaat.bnba.index', {
                                      tanggal: asOfDate,
                                  })
                                : route('penerima-manfaat.bnba.index')
                        "
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                        Daftar KPM
                    </Link>

                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900">
                                {{ kelompok.nama_kelompok }}
                            </h1>
                            <span
                                class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600"
                            >
                                {{ kelompok.satuan_label }} • {{ kelompok.kategori }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Target KPM:
                            <strong class="tabular-nums text-slate-700">{{ liveTotalFilled }}/{{ kelompok.total_penerima }} PM</strong>
                            <span v-if="kelompok.kode_identitas">
                                • Kode: {{ kelompok.kode_identitas }}
                            </span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <button
                            type="button"
                            @click="showSipgnMenu = !showSipgnMenu"
                            :disabled="Boolean(exportingFormat)"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-50 cursor-pointer"
                        >
                            <FileSpreadsheet class="h-3.5 w-3.5" />
                            {{
                                exportingFormat &&
                                exportingFormat.startsWith("sipgn:")
                                    ? "Menyiapkan..."
                                    : "Export SIPGN"
                            }}
                            <span class="text-[10px]">▾</span>
                        </button>
                        <div
                            v-if="showSipgnMenu"
                            class="absolute right-0 top-full z-40 mt-1.5 w-80 sm:w-[400px] rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl"
                        >
                            <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                Export Template SIPGN
                            </div>
                            <button
                                v-for="opt in getSipgnOptionsForKpm(kelompok)"
                                :key="opt.id"
                                type="button"
                                @click="handleExportSipgn(opt.templateKey, opt.scope)"
                                class="flex w-full items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-medium text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 cursor-pointer"
                            >
                                <span class="truncate">{{ opt.label }}</span>
                                <span
                                    v-if="kelompok.sipgn_status?.[opt.id]"
                                    class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-bold tabular-nums"
                                    :class="
                                        kelompok.sipgn_status[opt.id].status === 'ready'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : kelompok.sipgn_status[opt.id].status === 'invalid'
                                              ? 'border-rose-200 bg-rose-50 text-rose-700'
                                              : 'border-slate-200 bg-slate-50 text-slate-500'
                                    "
                                >
                                    {{
                                        kelompok.sipgn_status[opt.id].status === 'ready'
                                            ? `Siap (${kelompok.sipgn_status[opt.id].total})`
                                            : kelompok.sipgn_status[opt.id].status === 'invalid'
                                              ? `${kelompok.sipgn_status[opt.id].issues} Masalah`
                                              : 'Kosong'
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="handleExport('excel')"
                        :disabled="Boolean(exportingFormat)"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50 cursor-pointer"
                    >
                        <FileSpreadsheet class="h-3.5 w-3.5" />
                        {{ exportingFormat === "excel" ? "Menyiapkan..." : "Export Excel" }}
                    </button>

                    <button
                        type="button"
                        @click="handleExport('pdf')"
                        :disabled="Boolean(exportingFormat)"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-100 disabled:opacity-50 cursor-pointer"
                    >
                        <FileText class="h-3.5 w-3.5" />
                        {{ exportingFormat === "pdf" ? "Menyiapkan..." : "Export PDF" }}
                    </button>

                    <Link
                        v-if="asOfDate"
                        :href="route('penerima-manfaat.bnba.show', kelompok.uid)"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 text-xs font-semibold text-amber-800 hover:bg-amber-100"
                    >
                        Kembali ke Data Terbaru
                    </Link>

                    <button
                        v-else
                        type="button"
                        @click="showShareModal = true"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-xs font-semibold text-white shadow-2xs hover:bg-primary/90 cursor-pointer"
                    >
                        <Share2 class="h-3.5 w-3.5" />
                        Bagikan URL Akses ({{ links.filter((l) => l.is_active).length }})
                    </button>
                </div>
            </div>

            <!-- Banner Mode Riwayat -->
            <div
                v-if="asOfDate"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900"
            >
                <span>
                    <strong>Mode Tinjau Riwayat ({{ asOfDate }}):</strong> Menampilkan komposisi KPM &amp; BNBA yang berlaku pada tanggal tersebut (hanya lihat).
                </span>
            </div>

            <!-- Strip Link Share Aktif (langsung terlihat saat dibuka) -->
            <div
                v-if="!asOfDate && activeValidLinks.length > 0"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2 text-xs"
            >
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="inline-flex items-center gap-1 font-semibold text-emerald-800 shrink-0">
                        <Link2 class="h-3.5 w-3.5" />
                        Link Share Aktif:
                    </span>
                    <div
                        v-for="link in activeValidLinks"
                        :key="'bar-' + link.uid"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-2.5 py-1 shadow-2xs max-w-full"
                    >
                        <span class="font-semibold text-slate-700 truncate max-w-[140px]">
                            {{ link.label || "Link BNBA" }}
                        </span>
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                            {{ getPermLabel(link.permission) }}
                        </span>
                        <code class="hidden sm:inline font-mono text-[11px] text-slate-600 truncate max-w-[260px]">
                            {{ link.url }}
                        </code>
                        <button
                            type="button"
                            @click="copyUrl(link)"
                            class="inline-flex items-center gap-1 rounded bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-emerald-700 cursor-pointer shrink-0"
                        >
                            <Check v-if="copiedUid === link.uid" class="h-3 w-3" />
                            <Copy v-else class="h-3 w-3" />
                            {{ copiedUid === link.uid ? "Tersalin" : "Salin" }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Spreadsheet -->
            <BnbaSpreadsheetGrid
                :kelompok="kelompok"
                :schema="schema"
                :initial-rows-by-sheet="rowsBySheet"
                :initial-sync-timestamp="syncTimestamp"
                :bulk-upsert-url="
                    route('penerima-manfaat.bnba.bulk-upsert', kelompok.uid)
                "
                :destroy-rows-url="
                    route('penerima-manfaat.bnba.destroy-rows', kelompok.uid)
                "
                :changes-url="
                    route('penerima-manfaat.bnba.changes', kelompok.uid)
                "
                :can-add="!asOfDate"
                :can-edit="!asOfDate"
                :can-delete="!asOfDate"
                :editor-name="currentUserName"
                @total-filled-change="(v) => (liveTotalFilled = v)"
            />
        </div>

        <!-- Modal Pengaturan Share Link -->
        <Modal
            :show="showShareModal"
            max-width="2xl"
            @close="showShareModal = false"
        >
            <div class="max-h-[85vh] overflow-y-auto p-5 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <div
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <Link2 class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Bagikan Link BNBA (Tanpa Akun)
                            </h2>
                            <p class="text-xs text-slate-500">
                                Atur izin akses URL untuk PIC sekolah / kader Posyandu
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showShareModal = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Tombol Toggle Buat Link Baru -->
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-800">
                        Kelola Link Akses Publik
                    </span>
                    <button
                        type="button"
                        @click="showCreateForm = !showCreateForm"
                        class="inline-flex h-8 items-center gap-1 rounded-lg px-3 text-xs font-semibold transition cursor-pointer"
                        :class="
                            showCreateForm
                                ? 'border border-slate-200 bg-slate-100 text-slate-700 hover:bg-slate-200'
                                : 'bg-primary text-white hover:bg-primary/90'
                        "
                    >
                        <X v-if="showCreateForm" class="h-3.5 w-3.5" />
                        <Plus v-else class="h-3.5 w-3.5" />
                        {{ showCreateForm ? "Tutup Form" : "Buat Link Baru" }}
                    </button>
                </div>

                <!-- Form Buat Link Baru (tertutup default) -->
                <form
                    v-if="showCreateForm"
                    @submit.prevent="createShareLink"
                    class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3"
                >
                    <div class="text-xs font-bold text-slate-800">
                        Buat Link Akses Baru
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Tujuan
                            </label>
                            <select
                                v-model="newLinkTujuanMode"
                                @change="newLinkTujuanMode === 'custom' && (newLink.label = '')"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="pic">{{ defaultTujuanLabel }}</option>
                                <option value="custom">Lainnya (Isi Sendiri)</option>
                            </select>
                            <input
                                v-if="newLinkTujuanMode === 'custom'"
                                v-model="newLink.label"
                                type="text"
                                required
                                placeholder="Ketik tujuan link (misal: Wali Kelas 10)"
                                class="mt-2 h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Izin Akses
                            </label>
                            <select
                                v-model="newLink.permission"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="view">Lihat Saja</option>
                                <option value="edit_only">Edit Saja</option>
                                <option value="edit_delete">Edit &amp; Hapus</option>
                                <option value="full">Penuh (Tambah, Edit, Hapus)</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-[11px] font-semibold text-slate-600">
                                Batasi Sub-Kategori (Sheet)
                            </label>
                            <div class="flex flex-wrap gap-2 rounded-lg border border-slate-200 bg-white p-2.5">
                                <label class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold cursor-pointer"
                                    :class="newLink.sub_kategori_scopes.length === 0 ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 bg-slate-50 text-slate-600'"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="newLink.sub_kategori_scopes.length === 0"
                                        @change="newLink.sub_kategori_scopes = []"
                                        class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                    />
                                    Semua Sheet
                                </label>
                                <label
                                    v-for="s in sheetOptions"
                                    :key="'new-scope-' + s"
                                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-medium cursor-pointer"
                                    :class="newLink.sub_kategori_scopes.includes(s) ? 'border-primary bg-primary/10 text-primary font-semibold' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="newLink.sub_kategori_scopes.includes(s)"
                                        @change="toggleScopeItem(newLink, s)"
                                        class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                    />
                                    {{ s }}
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Berlaku Sampai (Opsional)
                            </label>
                            <input
                                v-model="newLink.expires_at"
                                type="date"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                            />
                        </div>

                        <div class="flex items-end pb-1.5">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input
                                    v-model="newLink.require_pin"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                />
                                Wajibkan PIN (NPSN / Kode TPK)
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <label
                            v-if="newLink.permission === 'view'"
                            class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer"
                        >
                            <input
                                v-model="newLink.mask_nik"
                                type="checkbox"
                                class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                            />
                            Sembunyikan NIK (Samarkan)
                        </label>
                        <span v-else class="text-[11px] text-slate-400">
                            Opsi sembunyikan NIK tersedia khusus untuk akses Lihat Saja
                        </span>

                        <button
                            type="submit"
                            :disabled="creating"
                            class="inline-flex h-8 items-center gap-1 rounded-lg bg-primary px-3.5 text-xs font-semibold text-white hover:bg-primary/90 disabled:opacity-50 cursor-pointer"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            {{ creating ? "Membuat..." : "Buat Link" }}
                        </button>
                    </div>
                </form>

                <!-- Daftar Link Aktif -->
                <div class="space-y-2.5">
                    <div class="text-xs font-bold text-slate-800">
                        Daftar Link ({{ links.length }})
                    </div>

                    <div
                        v-if="links.length === 0"
                        class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500"
                    >
                        Belum ada link publik untuk KPM ini.
                    </div>

                    <div
                        v-for="link in links"
                        :key="link.uid"
                        class="rounded-xl border p-3 space-y-2.5"
                        :class="
                            link.is_valid
                                ? 'border-slate-200 bg-white'
                                : 'border-slate-200 bg-slate-50 opacity-75'
                        "
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-900">
                                        {{ link.label || "Link Akses BNBA" }}
                                    </span>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            link.is_valid
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-slate-200 text-slate-600'
                                        "
                                    >
                                        {{ link.is_valid ? "Aktif" : "Nonaktif" }}
                                    </span>
                                    <span
                                        v-if="link.sub_kategori_scope"
                                        class="rounded-md bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700"
                                    >
                                        Sheet: {{ link.sub_kategori_scope }}
                                    </span>
                                </div>
                                <div class="mt-0.5 text-[11px] text-slate-500">
                                    <span v-if="link.expires_at">
                                        Berlaku s/d {{ link.expires_at }} •
                                    </span>
                                    <span>
                                        {{
                                            link.last_accessed_at
                                                ? `Terakhir diakses ${link.last_accessed_at}`
                                                : "Belum pernah diakses"
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 whitespace-nowrap">
                                    {{ getPermLabel(link.permission) }}
                                </span>

                                <button
                                    type="button"
                                    @click="startEditLink(link)"
                                    class="h-8 rounded-lg border border-blue-200 bg-blue-50 px-2.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 cursor-pointer whitespace-nowrap"
                                >
                                    {{ editingLinkUid === link.uid ? "Tutup Edit" : "Edit Pengaturan" }}
                                </button>

                                <button
                                    type="button"
                                    @click="toggleLinkActive(link)"
                                    class="h-8 rounded-lg border border-slate-200 px-2.5 text-xs font-semibold hover:bg-slate-50 cursor-pointer whitespace-nowrap"
                                    :class="
                                        link.is_active
                                            ? 'text-amber-700'
                                            : 'text-emerald-700'
                                    "
                                >
                                    {{ link.is_active ? "Matikan" : "Aktifkan" }}
                                </button>

                                <button
                                    type="button"
                                    @click="regenerateLink(link)"
                                    title="Buat ulang token URL"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer"
                                >
                                    <RefreshCw class="h-3.5 w-3.5" />
                                </button>

                                <button
                                    type="button"
                                    @click="deleteLink(link)"
                                    title="Hapus link"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 cursor-pointer"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>

                        <!-- Form Edit Pengaturan Link (persis seperti Buat Link Baru) -->
                        <form
                            v-if="editingLinkUid === link.uid"
                            @submit.prevent="saveEditLink(link)"
                            class="rounded-xl border border-blue-200 bg-blue-50/40 p-3.5 space-y-3"
                        >
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                        Tujuan
                                    </label>
                                    <select
                                        v-model="editTujuanMode"
                                        @change="editTujuanMode === 'custom' && editForm.label === 'Link Akses BNBA' && (editForm.label = '')"
                                        class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                                    >
                                        <option value="pic">{{ defaultTujuanLabel }}</option>
                                        <option value="custom">Lainnya (Isi Sendiri)</option>
                                    </select>
                                    <input
                                        v-if="editTujuanMode === 'custom'"
                                        v-model="editForm.label"
                                        type="text"
                                        required
                                        placeholder="Ketik tujuan link (misal: Wali Kelas 10)"
                                        class="mt-2 h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                        Izin Akses
                                    </label>
                                    <select
                                        v-model="editForm.permission"
                                        class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                                    >
                                        <option value="view">Lihat Saja</option>
                                        <option value="edit_only">Edit Saja</option>
                                        <option value="edit_delete">Edit &amp; Hapus</option>
                                        <option value="full">Penuh (Tambah, Edit, Hapus)</option>
                                    </select>
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="mb-1.5 block text-[11px] font-semibold text-slate-600">
                                        Batasi Sub-Kategori (Sheet)
                                    </label>
                                    <div class="flex flex-wrap gap-2 rounded-lg border border-slate-200 bg-white p-2.5">
                                        <label
                                            class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold cursor-pointer"
                                            :class="editForm.sub_kategori_scopes.length === 0 ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 bg-slate-50 text-slate-600'"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="editForm.sub_kategori_scopes.length === 0"
                                                @change="editForm.sub_kategori_scopes = []"
                                                class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                            />
                                            Semua Sheet
                                        </label>
                                        <label
                                            v-for="s in sheetOptions"
                                            :key="'edit-scope-' + link.uid + s"
                                            class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-medium cursor-pointer"
                                            :class="editForm.sub_kategori_scopes.includes(s) ? 'border-primary bg-primary/10 text-primary font-semibold' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="editForm.sub_kategori_scopes.includes(s)"
                                                @change="toggleScopeItem(editForm, s)"
                                                class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                            />
                                            {{ s }}
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                        Berlaku Sampai (Opsional)
                                    </label>
                                    <input
                                        v-model="editForm.expires_at"
                                        type="date"
                                        class="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div class="flex items-end pb-1.5">
                                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                        <input
                                            v-model="editForm.require_pin"
                                            type="checkbox"
                                            class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                        />
                                        Wajibkan PIN (NPSN / Kode TPK)
                                    </label>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <label
                                    v-if="editForm.permission === 'view'"
                                    class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer"
                                >
                                    <input
                                        v-model="editForm.mask_nik"
                                        type="checkbox"
                                        class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                    />
                                    Sembunyikan NIK (Samarkan)
                                </label>
                                <span v-else class="text-[11px] text-slate-400">
                                    Opsi sembunyikan NIK tersedia khusus untuk akses Lihat Saja
                                </span>

                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="editingLinkUid = null"
                                        class="h-8 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="savingEdit"
                                        class="h-8 rounded-lg bg-primary px-3.5 text-xs font-semibold text-white hover:bg-primary/90 disabled:opacity-50 cursor-pointer"
                                    >
                                        {{ savingEdit ? "Menyimpan..." : "Simpan Perubahan" }}
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="flex items-center gap-2">
                            <input
                                type="text"
                                readonly
                                :value="link.url"
                                class="h-8 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 font-mono text-[11px] text-slate-700"
                            />
                            <button
                                type="button"
                                @click="copyUrl(link)"
                                class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                            >
                                <Check
                                    v-if="copiedUid === link.uid"
                                    class="h-3.5 w-3.5 text-emerald-600"
                                />
                                <Copy v-else class="h-3.5 w-3.5" />
                                {{
                                    copiedUid === link.uid
                                        ? "Tersalin"
                                        : "Salin"
                                }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Modal Peringatan Kesesuaian Template SIPGN -->
        <Modal
            :show="sipgnIssueModal.open"
            max-width="2xl"
            @close="sipgnIssueModal.open = false"
        >
            <div class="p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">
                            Template SIPGN Belum Sesuai / Data Belum Lengkap
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-600">
                            {{ sipgnIssueModal.message }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="sipgnIssueModal.open = false"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div
                    v-if="sipgnIssueModal.issues.length > 0"
                    class="max-h-64 overflow-y-auto rounded-xl border border-rose-200 bg-rose-50/50 divide-y divide-rose-100"
                >
                    <div
                        v-for="(iss, idx) in sipgnIssueModal.issues"
                        :key="'bsiss-' + idx"
                        class="px-3 py-2 text-xs flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="font-semibold text-slate-800">
                            <span class="rounded bg-white px-1.5 py-0.5 text-[10px] font-bold text-slate-700 border border-slate-200 mr-1.5">
                                {{ iss.sheet }} • Baris {{ iss.row_no }}
                            </span>
                            {{ iss.nama }}
                        </div>
                        <div class="text-[11px] font-medium text-rose-700">
                            {{ (iss.problems || []).join(" • ") }}
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="sipgnIssueModal.open = false"
                        class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        v-if="sipgnIssueModal.suggestedTemplate"
                        type="button"
                        @click="
                            const tpl = sipgnIssueModal.suggestedTemplate;
                            const scp = sipgnIssueModal.suggestedScope;
                            sipgnIssueModal.open = false;
                            handleExportSipgn(tpl, scp);
                        "
                        class="h-9 rounded-xl bg-indigo-600 px-4 text-xs font-semibold text-white shadow-2xs hover:bg-indigo-700 cursor-pointer"
                    >
                        {{ sipgnIssueModal.suggestedLabel }}
                    </button>
                </div>
            </div>
        </Modal>
    </AppLayout>
</template>
