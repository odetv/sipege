<script setup>
import { ref, computed, onMounted } from "vue";
import { Head, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import SuratFormModal from "./Partials/SuratFormModal.vue";
import SuratDetailDisposisiModal from "./Partials/SuratDetailDisposisiModal.vue";
import { usePermissions } from "@/Services/permissions";
import {
    Mail,
    MailPlus,
    Inbox,
    Send,
    Clock,
    AlertTriangle,
    CheckCircle2,
    Search,
    Filter,
    FileDown,
    Plus,
    Eye,
    Pencil,
    Trash2,
    Printer,
    SlidersHorizontal,
    FileText,
    Paperclip,
    UserCheck,
    X,
    Check,
    ShieldAlert,
    ChevronDown,
} from "lucide-vue-next";
import {
    exportSuratPdf,
    exportBukuAgendaPdf,
    formatTanggalIndoSurat,
} from "@/Services/exportSuratPdfHelper";

const props = defineProps({
    surats: { type: Array, default: () => [] },
    klasifikasiList: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    userList: { type: Array, default: () => [] },
    periodeList: { type: Array, default: () => [] },
    kopConfig: { type: Object, default: null },
    kopLogoSlots: { type: Object, default: () => ({}) },
    pejabatSppg: { type: Object, default: () => ({}) },
    unitSppg: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
    currentUserId: { type: Number, default: null },
    tahunList: { type: Array, default: () => [] },
    activeTahun: { type: [Number, String], default: "semua" },
    stats: { type: Object, default: () => ({}) },
    nextNumbers: { type: Object, default: () => ({}) },
});

const { can, firstAllowedTab } = usePermissions();

const activeTab = ref(
    firstAllowedTab(
        "persuratan",
        [
            { action: "view", tab: "semua" },
            { action: "klasifikasi", tab: "klasifikasi" },
        ],
        "semua",
    ),
);
const searchQuery = ref("");
const filterStatus = ref("semua");
const filterKategori = ref("semua");
const filterBulan = ref("semua");
const filterPeriodeId = ref("semua");
const selectedTahun = ref(props.activeTahun || "semua");

// Modals
const showFormModal = ref(false);
const editingSurat = ref(null);
const defaultJenisForm = ref("keluar");
const showDetailModal = ref(false);
const showTambahDropdown = ref(false);
const detailSuratId = ref(null);
const deleteTarget = ref(null);
const deletingSurat = ref(false);

// Klasifikasi CRUD
const DEFAULT_FORMAT_NOMOR = "{NO}/{KLASIFIKASI}/{JENIS_SURAT}/{SINGKATAN_SPPG}/{BULAN_ROMAWI}/{TAHUN}";

const klasForm = ref({
    id: null,
    kode: "",
    nama: "",
    format_nomor: DEFAULT_FORMAT_NOMOR,
    is_default: false,
    is_aktif: true,
});
const showKlasModal = ref(false);
const savingKlas = ref(false);
const formatInputRef = ref(null);

const singkatanSppgPreview = computed(() => {
    const nama = String(props.unitSppg?.nama || props.kopConfig?.nama_sppg || "").trim();
    if (nama) {
        const rest = nama.replace(/^\s*sppg\b[\s.\-_]*/i, "").trim();
        const tokens = rest.split(/[\s,.\-_\/]+/).filter(Boolean);
        let abbr = "";
        for (const tok of tokens) {
            const clean = tok.replace(/[^A-Za-z0-9]/g, "");
            if (!clean) continue;
            if (/^\d+$/.test(clean)) {
                abbr += clean;
            } else {
                abbr += clean.charAt(0).toUpperCase();
            }
        }
        if (abbr) return `SPPG.${abbr}`;
    }
    const fallbackKode = String(props.unitSppg?.kode_sppg || props.kopConfig?.kode_unit || "UNIT")
        .replace(/[^A-Za-z0-9._-]/g, "")
        .toUpperCase();
    return `SPPG.${fallbackKode || "UNIT"}`;
});

const klasVariables = computed(() => [
    { token: "{NO}", label: "Nomor Urut", sample: "001" },
    { token: "{KLASIFIKASI}", label: "Kode Klasifikasi", sample: (klasForm.value.kode || "UND").toUpperCase() },
    { token: "{JENIS_SURAT}", label: "Jenis Surat (S-MSK / S-KLR)", sample: "S-KLR" },
    { token: "{SINGKATAN_SPPG}", label: "Singkatan SPPG", sample: singkatanSppgPreview.value },
    { token: "{KODE_UNIT}", label: "Kode Unit", sample: String(props.unitSppg?.id_sppg || props.unitSppg?.kode_sppg || "UNIT").toUpperCase() },
    { token: "{BULAN_ROMAWI}", label: "Bulan Romawi", sample: "XII" },
    { token: "{BULAN}", label: "Bulan Angka", sample: "12" },
    { token: "{TAHUN}", label: "Tahun", sample: String(new Date().getFullYear()) },
]);

const klasFormatPreview = computed(() => {
    let out = String(klasForm.value.format_nomor || DEFAULT_FORMAT_NOMOR);
    for (const v of klasVariables.value) {
        out = out.split(v.token).join(v.sample);
    }
    return out;
});

function insertKlasVariable(token) {
    const el = formatInputRef.value;
    const current = String(klasForm.value.format_nomor || "");
    if (el && typeof el.selectionStart === "number") {
        const start = el.selectionStart;
        const end = el.selectionEnd ?? start;
        klasForm.value.format_nomor = current.slice(0, start) + token + current.slice(end);
        setTimeout(() => {
            el.focus();
            const nextPos = start + token.length;
            el.setSelectionRange(nextPos, nextPos);
        }, 0);
    } else {
        klasForm.value.format_nomor = current ? `${current}/${token}` : token;
    }
}

onMounted(() => {
    if (typeof window !== "undefined") {
        const params = new URLSearchParams(window.location.search);
        const tabParam = params.get("tab");
        if (["semua", "masuk", "keluar", "tindak_lanjut", "klasifikasi"].includes(tabParam)) {
            if (tabParam === "klasifikasi" && !can("persuratan", "klasifikasi")) return;
            if (tabParam !== "klasifikasi" && !can("persuratan", "view")) return;
            activeTab.value = tabParam;
        }
    }
});

const detailSurat = computed(() => {
    if (!detailSuratId.value) return null;
    return props.surats.find((s) => s.id === detailSuratId.value) || null;
});

const bulanOptions = [
    { val: "01", label: "Januari" },
    { val: "02", label: "Februari" },
    { val: "03", label: "Maret" },
    { val: "04", label: "April" },
    { val: "05", label: "Mei" },
    { val: "06", label: "Juni" },
    { val: "07", label: "Juli" },
    { val: "08", label: "Agustus" },
    { val: "09", label: "September" },
    { val: "10", label: "Oktober" },
    { val: "11", label: "November" },
    { val: "12", label: "Desember" },
];

const statusLabelMap = {
    draft: { label: "Draft", cls: "bg-slate-100 text-slate-700 border-slate-200" },
    diterima: { label: "Diterima", cls: "bg-sky-50 text-sky-700 border-sky-200" },
    perlu_tindak_lanjut: { label: "Perlu Tindak Lanjut", cls: "bg-amber-50 text-amber-800 border-amber-300" },
    diproses: { label: "Diproses / Disposisi", cls: "bg-indigo-50 text-indigo-700 border-indigo-200" },
    terkirim: { label: "Terkirim", cls: "bg-cyan-50 text-cyan-800 border-cyan-200" },
    selesai: { label: "Selesai", cls: "bg-emerald-50 text-emerald-700 border-emerald-200" },
    diarsipkan: { label: "Diarsipkan", cls: "bg-slate-100 text-slate-600 border-slate-200" },
};

const sifatBadgeMap = {
    biasa: "bg-slate-100 text-slate-600",
    penting: "bg-amber-100 text-amber-800",
    segera: "bg-rose-100 text-rose-700",
    rahasia: "bg-purple-100 text-purple-800",
};

function getDeadlineBadge(surat) {
    if (!surat?.batas_tindak_lanjut || ["selesai", "diarsipkan"].includes(surat.status)) {
        return null;
    }
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const due = new Date(`${String(surat.batas_tindak_lanjut).slice(0, 10)}T00:00:00`);
    if (Number.isNaN(due.getTime())) return null;

    const diffDays = Math.round((due.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
    if (diffDays < 0) {
        return {
            text: `Terlambat ${Math.abs(diffDays)} hari`,
            cls: "bg-rose-100 text-rose-700 border-rose-200",
            isOverdue: true,
        };
    }
    if (diffDays === 0) {
        return {
            text: "Tenggat Hari Ini",
            cls: "bg-rose-100 text-rose-700 border-rose-200",
            isOverdue: false,
        };
    }
    if (diffDays <= 3) {
        return {
            text: `H-${diffDays} (${formatTanggalIndoSurat(surat.batas_tindak_lanjut)})`,
            cls: "bg-amber-100 text-amber-800 border-amber-200",
            isOverdue: false,
        };
    }
    return {
        text: `Batas: ${formatTanggalIndoSurat(surat.batas_tindak_lanjut)}`,
        cls: "bg-slate-100 text-slate-600 border-slate-200",
        isOverdue: false,
    };
}

function isOpenFollowUp(surat) {
    if (["selesai", "diarsipkan"].includes(surat.status)) return false;
    const hasOpenDisp = (surat.disposisis || []).some((d) =>
        ["menunggu", "dibaca", "dikerjakan"].includes(d.status_disposisi),
    );
    return (
        Boolean(surat.perlu_tindak_lanjut) ||
        ["perlu_tindak_lanjut", "diproses"].includes(surat.status) ||
        hasOpenDisp
    );
}

const filteredSurats = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const selectedPeriode =
        filterPeriodeId.value !== "semua"
            ? props.periodeList.find((p) => String(p.id) === String(filterPeriodeId.value))
            : null;

    return props.surats.filter((s) => {
        if (activeTab.value === "masuk" && s.jenis_surat !== "masuk") return false;
        if (activeTab.value === "keluar" && s.jenis_surat !== "keluar") return false;
        if (activeTab.value === "tindak_lanjut" && !isOpenFollowUp(s)) return false;

        if (filterStatus.value === "terlambat") {
            const b = getDeadlineBadge(s);
            if (!b?.isOverdue) return false;
        } else if (filterStatus.value === "perlu_tindak_lanjut") {
            if (!isOpenFollowUp(s)) return false;
        } else if (filterStatus.value !== "semua" && s.status !== filterStatus.value) {
            return false;
        }

        if (filterKategori.value !== "semua" && s.kategori_kode !== filterKategori.value) {
            return false;
        }

        if (filterBulan.value !== "semua") {
            const monthPart = String(s.tanggal_surat || "").slice(5, 7);
            if (monthPart !== filterBulan.value) return false;
        }

        if (selectedPeriode) {
            const tgl = String(s.tanggal_surat || "").slice(0, 10);
            const mulai = String(selectedPeriode.tanggal_mulai || "").slice(0, 10);
            const selesai = String(selectedPeriode.tanggal_selesai || "").slice(0, 10);
            if (mulai && tgl < mulai) return false;
            if (selesai && tgl > selesai) return false;
        }

        if (q) {
            const dispNames = (s.disposisis || [])
                .map((d) => `${d.ke_nama} ${d.instruksi}`)
                .join(" ");
            const hay = `${s.nomor_surat} ${s.perihal} ${s.asal_atau_tujuan} ${s.kategori_kode} ${s.kategori_nama} ${s.ringkasan_isi || ""} ${dispNames}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }

        return true;
    });
});

const myPendingDispositions = computed(() => {
    const items = [];
    props.surats.forEach((s) => {
        (s.disposisis || []).forEach((d) => {
            if (
                Number(d.ke_user_id) === Number(props.currentUserId) &&
                ["menunggu", "dibaca", "dikerjakan"].includes(d.status_disposisi)
            ) {
                items.push({ surat: s, disposisi: d });
            }
        });
    });
    return items;
});

function changeTahunServer() {
    router.get(
        route("persuratan.index"),
        selectedTahun.value === "semua" ? { tahun: "semua" } : { tahun: selectedTahun.value },
        { preserveScroll: true, preserveState: true },
    );
}

function openCreate(jenis = "keluar") {
    editingSurat.value = null;
    defaultJenisForm.value = jenis;
    showFormModal.value = true;
}

function openEdit(surat) {
    showDetailModal.value = false;
    editingSurat.value = surat;
    defaultJenisForm.value = surat.jenis_surat;
    showFormModal.value = true;
}

function openDetail(surat) {
    detailSuratId.value = surat.id;
    showDetailModal.value = true;
}

function quickMarkDone(surat) {
    router.patch(
        route("persuratan.status", surat.id),
        { status: "selesai" },
        { preserveScroll: true },
    );
}

function confirmDelete(surat) {
    deleteTarget.value = surat;
}

function executeDelete() {
    if (!deleteTarget.value || deletingSurat.value) return;
    deletingSurat.value = true;
    router.delete(route("persuratan.destroy", deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
        },
        onFinish: () => {
            deletingSurat.value = false;
        },
    });
}

async function downloadSinglePdf(surat) {
    if (surat.mode_pembuatan === "generator") {
        await exportSuratPdf(surat, {
            kopConfig: props.kopConfig,
            unitSppg: props.unitSppg,
            pejabatSppg: props.pejabatSppg,
        });
        return;
    }
    if (surat.file_uuid) {
        window.open(
            route("persuratan.file.stream", { uuid: surat.file_uuid, download: 1 }),
            "_blank",
            "noopener,noreferrer",
        );
    }
}

async function downloadAgenda() {
    const parts = [];
    if (activeTab.value === "masuk") parts.push("Surat Masuk");
    else if (activeTab.value === "keluar") parts.push("Surat Keluar");
    else if (activeTab.value === "tindak_lanjut") parts.push("Perlu Tindak Lanjut");
    else parts.push("Semua Agenda");

    if (selectedTahun.value !== "semua") parts.push(`Tahun ${selectedTahun.value}`);
    if (filterBulan.value !== "semua") {
        const b = bulanOptions.find((x) => x.val === filterBulan.value);
        if (b) parts.push(`Bulan ${b.label}`);
    }
    if (filterPeriodeId.value !== "semua") {
        const p = props.periodeList.find((x) => String(x.id) === String(filterPeriodeId.value));
        if (p) parts.push(p.nama);
    }

    await exportBukuAgendaPdf(filteredSurats.value, {
        kopConfig: props.kopConfig,
        unitSppg: props.unitSppg,
        pejabatSppg: props.pejabatSppg,
        filterSummary: parts.join(" • "),
    });
}

function openCreateKlasifikasi() {
    klasForm.value = {
        id: null,
        kode: "",
        nama: "",
        format_nomor: DEFAULT_FORMAT_NOMOR,
        is_default: false,
        is_aktif: true,
    };
    showKlasModal.value = true;
}

function openEditKlasifikasi(k) {
    klasForm.value = {
        id: k.id,
        kode: k.kode,
        nama: k.nama,
        format_nomor: k.format_nomor,
        is_default: Boolean(k.is_default),
        is_aktif: Boolean(k.is_aktif),
    };
    showKlasModal.value = true;
}

function saveKlasifikasi() {
    if (savingKlas.value) return;
    savingKlas.value = true;
    const isEdit = Boolean(klasForm.value.id);
    const onFinish = () => {
        savingKlas.value = false;
    };

    if (isEdit) {
        router.put(
            route("persuratan.klasifikasi.update", klasForm.value.id),
            klasForm.value,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showKlasModal.value = false;
                },
                onFinish,
            },
        );
    } else {
        router.post(route("persuratan.klasifikasi.store"), klasForm.value, {
            preserveScroll: true,
            onSuccess: () => {
                showKlasModal.value = false;
            },
            onFinish,
        });
    }
}

function deleteKlasifikasi(k) {
    router.delete(route("persuratan.klasifikasi.destroy", k.id), {
        preserveScroll: true,
    });
}

function updateMyDisposisiStatus(d, nextStatus) {
    router.patch(
        route("persuratan.disposisi.update", d.id),
        { status_disposisi: nextStatus },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Surat - SIPEGE" />

    <AppLayout title="Surat">
        <template #skeleton>
            <OperationalSkeleton variant="persuratan" />
        </template>

        <div class="space-y-5">
            <!-- Header Page -->
            <div
                class="p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-3"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div
                        class="w-11 h-11 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0"
                    >
                        <Mail class="w-5 h-5" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">
                            Persuratan &amp; Disposisi SPPG
                        </h1>
                        <p class="text-xs text-slate-500">
                            Kelola surat masuk, generator surat keluar ber-kop otomatis, disposisi staf, dan pengingat tenggat.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0 w-full sm:w-auto">
                    <button
                        type="button"
                        @click="downloadAgenda"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3 sm:px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer whitespace-nowrap"
                    >
                        <FileDown class="w-4 h-4 text-rose-600 shrink-0" />
                        <span>Buku Agenda</span>
                    </button>

                    <div v-if="canManage" class="relative flex-1 sm:flex-initial text-left">
                        <button
                            type="button"
                            @click.stop="showTambahDropdown = !showTambahDropdown"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                        >
                            <Plus class="w-4 h-4 shrink-0" />
                            <span>Tambah</span>
                            <ChevronDown class="w-3.5 h-3.5 opacity-80 shrink-0" />
                        </button>

                        <div
                            v-if="showTambahDropdown"
                            class="origin-top-right absolute right-0 mt-1.5 w-48 rounded-xl shadow-lg bg-white border border-slate-200 py-1.5 z-50 text-xs"
                        >
                            <button
                                type="button"
                                @click="showTambahDropdown = false; openCreate('masuk')"
                                class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                            >
                                <Inbox class="w-4 h-4 text-emerald-600 shrink-0" />
                                <span>Surat Masuk</span>
                            </button>
                            <button
                                type="button"
                                @click="showTambahDropdown = false; openCreate('keluar')"
                                class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                            >
                                <MailPlus class="w-4 h-4 text-blue-600 shrink-0" />
                                <span>Surat Keluar</span>
                            </button>
                        </div>

                        <div
                            v-if="showTambahDropdown"
                            class="fixed inset-0 z-40"
                            @click="showTambahDropdown = false"
                        ></div>
                    </div>
                </div>
            </div>

            <!-- Alert Bar Tenggat / Tindak Lanjut Mendesak -->
            <div
                v-if="stats.terlambat > 0 || stats.mendekati_batas > 0"
                :class="[
                    'p-4 rounded-2xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3',
                    stats.terlambat > 0
                        ? 'bg-rose-50 border-rose-200 text-rose-900'
                        : 'bg-amber-50 border-amber-200 text-amber-900',
                ]"
            >
                <div class="flex items-start gap-3">
                    <AlertTriangle
                        :class="[
                            'w-5 h-5 shrink-0 mt-0.5',
                            stats.terlambat > 0 ? 'text-rose-600' : 'text-amber-600',
                        ]"
                    />
                    <div class="text-xs sm:text-sm">
                        <strong class="block font-bold">
                            Pengingat Tenggat Tindak Lanjut Surat
                        </strong>
                        <span>
                            Terdapat <strong>{{ stats.terlambat }} surat melewati batas waktu</strong> dan
                            <strong>{{ stats.mendekati_batas }} surat mendekati H+3</strong>. Segera tindak lanjuti atau tandai selesai agar agenda tetap tertib.
                        </span>
                    </div>
                </div>
                <button
                    type="button"
                    @click="
                        activeTab = 'tindak_lanjut';
                        filterStatus = stats.terlambat > 0 ? 'terlambat' : 'perlu_tindak_lanjut';
                    "
                    class="px-3.5 py-2 rounded-xl bg-white border border-current text-xs font-bold hover:opacity-90 shrink-0 cursor-pointer"
                >
                    Lihat Agenda Mendesak
                </button>
            </div>

            <!-- Disposisi Khusus Untuk Pengguna Login (jika ada) -->
            <div
                v-if="myPendingDispositions.length > 0"
                class="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-200 space-y-2.5"
            >
                <div class="flex items-center gap-2 text-xs font-bold text-indigo-900">
                    <UserCheck class="w-4 h-4 text-indigo-600" />
                    <span>Tugas Disposisi Untuk Anda ({{ myPendingDispositions.length }})</span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                    <div
                        v-for="item in myPendingDispositions"
                        :key="item.disposisi.id"
                        class="p-3 rounded-xl bg-white border border-indigo-100 flex flex-col justify-between gap-2"
                    >
                        <div class="space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-mono font-bold text-indigo-700">
                                    {{ item.surat.nomor_surat }}
                                </span>
                                <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                                    {{ item.disposisi.status_disposisi }}
                                </span>
                            </div>
                            <p class="text-xs font-bold text-slate-900 line-clamp-1">
                                {{ item.surat.perihal }}
                            </p>
                            <p class="text-[11px] text-slate-600 line-clamp-2">
                                Instruksi: {{ item.disposisi.instruksi }}
                            </p>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1 border-t border-slate-100">
                            <button
                                type="button"
                                @click="openDetail(item.surat)"
                                class="text-[11px] font-bold text-primary hover:underline cursor-pointer"
                            >
                                Buka Detail Surat
                            </button>
                            <div class="flex items-center gap-1">
                                <button
                                    v-if="item.disposisi.status_disposisi === 'menunggu'"
                                    type="button"
                                    @click="updateMyDisposisiStatus(item.disposisi, 'dikerjakan')"
                                    class="px-2 py-1 rounded-lg bg-amber-50 text-amber-800 text-[10px] font-bold hover:bg-amber-100 cursor-pointer"
                                >
                                    Kerjakan
                                </button>
                                <button
                                    type="button"
                                    @click="updateMyDisposisiStatus(item.disposisi, 'selesai')"
                                    class="px-2 py-1 rounded-lg bg-emerald-600 text-white text-[10px] font-bold hover:bg-emerald-700 cursor-pointer"
                                >
                                    Selesai
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4 KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                    <span class="text-xs font-semibold text-slate-500">Total Agenda Surat</span>
                    <div class="mt-1.5 text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ stats.total || 0 }}
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">
                        Masuk: <strong>{{ stats.masuk || 0 }}</strong> • Keluar: <strong>{{ stats.keluar || 0 }}</strong>
                    </p>
                </div>

                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                    <span class="text-xs font-semibold text-slate-500">Perlu Tindak Lanjut</span>
                    <div class="mt-1.5 text-2xl font-extrabold text-amber-600 tabular-nums">
                        {{ stats.perlu_tindak_lanjut || 0 }}
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">
                        Disposisi / balasan aktif
                    </p>
                </div>

                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                    <span class="text-xs font-semibold text-slate-500">Lewat Tenggat / H-3</span>
                    <div
                        :class="[
                            'mt-1.5 text-2xl font-extrabold tabular-nums',
                            stats.terlambat > 0 ? 'text-rose-600' : 'text-slate-800',
                        ]"
                    >
                        {{ (stats.terlambat || 0) + (stats.mendekati_batas || 0) }}
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">
                        {{ stats.terlambat || 0 }} terlambat • {{ stats.mendekati_batas || 0 }} mendekati
                    </p>
                </div>

                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                    <span class="text-xs font-semibold text-slate-500">Selesai & Diarsipkan</span>
                    <div class="mt-1.5 text-2xl font-extrabold text-emerald-600 tabular-nums">
                        {{ stats.selesai || 0 }}
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">
                        Tersimpan aman di arsip digital
                    </p>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="flex items-center gap-2 overflow-x-auto pb-1">
                <button
                    v-if="can('persuratan', 'view')"
                    type="button"
                    @click="activeTab = 'semua'; filterStatus = 'semua';"
                    :class="[
                        'px-4 py-2.5 rounded-xl text-xs font-bold border whitespace-nowrap transition-all cursor-pointer',
                        activeTab === 'semua'
                            ? 'bg-slate-900 text-white border-slate-900 shadow-xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    Semua Agenda ({{ stats.total || 0 }})
                </button>
                <button
                    v-if="can('persuratan', 'view')"
                    type="button"
                    @click="activeTab = 'masuk'; filterStatus = 'semua';"
                    :class="[
                        'px-4 py-2.5 rounded-xl text-xs font-bold border whitespace-nowrap transition-all cursor-pointer inline-flex items-center gap-1.5',
                        activeTab === 'masuk'
                            ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    <Inbox class="w-3.5 h-3.5" />
                    Surat Masuk ({{ stats.masuk || 0 }})
                </button>
                <button
                    v-if="can('persuratan', 'view')"
                    type="button"
                    @click="activeTab = 'keluar'; filterStatus = 'semua';"
                    :class="[
                        'px-4 py-2.5 rounded-xl text-xs font-bold border whitespace-nowrap transition-all cursor-pointer inline-flex items-center gap-1.5',
                        activeTab === 'keluar'
                            ? 'bg-blue-600 text-white border-blue-600 shadow-xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    <Send class="w-3.5 h-3.5" />
                    Surat Keluar ({{ stats.keluar || 0 }})
                </button>
                <button
                    v-if="can('persuratan', 'view')"
                    type="button"
                    @click="activeTab = 'tindak_lanjut'; filterStatus = 'semua';"
                    :class="[
                        'px-4 py-2.5 rounded-xl text-xs font-bold border whitespace-nowrap transition-all cursor-pointer inline-flex items-center gap-1.5',
                        activeTab === 'tindak_lanjut'
                            ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    <Clock class="w-3.5 h-3.5" />
                    Disposisi & Tindak Lanjut
                    <span
                        v-if="stats.perlu_tindak_lanjut > 0"
                        class="px-1.5 py-0.5 rounded-full text-[10px] bg-rose-500 text-white"
                    >
                        {{ stats.perlu_tindak_lanjut }}
                    </span>
                </button>
                <button
                    v-if="can('persuratan', 'klasifikasi')"
                    type="button"
                    @click="activeTab = 'klasifikasi'"
                    :class="[
                        'px-4 py-2.5 rounded-xl text-xs font-bold border whitespace-nowrap transition-all cursor-pointer inline-flex items-center gap-1.5',
                        activeTab === 'klasifikasi'
                            ? 'bg-primary text-white border-primary shadow-xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    <SlidersHorizontal class="w-3.5 h-3.5" />
                    Pengaturan Nomor & Klasifikasi
                </button>
            </div>

            <!-- TAB: KLASIFIKASI & FORMAT NOMOR -->
            <div
                v-if="activeTab === 'klasifikasi'"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-6 space-y-4"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Klasifikasi & Pola Penomoran Surat Otomatis
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Variabel yang didukung: <code class="px-1 bg-slate-100 rounded">{NO}</code>,
                            <code class="px-1 bg-slate-100 rounded">{KLASIFIKASI}</code>,
                            <code class="px-1 bg-slate-100 rounded">{JENIS_SURAT}</code>,
                            <code class="px-1 bg-slate-100 rounded">{SINGKATAN_SPPG}</code>,
                            <code class="px-1 bg-slate-100 rounded">{KODE_UNIT}</code>,
                            <code class="px-1 bg-slate-100 rounded">{BULAN_ROMAWI}</code>,
                            <code class="px-1 bg-slate-100 rounded">{BULAN}</code>,
                            <code class="px-1 bg-slate-100 rounded">{TAHUN}</code>.
                        </p>
                    </div>
                    <button
                        v-if="canManage"
                        type="button"
                        @click="openCreateKlasifikasi"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 cursor-pointer shrink-0"
                    >
                        <Plus class="w-4 h-4" />
                        Tambah Klasifikasi
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div
                        v-for="k in klasifikasiList"
                        :key="k.id"
                        class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 flex items-start justify-between gap-3"
                    >
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-lg bg-slate-900 text-white text-xs font-mono font-bold">
                                    {{ k.kode }}
                                </span>
                                <span class="text-sm font-bold text-slate-900">{{ k.nama }}</span>
                                <span
                                    v-if="k.is_default"
                                    class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold"
                                >
                                    Default
                                </span>
                                <span
                                    v-if="k.is_aktif === false"
                                    class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold"
                                >
                                    Nonaktif
                                </span>
                            </div>
                            <p class="text-[11px] font-mono text-slate-600 break-all">
                                {{ k.format_nomor }}
                            </p>
                        </div>
                        <div v-if="canManage" class="flex items-center gap-1 shrink-0">
                            <button
                                type="button"
                                aria-label="Edit klasifikasi surat"
                                @click="openEditKlasifikasi(k)"
                                class="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:text-primary cursor-pointer"
                                title="Edit Klasifikasi"
                            >
                                <Pencil class="w-3.5 h-3.5" />
                            </button>
                            <button
                                v-if="klasifikasiList.length > 1"
                                type="button"
                                aria-label="Hapus klasifikasi surat"
                                @click="deleteKlasifikasi(k)"
                                class="p-1.5 rounded-lg border border-slate-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer"
                                title="Hapus Klasifikasi"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB: DAFTAR SURAT -->
            <div v-else class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <!-- Filter Bar -->
                <div class="p-4 border-b border-slate-200/80 space-y-3 bg-slate-50/40">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                        <div class="lg:col-span-2 relative">
                            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nomor, perihal, instansi, atau disposisi..."
                                class="w-full pl-9 pr-3 py-2 rounded-xl border-slate-300 text-xs focus:border-primary focus:ring-primary"
                            />
                        </div>

                        <select
                            v-model="filterStatus"
                            class="rounded-xl border-slate-300 text-xs"
                        >
                            <option value="semua">Semua Status</option>
                            <option value="perlu_tindak_lanjut">Perlu Tindak Lanjut</option>
                            <option value="terlambat">Melewati Tenggat</option>
                            <option value="draft">Draft</option>
                            <option value="diterima">Diterima</option>
                            <option value="diproses">Diproses / Disposisi</option>
                            <option value="terkirim">Terkirim</option>
                            <option value="selesai">Selesai</option>
                            <option value="diarsipkan">Diarsipkan</option>
                        </select>

                        <select
                            v-model="filterKategori"
                            aria-label="Filter klasifikasi surat"
                            class="rounded-xl border-slate-300 text-xs"
                        >
                            <option value="semua">Semua Klasifikasi</option>
                            <option v-for="k in klasifikasiList" :key="k.id" :value="k.kode">
                                {{ k.kode }} - {{ k.nama }}
                            </option>
                        </select>

                        <select
                            v-model="filterBulan"
                            class="rounded-xl border-slate-300 text-xs"
                        >
                            <option value="semua">Semua Bulan</option>
                            <option v-for="b in bulanOptions" :key="b.val" :value="b.val">
                                {{ b.label }}
                            </option>
                        </select>

                        <select
                            v-model="selectedTahun"
                            @change="changeTahunServer"
                            class="rounded-xl border-slate-300 text-xs"
                        >
                            <option value="semua">Semua Tahun</option>
                            <option v-for="th in tahunList" :key="th" :value="th">
                                Tahun {{ th }}
                            </option>
                        </select>
                    </div>

                    <div
                        v-if="periodeList.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 text-xs"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                            <span class="text-slate-500 font-medium">Filter Periode Operasional:</span>
                            <select
                                v-model="filterPeriodeId"
                                class="w-full sm:w-auto rounded-lg border-slate-300 text-xs py-1.5 sm:py-1"
                            >
                                <option value="semua">Semua Periode</option>
                                <option v-for="p in periodeList" :key="p.id" :value="p.id">
                                    {{ p.nama }}
                                </option>
                            </select>
                        </div>
                        <span class="text-slate-500">
                            Menampilkan <strong>{{ filteredSurats.length }}</strong> dari {{ surats.length }} surat
                        </span>
                    </div>
                </div>

                <!-- Empty State -->
                <div
                    v-if="filteredSurats.length === 0"
                    class="p-10 text-center space-y-2"
                >
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                        <Mail class="w-6 h-6" />
                    </div>
                    <h3 class="text-sm font-bold text-slate-800">Belum Ada Data Surat</h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        Tidak ditemukan surat pada filter saat ini. Anda dapat mencatat Surat Masuk atau membuat Surat Keluar otomatis ber-Kop SPPG.
                    </p>
                </div>

                <!-- Mobile Card List -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="s in filteredSurats"
                        :key="`m-${s.id}`"
                        class="p-4 space-y-2.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                            s.jenis_surat === 'masuk'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-blue-100 text-blue-800',
                                        ]"
                                    >
                                        {{ s.jenis_surat }}
                                    </span>
                                    <span class="text-[11px] font-mono font-semibold text-slate-700 truncate">
                                        {{ s.nomor_surat }}
                                    </span>
                                </div>
                                <h4 class="text-sm font-bold text-slate-900 leading-snug">
                                    {{ s.perihal }}
                                </h4>
                                <p class="text-xs text-slate-600">
                                    {{ s.jenis_surat === "masuk" ? "Dari:" : "Kepada:" }}
                                    <strong>{{ s.asal_atau_tujuan }}</strong>
                                </p>
                            </div>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full border text-[10px] font-bold shrink-0',
                                    statusLabelMap[s.status]?.cls || 'bg-slate-100 text-slate-700',
                                ]"
                            >
                                {{ statusLabelMap[s.status]?.label || s.status }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                            <span>{{ formatTanggalIndoSurat(s.tanggal_surat) }}</span>
                            <span>• {{ s.kategori_kode }}</span>
                            <span
                                v-if="s.disposisis?.length"
                                class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-semibold"
                            >
                                {{ s.disposisis.length }} Disposisi
                            </span>
                            <span
                                v-if="getDeadlineBadge(s)"
                                :class="['px-2 py-0.5 rounded-full border font-bold', getDeadlineBadge(s).cls]"
                            >
                                {{ getDeadlineBadge(s).text }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 pt-1">
                            <button
                                type="button"
                                @click="openDetail(s)"
                                class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-bold cursor-pointer"
                            >
                                Detail & Disposisi
                            </button>
                            <button
                                v-if="s.mode_pembuatan === 'generator' || s.file_uuid"
                                type="button"
                                @click="downloadSinglePdf(s)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 cursor-pointer"
                            >
                                PDF
                            </button>
                            <button
                                v-if="canManage && s.status !== 'selesai'"
                                type="button"
                                @click="quickMarkDone(s)"
                                class="px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold cursor-pointer"
                            >
                                Selesai
                            </button>
                            <button
                                v-if="canManage"
                                type="button"
                                @click="openEdit(s)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 cursor-pointer"
                            >
                                Edit
                            </button>
                            <button
                                v-if="canManage"
                                type="button"
                                @click="confirmDelete(s)"
                                class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-600 text-xs font-semibold cursor-pointer"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div v-if="filteredSurats.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-4">Agenda & Nomor Surat</th>
                                <th class="py-3 px-4">Tanggal</th>
                                <th class="py-3 px-4">Asal / Tujuan & Perihal</th>
                                <th class="py-3 px-4">Status & Tenggat</th>
                                <th class="py-3 px-4">Disposisi & Arsip</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/80 text-xs">
                            <tr
                                v-for="s in filteredSurats"
                                :key="s.id"
                                class="hover:bg-slate-50/70 transition-colors"
                            >
                                <td class="py-3.5 px-4 align-top">
                                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                        <span
                                            :class="[
                                                'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                                s.jenis_surat === 'masuk'
                                                    ? 'bg-emerald-100 text-emerald-800'
                                                    : 'bg-blue-100 text-blue-800',
                                            ]"
                                        >
                                            {{ s.jenis_surat === "masuk" ? "Masuk" : "Keluar" }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[10px]">
                                            {{ s.kategori_kode }}
                                        </span>
                                        <span
                                            v-if="s.sifat_surat !== 'biasa'"
                                            :class="[
                                                'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                                sifatBadgeMap[s.sifat_surat] || 'bg-slate-100 text-slate-600',
                                            ]"
                                        >
                                            {{ s.sifat_surat }}
                                        </span>
                                    </div>
                                    <div class="font-mono font-bold text-slate-900">
                                        {{ s.nomor_surat }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 align-top whitespace-nowrap text-slate-700 font-medium">
                                    {{ formatTanggalIndoSurat(s.tanggal_surat) }}
                                </td>

                                <td class="py-3.5 px-4 align-top max-w-sm">
                                    <div class="font-bold text-slate-900 leading-snug">
                                        {{ s.perihal }}
                                    </div>
                                    <div class="text-slate-600 mt-0.5">
                                        {{ s.jenis_surat === "masuk" ? "Dari:" : "Kepada:" }}
                                        <span class="font-semibold">{{ s.asal_atau_tujuan }}</span>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 align-top space-y-1.5">
                                    <span
                                        :class="[
                                            'inline-flex px-2.5 py-0.5 rounded-full border text-[11px] font-bold',
                                            statusLabelMap[s.status]?.cls || 'bg-slate-100 text-slate-700',
                                        ]"
                                    >
                                        {{ statusLabelMap[s.status]?.label || s.status }}
                                    </span>
                                    <div v-if="getDeadlineBadge(s)">
                                        <span
                                            :class="[
                                                'inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold',
                                                getDeadlineBadge(s).cls,
                                            ]"
                                        >
                                            {{ getDeadlineBadge(s).text }}
                                        </span>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 align-top space-y-1">
                                    <div v-if="s.disposisis?.length" class="space-y-1">
                                        <div
                                            v-for="d in s.disposisis.slice(0, 2)"
                                            :key="d.id"
                                            class="text-[11px] text-slate-700"
                                        >
                                            <span class="font-semibold">{{ d.ke_nama }}</span>
                                            <span class="text-slate-400"> ({{ d.status_disposisi }})</span>
                                        </div>
                                        <span
                                            v-if="s.disposisis.length > 2"
                                            class="text-[10px] font-semibold text-primary"
                                        >
                                            +{{ s.disposisis.length - 2 }} lainnya
                                        </span>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-400">Belum ada disposisi</span>

                                    <div class="flex items-center gap-2 pt-0.5">
                                        <a
                                            v-if="s.file_uuid"
                                            :href="route('persuratan.file.stream', s.file_uuid)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                        >
                                            <Paperclip class="w-3 h-3" />
                                            Berkas Arsip
                                        </a>
                                        <span
                                            v-if="s.mode_pembuatan === 'generator'"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700"
                                        >
                                            Generator Kop
                                        </span>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 align-top text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1">
                                        <button
                                            type="button"
                                            aria-label="Lihat detail dan disposisi surat"
                                            @click="openDetail(s)"
                                            class="p-2 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 cursor-pointer"
                                            title="Detail & Disposisi"
                                        >
                                            <Eye class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            v-if="s.mode_pembuatan === 'generator' || s.file_uuid"
                                            type="button"
                                            aria-label="Download PDF atau berkas surat"
                                            @click="downloadSinglePdf(s)"
                                            class="p-2 rounded-lg border border-slate-200 bg-white text-indigo-600 hover:bg-indigo-50 cursor-pointer"
                                            title="Download PDF / Berkas"
                                        >
                                            <Printer class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            v-if="canManage && s.status !== 'selesai'"
                                            type="button"
                                            aria-label="Tandai surat selesai"
                                            @click="quickMarkDone(s)"
                                            class="p-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                                            title="Tandai Selesai"
                                        >
                                            <Check class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            v-if="canManage"
                                            type="button"
                                            aria-label="Edit agenda surat"
                                            @click="openEdit(s)"
                                            class="p-2 rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-primary cursor-pointer"
                                            title="Edit Surat"
                                        >
                                            <Pencil class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            v-if="canManage"
                                            type="button"
                                            aria-label="Hapus agenda surat"
                                            @click="confirmDelete(s)"
                                            class="p-2 rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer"
                                            title="Hapus Surat"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal Form Tambah / Edit Surat -->
        <SuratFormModal
            :show="showFormModal"
            :editing-surat="editingSurat"
            :default-jenis="defaultJenisForm"
            :klasifikasi-list="klasifikasiList"
            :petugas-list="petugasList"
            :kop-config="kopConfig"
            :unit-sppg="unitSppg"
            :pejabat-sppg="pejabatSppg"
            :next-numbers="nextNumbers"
            @close="showFormModal = false"
            @saved="showFormModal = false"
        />

        <!-- Modal Detail & Disposisi -->
        <SuratDetailDisposisiModal
            :show="showDetailModal"
            :surat="detailSurat"
            :can-manage="canManage"
            :current-user-id="currentUserId"
            :user-list="userList"
            :petugas-list="petugasList"
            :kop-config="kopConfig"
            :unit-sppg="unitSppg"
            :pejabat-sppg="pejabatSppg"
            @close="showDetailModal = false"
            @edit="openEdit"
        />

        <!-- Modal Konfirmasi Hapus Surat -->
        <Teleport to="body">
            <div
                v-if="deleteTarget"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-surat-modal-title"
                @keydown.esc="deleteTarget = null"
                @click.self="deleteTarget = null"
                class="fixed inset-0 z-[10000] flex items-center justify-center p-4 bg-slate-900/65"
            >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-5 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <ShieldAlert class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 id="delete-surat-modal-title" class="text-base font-bold text-slate-900">Hapus Agenda Surat?</h3>
                        <p class="text-xs text-slate-600 mt-1">
                            Surat <strong>{{ deleteTarget.nomor_surat }}</strong> ({{ deleteTarget.perihal }}) beserta file arsip digital dan disposisinya akan dihapus.
                        </p>
                    </div>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                    <button
                        type="button"
                        @click="deleteTarget = null"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDelete"
                        :disabled="deletingSurat"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-700 disabled:opacity-50 cursor-pointer"
                    >
                        {{ deletingSurat ? "Menghapus..." : "Ya, Hapus Surat" }}
                    </button>
                </div>
            </div>
            </div>
        </Teleport>

        <!-- Modal Klasifikasi & Format Nomor -->
        <Teleport to="body">
            <div
                v-if="showKlasModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="klas-surat-modal-title"
                @keydown.esc="showKlasModal = false"
                @click.self="showKlasModal = false"
                class="fixed inset-0 z-[10000] flex items-center justify-center p-4 bg-slate-900/65"
            >
            <div class="w-full max-w-lg bg-white rounded-2xl shadow-lg border border-slate-200 p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 id="klas-surat-modal-title" class="text-base font-bold text-slate-900">
                        {{ klasForm.id ? `Edit Klasifikasi (${klasForm.kode})` : "Tambah Klasifikasi Surat" }}
                    </h3>
                    <button
                        type="button"
                        aria-label="Tutup modal klasifikasi surat"
                        @click="showKlasModal = false"
                        class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 cursor-pointer"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="space-y-3">
                    <div v-if="!klasForm.id">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Klasifikasi *</label>
                        <input
                            v-model="klasForm.kode"
                            type="text"
                            placeholder="Contoh: UND / SP / PKS"
                            class="w-full rounded-xl border-slate-300 text-sm uppercase font-mono"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Klasifikasi *</label>
                        <input
                            v-model="klasForm.nama"
                            type="text"
                            placeholder="Contoh: Undangan Rapat"
                            class="w-full rounded-xl border-slate-300 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Format Pola Nomor Surat *</label>
                        <input
                            ref="formatInputRef"
                            v-model="klasForm.format_nomor"
                            type="text"
                            class="w-full rounded-xl border-slate-300 text-xs font-mono"
                        />
                        <div class="mt-2 rounded-xl border border-slate-200 bg-slate-50/80 p-2.5 space-y-2">
                            <div class="text-[11px] font-semibold text-slate-600">
                                Klik variabel di bawah untuk langsung menyisipkan ke pola nomor:
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="v in klasVariables"
                                    :key="v.token"
                                    type="button"
                                    @click="insertKlasVariable(v.token)"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white hover:bg-blue-50 border border-slate-200 hover:border-blue-300 text-[11px] font-mono font-bold text-slate-800 hover:text-blue-700 transition-colors cursor-pointer"
                                    :title="`${v.label} (Contoh: ${v.sample})`"
                                >
                                    <span>{{ v.token }}</span>
                                    <span class="font-sans font-normal text-[10px] text-slate-400">({{ v.sample }})</span>
                                </button>
                            </div>
                            <div class="pt-1.5 border-t border-slate-200/80 flex items-center justify-between gap-2 text-[11px]">
                                <span class="text-slate-500 font-semibold shrink-0">Contoh Hasil:</span>
                                <span class="font-mono font-bold text-emerald-700 truncate">{{ klasFormatPreview }}</span>
                            </div>
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input v-model="klasForm.is_default" type="checkbox" class="rounded border-slate-300 text-primary" />
                        Jadikan Klasifikasi Default saat buat surat baru
                    </label>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showKlasModal = false"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="saveKlasifikasi"
                        :disabled="savingKlas"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 disabled:opacity-50 cursor-pointer"
                    >
                        {{ savingKlas ? "Menyimpan..." : "Simpan" }}
                    </button>
                </div>
            </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
