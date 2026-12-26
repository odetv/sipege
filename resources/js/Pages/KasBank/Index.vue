<script setup>
import { ref, computed } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import DataMasterExcelModal from "@/Components/DataMasterExcelModal.vue";
import DataMasterExportDropdown from "@/Components/DataMasterExportDropdown.vue";
import { exportKasBankPdf } from "@/Services/exportDataMasterPdfHelper";
import {
    Landmark,
    CreditCard,
    Wallet,
    Plus,
    Edit3,
    Trash2,
    CheckCircle2,
    Copy,
    Check,
    Star,
    X,
    Building2,
    Info,
    AlertCircle,
    AlertTriangle,
    MapPin,
    Calendar,
    ShieldCheck,
    RotateCcw,
    Save,
    Loader2,
    Download,
    Upload,
} from "lucide-vue-next";
import Modal from "@/Components/Modal.vue";

const props = defineProps({
    unitSppg: {
        type: Object,
        default: null,
    },
    rekeningList: {
        type: Array,
        default: () => [],
    },
    saldoAwal: {
        type: Object,
        default: null,
    },
    activeTab: {
        type: String,
        default: "rekening",
    },
});

const currentTab = ref(props.activeTab === "saldo-awal" ? "saldo-awal" : "rekening");

function switchTab(tab) {
    currentTab.value = tab;
}

const activeRekeningCount = computed(() =>
    (props.rekeningList || []).filter(
        (r) =>
            r.status_aktif !== false &&
            Boolean(r.nomor_virtual_account || r.nomor_rekening),
    ).length,
);
const hasRekening = computed(() => (props.rekeningList || []).length >= 1);
const isRekeningMissing = computed(() => activeRekeningCount.value === 0);
const primaryRekening = computed(() =>
    (props.rekeningList || []).find((r) => r.is_utama) || (props.rekeningList || [])[0] || null,
);

// ─── FORMATTERS ───────────────────────────────────────────────────────────────
function formatRupiah(num) {
    const val = Number(num) || 0;
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val);
}

function formatTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

function getTodayStr() {
    const d = new Date();
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

// ─── STATE REKENING BANK ──────────────────────────────────────────────────────
const bankOptions = [
    "BNI",
    "BRI",
    "BCA",
    "Mandiri",
    "BSI",
    "BTN",
    "BPD Bali",
    "CIMB Niaga",
    "Danamon",
    "Permata",
    "Lainnya",
];
const knownBankNames = bankOptions.filter((b) => b !== "Lainnya");

const showModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const isSubmitting = ref(false);
const rekeningErrors = ref({});

const form = ref({
    jenis_bank: "",
    nama_bank_lainnya: "",
    nama_rekening: "",
    nomor_virtual_account: "",
    kantor_cabang: "",
    is_utama: false,
});

const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const copiedText = ref("");
function copyToClipboard(text, id) {
    if (!text) return;
    navigator.clipboard.writeText(text);
    copiedText.value = id;
    setTimeout(() => {
        if (copiedText.value === id) {
            copiedText.value = "";
        }
    }, 2000);
}

function clearRekeningError(field) {
    if (rekeningErrors.value[field]) {
        const next = { ...rekeningErrors.value };
        delete next[field];
        rekeningErrors.value = next;
    }
}

function handleRekeningNumericInput(field, e) {
    const cleaned = String(e.target.value || "").replace(/\D/g, "");
    form.value[field] = cleaned;
    e.target.value = cleaned;
    clearRekeningError(field);
}

function openTambahModal() {
    currentTab.value = "rekening";
    if (hasRekening.value && primaryRekening.value) {
        openEditModal(primaryRekening.value);
        return;
    }
    isEditing.value = false;
    editingId.value = null;
    rekeningErrors.value = {};
    form.value = {
        jenis_bank: "",
        nama_bank_lainnya: "",
        nama_rekening: "",
        nomor_virtual_account: "",
        kantor_cabang: "",
        is_utama: true,
    };
    showModal.value = true;
}

function openEditModal(rek) {
    isEditing.value = true;
    editingId.value = rek.id;
    rekeningErrors.value = {};

    const rawBank = String(rek.jenis_bank || "").trim();
    const cleanBank = rawBank.replace(/^Bank\s+/i, "").trim();
    let mappedBank = "";
    let customOther = rek.nama_bank_lainnya || "";

    if (!cleanBank) {
        mappedBank = "";
    } else if (knownBankNames.includes(cleanBank)) {
        mappedBank = cleanBank;
        customOther = "";
    } else if (rawBank === "Lainnya") {
        mappedBank = "Lainnya";
    } else {
        mappedBank = "Lainnya";
        customOther = rek.nama_bank_lainnya || cleanBank;
    }

    form.value = {
        jenis_bank: mappedBank,
        nama_bank_lainnya: customOther,
        nama_rekening: rek.nama_rekening || "",
        nomor_virtual_account: rek.nomor_virtual_account || rek.nomor_rekening || "",
        kantor_cabang: rek.kantor_cabang || "",
        is_utama: Boolean(rek.is_utama),
    };
    showModal.value = true;
}

function validateRekeningForm() {
    const errs = {};
    if (!String(form.value.jenis_bank || "").trim()) {
        errs.jenis_bank = "Jenis bank wajib dipilih.";
    }
    if (
        form.value.jenis_bank === "Lainnya" &&
        !String(form.value.nama_bank_lainnya || "").trim()
    ) {
        errs.nama_bank_lainnya = "Nama bank lainnya wajib diisi.";
    }
    if (!String(form.value.kantor_cabang || "").trim()) {
        errs.kantor_cabang = "Kantor cabang (KCP) wajib diisi.";
    }
    if (!String(form.value.nama_rekening || "").trim()) {
        errs.nama_rekening = "Nama rekening (atas nama) wajib diisi.";
    }
    const noVa = String(form.value.nomor_virtual_account || "").trim();
    if (!noVa) {
        errs.nomor_virtual_account = "Nomor Virtual Account (VA) wajib diisi.";
    } else if (!/^\d+$/.test(noVa)) {
        errs.nomor_virtual_account = "Nomor Virtual Account (VA) hanya boleh berisi angka.";
    }
    rekeningErrors.value = errs;
    return Object.keys(errs).length === 0;
}

function submitForm() {
    if (!validateRekeningForm()) {
        return;
    }

    isSubmitting.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            isSubmitting.value = false;
        },
        onError: (errors) => {
            rekeningErrors.value = { ...errors };
            isSubmitting.value = false;
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    };

    if (isEditing.value && editingId.value) {
        router.put(route("kas-bank.rekening-bank.update", editingId.value), form.value, options);
    } else {
        router.post(route("kas-bank.rekening-bank.store"), form.value, options);
    }
}

function confirmDelete(rek) {
    itemToDelete.value = rek;
    showDeleteModal.value = true;
}

function executeDelete() {
    if (!itemToDelete.value || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(route("kas-bank.rekening-bank.destroy", itemToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            itemToDelete.value = null;
            isDeleting.value = false;
        },
        onError: () => {
            isDeleting.value = false;
        },
    });
}

function setAsUtama(rek) {
    router.patch(
        route("kas-bank.rekening-bank.set-utama", rek.id),
        {},
        { preserveScroll: true },
    );
}

function getBankBadgeStyle(bank) {
    const b = (bank || "").toUpperCase();
    if (b.includes("BNI")) return "bg-orange-50 text-orange-700 border-orange-200";
    if (b.includes("BRI")) return "bg-blue-50 text-blue-700 border-blue-200";
    if (b.includes("MANDIRI")) return "bg-amber-50 text-amber-800 border-amber-200";
    if (b.includes("BCA")) return "bg-sky-50 text-sky-700 border-sky-200";
    if (b.includes("BSI")) return "bg-emerald-50 text-emerald-700 border-emerald-200";
    return "bg-slate-50 text-slate-700 border-slate-200";
}

// ─── STATE SALDO AWAL ─────────────────────────────────────────────────────────
const showSaldoAwalConfirmModal = ref(false);
const isSubmittingSaldoAwal = ref(false);
const saldoAwalError = ref("");

const saldoAwalForm = ref({
    tanggal: getTodayStr(),
    nominal: "",
    nominalDisplay: "",
    keterangan: "Saldo Awal Kas / Bank SPPG",
});

function onSaldoAwalNominalInput(e) {
    const raw = e.target.value.replace(/[^0-9]/g, "");
    saldoAwalError.value = "";
    if (!raw) {
        saldoAwalForm.value.nominal = "";
        saldoAwalForm.value.nominalDisplay = "";
        return;
    }
    const num = parseInt(raw, 10);
    saldoAwalForm.value.nominal = num;
    saldoAwalForm.value.nominalDisplay = "Rp " + num.toLocaleString("id-ID");
}

function openSaldoAwalConfirm() {
    if (isRekeningMissing.value) {
        saldoAwalError.value = "Rekening Bank (VA) wajib diisi terlebih dahulu sebelum menetapkan Saldo Awal.";
        return;
    }
    if (saldoAwalForm.value.nominal === "" || Number(saldoAwalForm.value.nominal) < 0) {
        saldoAwalError.value = "Silakan masukkan nominal saldo awal yang valid.";
        return;
    }
    saldoAwalError.value = "";
    showSaldoAwalConfirmModal.value = true;
}

function submitSaldoAwal() {
    isSubmittingSaldoAwal.value = true;
    router.post(
        route("kas-bank.saldo-awal.store"),
        {
            tanggal: saldoAwalForm.value.tanggal,
            nominal: saldoAwalForm.value.nominal,
            keterangan: saldoAwalForm.value.keterangan,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSaldoAwalConfirmModal.value = false;
                isSubmittingSaldoAwal.value = false;
            },
            onError: () => {
                isSubmittingSaldoAwal.value = false;
            },
        },
    );
}

const showEditSaldoAwalModal = ref(false);
const isSubmittingEditSaldoAwal = ref(false);
const editSaldoAwalError = ref("");
const editSaldoAwalForm = ref({
    tanggal: getTodayStr(),
    nominal: "",
    nominalDisplay: "",
    keterangan: "",
});

function openEditSaldoAwal() {
    if (!props.saldoAwal) return;
    editSaldoAwalError.value = "";
    const nom = Number(props.saldoAwal.nominal) || 0;
    editSaldoAwalForm.value = {
        tanggal: props.saldoAwal.tanggal || getTodayStr(),
        nominal: nom,
        nominalDisplay: nom ? "Rp " + nom.toLocaleString("id-ID") : "",
        keterangan: props.saldoAwal.keterangan || "Saldo Awal Kas / Bank SPPG",
    };
    showEditSaldoAwalModal.value = true;
}

function onEditSaldoAwalNominalInput(e) {
    const raw = e.target.value.replace(/[^0-9]/g, "");
    editSaldoAwalError.value = "";
    if (!raw) {
        editSaldoAwalForm.value.nominal = "";
        editSaldoAwalForm.value.nominalDisplay = "";
        return;
    }
    const num = parseInt(raw, 10);
    editSaldoAwalForm.value.nominal = num;
    editSaldoAwalForm.value.nominalDisplay = "Rp " + num.toLocaleString("id-ID");
}

function submitUpdateSaldoAwal() {
    if (editSaldoAwalForm.value.nominal === "" || Number(editSaldoAwalForm.value.nominal) < 0) {
        editSaldoAwalError.value = "Nominal saldo awal wajib diisi.";
        return;
    }

    isSubmittingEditSaldoAwal.value = true;
    router.put(
        route("kas-bank.saldo-awal.update"),
        {
            tanggal: editSaldoAwalForm.value.tanggal,
            nominal: editSaldoAwalForm.value.nominal,
            keterangan: editSaldoAwalForm.value.keterangan,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showEditSaldoAwalModal.value = false;
                isSubmittingEditSaldoAwal.value = false;
            },
            onError: () => {
                isSubmittingEditSaldoAwal.value = false;
            },
        },
    );
}

const showTarikSaldoAwalModal = ref(false);
const isSubmittingTarikSaldoAwal = ref(false);

function confirmTarikSaldoAwal() {
    showTarikSaldoAwalModal.value = true;
}

function executeTarikSaldoAwal() {
    isSubmittingTarikSaldoAwal.value = true;
    router.delete(route("kas-bank.saldo-awal.destroy"), {
        preserveScroll: true,
        onSuccess: () => {
            showTarikSaldoAwalModal.value = false;
            isSubmittingTarikSaldoAwal.value = false;
        },
        onError: () => {
            isSubmittingTarikSaldoAwal.value = false;
        },
    });
}
const isImportKasBankOpen = ref(false);
const isExportingPdf = ref(false);
async function handleExportKasBankPdf() {
    if (isExportingPdf.value) return;
    isExportingPdf.value = true;
    try {
        await exportKasBankPdf(props.rekeningList, props.saldoAwal, props.unitSppg);
    } finally {
        isExportingPdf.value = false;
    }
}
</script>

<template>
    <Head title="Kas & Bank - SIPEGE" />

    <AppLayout
        title="Kas & Bank SPPG"
        subtitle="Pengelolaan Rekening Bank Resmi dan Penetapan Saldo Awal Operasional SPPG"
        :unit-sppg="unitSppg"
    >
        <Deferred :data="['rekeningList', 'saldoAwal']">
            <template #fallback>
                <DataMasterSkeleton variant="kas-bank" />
            </template>

            <div class="space-y-5 w-full pb-16">
            <!-- ─── HEADER UTAMA ─── -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 sm:p-6 rounded-2xl border border-slate-200/80 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="h-11 w-11 rounded-xl bg-primary/10 text-primary border border-primary/20 flex items-center justify-center shrink-0">
                        <Landmark class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
                            Kas &amp; Bank
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-600 mt-0.5">
                            Kelola rekening bank operasional, Virtual Account (VA), dan saldo awal kas/bank SPPG dalam satu tempat.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                    <DataMasterExportDropdown
                        v-if="$page.props.auth?.isSuperAdmin || ($page.props.auth?.permissions?.data_master?.actions?.export ?? true)"
                        :excel-url="route('kas-bank.export-excel')"
                        :is-exporting-pdf="isExportingPdf"
                        @export-pdf="handleExportKasBankPdf"
                    />
                    <button
                        v-if="$page.props.auth?.isSuperAdmin || ($page.props.auth?.permissions?.data_master?.actions?.import ?? true)"
                        type="button"
                        @click="isImportKasBankOpen = true"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold transition-colors shadow-2xs cursor-pointer whitespace-nowrap"
                    >
                        <Upload class="h-3.5 w-3.5 shrink-0" />
                        <span>Import Excel</span>
                    </button>
                    <template v-if="currentTab === 'rekening'">
                        <button
                            v-if="!hasRekening"
                            type="button"
                            @click="openTambahModal"
                            class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-semibold transition-colors shadow-xs cursor-pointer whitespace-nowrap"
                        >
                            <Plus class="h-4 w-4 shrink-0" />
                            <span>Tambah Rekening Bank</span>
                        </button>
                        <button
                            v-else-if="primaryRekening"
                            type="button"
                            @click="openEditModal(primaryRekening)"
                            class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 text-xs font-semibold transition-colors shadow-2xs cursor-pointer whitespace-nowrap"
                        >
                            <Edit3 class="h-3.5 w-3.5 text-primary shrink-0" />
                            <span>Ubah Rekening Bank</span>
                        </button>
                    </template>

                    <template v-else-if="props.saldoAwal">
                        <button
                            type="button"
                            @click="openEditSaldoAwal"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg text-xs font-semibold transition-colors shadow-2xs cursor-pointer whitespace-nowrap"
                        >
                            <Edit3 class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                            <span>Ubah Saldo Awal</span>
                        </button>
                        <button
                            type="button"
                            @click="confirmTarikSaldoAwal"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-xs font-semibold transition-colors shadow-2xs cursor-pointer whitespace-nowrap"
                        >
                            <RotateCcw class="h-3.5 w-3.5 text-rose-600 shrink-0" />
                            <span>Tarik / Reset</span>
                        </button>
                    </template>
                </div>
            </div>

            <!-- ─── PERINGATAN REKENING BANK WAJIB DIISI ─── -->
            <div
                v-if="isRekeningMissing"
                class="p-4 sm:p-5 rounded-2xl bg-rose-50 border border-rose-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3.5 shadow-2xs"
            >
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-0.5">
                        <h3 class="text-xs sm:text-sm font-extrabold text-rose-900">
                            Rekening Bank SPPG Wajib Diisi
                        </h3>
                        <p class="text-xs text-rose-700 leading-relaxed">
                            SPPG ini belum memiliki rekening bank aktif. Tambahkan minimal satu rekening bank resmi agar pencatatan keuangan, penyaluran insentif, dan laporan berjalan lancar.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="openTambahModal"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer shrink-0"
                >
                    <Plus class="w-4 h-4" />
                    <span>Isi Rekening Bank Sekarang</span>
                </button>
            </div>

            <!-- ─── TABS NAVIGATION ─── -->
            <div class="flex items-center gap-2 overflow-x-auto pb-0.5">
                <button
                    type="button"
                    @click="switchTab('rekening')"
                    :class="[
                        'px-4 py-2.5 rounded-xl font-bold text-xs sm:text-sm whitespace-nowrap transition-all flex items-center gap-2 cursor-pointer border shadow-2xs',
                        currentTab === 'rekening'
                            ? 'bg-primary text-white border-primary shadow-sm shadow-primary/20'
                            : 'bg-white text-slate-600 border-slate-200/80 hover:bg-slate-50 hover:text-slate-900',
                    ]"
                >
                    <CreditCard class="w-4 h-4 shrink-0" />
                    <span>Rekening Bank</span>
                    <span
                        v-if="isRekeningMissing"
                        :class="[
                            'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-extrabold border',
                            currentTab === 'rekening'
                                ? 'bg-rose-500 text-white border-rose-400'
                                : 'bg-rose-100 text-rose-700 border-rose-200',
                        ]"
                    >
                        <AlertTriangle class="w-3 h-3 shrink-0" />
                        <span>Wajib Diisi</span>
                    </span>
                    <span
                        v-else
                        :class="[
                            'px-2 py-0.5 text-[10.5px] font-extrabold rounded-md border',
                            currentTab === 'rekening'
                                ? 'bg-emerald-500/30 text-white border-white/30'
                                : 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        ]"
                    >
                        Aktif
                    </span>
                </button>

                <button
                    type="button"
                    @click="switchTab('saldo-awal')"
                    :class="[
                        'px-4 py-2.5 rounded-xl font-bold text-xs sm:text-sm whitespace-nowrap transition-all flex items-center gap-2 cursor-pointer border shadow-2xs',
                        currentTab === 'saldo-awal'
                            ? 'bg-primary text-white border-primary shadow-sm shadow-primary/20'
                            : 'bg-white text-slate-600 border-slate-200/80 hover:bg-slate-50 hover:text-slate-900',
                    ]"
                >
                    <Wallet class="w-4 h-4 shrink-0" />
                    <span>Saldo Awal</span>
                    <span
                        :class="[
                            'px-2 py-0.5 text-[10.5px] font-extrabold rounded-md border',
                            props.saldoAwal
                                ? (currentTab === 'saldo-awal'
                                    ? 'bg-emerald-500/30 text-white border-white/30'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200')
                                : (currentTab === 'saldo-awal'
                                    ? 'bg-white/20 text-white border-white/30'
                                    : 'bg-slate-100 text-slate-600 border-slate-200'),
                        ]"
                    >
                        {{ props.saldoAwal ? 'Aktif' : 'Belum Diatur' }}
                    </span>
                </button>
            </div>

            <!-- TAB 1: REKENING BANK -->
            <div v-if="currentTab === 'rekening'" class="space-y-5">
                <div
                    v-if="props.rekeningList && props.rekeningList.length > 0"
                    class="space-y-4"
                >
                    <div
                        v-for="rek in props.rekeningList"
                        :key="rek.id"
                        class="rounded-2xl border border-primary/25 bg-white overflow-hidden shadow-2xs"
                    >
                        <div class="p-5 sm:p-7 bg-slate-50/70">
                            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-7 items-center">
                                <!-- Kiri: Identitas Bank, VA Besar & Atas Nama -->
                                <div class="lg:col-span-7 space-y-4 min-w-0">
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <span :class="['px-3 py-1 rounded-xl text-xs font-black uppercase tracking-wider border shadow-2xs', getBankBadgeStyle(rek.jenis_bank)]">
                                            {{ rek.jenis_bank === 'Lainnya' ? rek.nama_bank_lainnya : rek.jenis_bank }}
                                        </span>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                            <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                                            <span>Rekening Resmi SPPG</span>
                                        </span>
                                    </div>

                                    <div>
                                        <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                            Atas Nama Rekening
                                        </p>
                                        <p class="text-lg sm:text-xl font-black text-slate-900 leading-snug break-words mt-0.5">
                                            {{ rek.nama_rekening }}
                                        </p>
                                    </div>

                                    <div class="bg-white/90 p-3.5 sm:p-4 rounded-2xl border border-primary/20 shadow-2xs">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <span class="text-[10.5px] font-bold text-primary uppercase tracking-wider block">
                                                    Nomor Virtual Account (VA)
                                                </span>
                                                <p class="text-xl sm:text-2xl font-black font-mono text-primary tracking-wider break-all mt-0.5">
                                                    {{ rek.nomor_virtual_account || rek.nomor_rekening }}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                @click="copyToClipboard(rek.nomor_virtual_account || rek.nomor_rekening, `va-${rek.id}`)"
                                                class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-50 hover:bg-primary hover:text-white text-slate-700 border border-slate-200 hover:border-primary text-xs font-bold transition-colors cursor-pointer shrink-0"
                                                title="Salin Nomor Virtual Account"
                                            >
                                                <Check v-if="copiedText === `va-${rek.id}`" class="h-3.5 w-3.5 text-emerald-500" />
                                                <Copy v-else class="h-3.5 w-3.5" />
                                                <span>{{ copiedText === `va-${rek.id}` ? 'Tersalin' : 'Salin VA' }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Kanan: Panel Rincian Unit & Aksi -->
                                <div class="lg:col-span-5 bg-white/95 p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3.5">
                                    <div class="space-y-2.5 text-xs">
                                        <div class="flex items-start justify-between gap-3 pb-2.5 border-b border-slate-100">
                                            <span class="text-slate-600 font-semibold flex items-center gap-1.5 shrink-0">
                                                <Building2 class="h-3.5 w-3.5 text-indigo-500" />
                                                <span>Unit SPPG</span>
                                            </span>
                                            <span class="font-bold text-slate-800 text-right break-words">
                                                {{ props.unitSppg?.nama || "SPPG Mandiri" }}
                                            </span>
                                        </div>

                                        <div class="flex items-start justify-between gap-3 pb-2.5 border-b border-slate-100">
                                            <span class="text-slate-600 font-semibold flex items-center gap-1.5 shrink-0">
                                                <Landmark class="h-3.5 w-3.5 text-blue-500" />
                                                <span>Bank Penyelenggara</span>
                                            </span>
                                            <span class="font-bold text-slate-800 text-right">
                                                {{ rek.jenis_bank === 'Lainnya' ? rek.nama_bank_lainnya : rek.jenis_bank }}
                                            </span>
                                        </div>

                                        <div class="flex items-start justify-between gap-3">
                                            <span class="text-slate-600 font-semibold flex items-center gap-1.5 shrink-0">
                                                <MapPin class="h-3.5 w-3.5 text-amber-500" />
                                                <span>Kantor Cabang</span>
                                            </span>
                                            <span class="font-bold text-slate-800 text-right break-words">
                                                {{ rek.kantor_cabang || "-" }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            @click="openEditModal(rek)"
                                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition-colors cursor-pointer"
                                        >
                                            <Edit3 class="h-3.5 w-3.5 text-slate-600" />
                                            <span>Edit Rekening</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="confirmDelete(rek)"
                                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition-colors cursor-pointer"
                                        >
                                            <Trash2 class="h-3.5 w-3.5 text-rose-600" />
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="px-5 sm:px-7 py-3.5 bg-blue-50/40 border-t border-slate-200/70 flex items-center gap-2 text-xs text-slate-600">
                            <Info class="h-4 w-4 shrink-0 text-primary" />
                            <span>Rekening Virtual Account (VA) ini digunakan sebagai acuan resmi dropping anggaran, penerimaan dana, dan dokumen keuangan SPPG.</span>
                        </div>
                    </div>
                </div>

                <!-- EMPTY STATE REKENING -->
                <div
                    v-else
                    class="rounded-2xl border border-dashed border-rose-300 p-10 bg-white text-center flex flex-col items-center justify-center shadow-2xs"
                >
                    <div class="h-16 w-16 rounded-2xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center mb-3">
                        <Landmark class="h-8 w-8" />
                    </div>
                    <h3 class="text-base font-extrabold text-slate-900 mb-1">
                        Belum Ada Rekening Bank Ditambahkan
                    </h3>
                    <p class="text-xs text-slate-600 max-w-md mb-4 leading-relaxed">
                        Tambahkan 1 rekening bank operasional dan Virtual Account (VA) SPPG untuk keperluan pencatatan transaksi, penyaluran insentif, dan penerimaan anggaran.
                    </p>
                    <button
                        type="button"
                        @click="openTambahModal"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold transition-all shadow-xs cursor-pointer"
                    >
                        <Plus class="h-4 w-4" />
                        <span>Tambah Rekening Sekarang</span>
                    </button>
                </div>

                <!-- PANEL RINGKASAN & KETENTUAN REKENING (2 KOLOM SEIMBANG) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-2">
                            <ShieldCheck class="h-4 w-4 text-primary" />
                            Ketentuan Rekening Bank SPPG
                        </h3>
                        <ul class="text-xs text-slate-600 space-y-1.5 list-disc pl-4">
                            <li>Setiap unit SPPG hanya menggunakan 1 Rekening Virtual Account (VA) resmi.</li>
                            <li>Nomor Virtual Account digunakan otomatis pada lampiran RAB dan dokumen pertanggungjawaban keuangan.</li>
                            <li>Data rekening dapat diperbarui atau diganti kapan saja melalui tombol Edit Rekening.</li>
                        </ul>
                    </div>

                    <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col justify-between gap-3">
                        <div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-2">
                                <Wallet class="h-4 w-4 text-emerald-600" />
                                Keterkaitan Saldo Awal Kas &amp; Bank
                            </h3>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                <template v-if="props.saldoAwal">
                                    Saldo awal SPPG saat ini aktif sebesar <strong class="text-emerald-700">{{ formatRupiah(props.saldoAwal.nominal) }}</strong> (per {{ formatTanggalIndo(props.saldoAwal.tanggal) }}).
                                </template>
                                <template v-else>
                                    Saldo awal kas/bank belum ditetapkan. Lengkapi tab Saldo Awal agar perhitungan Buku Kas Umum (BKU) dan saldo akhir berjalan akurat.
                                </template>
                            </p>
                        </div>
                        <div>
                            <button
                                type="button"
                                @click="switchTab('saldo-awal')"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition-colors cursor-pointer"
                            >
                                <Wallet class="h-3.5 w-3.5 text-emerald-600" />
                                <span>{{ props.saldoAwal ? 'Lihat / Kelola Saldo Awal' : 'Tetapkan Saldo Awal Sekarang' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════════════════════ -->
            <!-- TAB 2: SALDO AWAL                                              -->
            <!-- ══════════════════════════════════════════════════════════════ -->
            <div v-else class="space-y-5">
                <!-- KARTU SALDO AWAL SUDAH DITETAPKAN -->
                <div
                    v-if="props.saldoAwal"
                    class="rounded-2xl border border-emerald-200 bg-white overflow-hidden shadow-2xs"
                >
                    <div class="p-6 sm:p-8 bg-emerald-50/40">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
                            <div>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 mb-3">
                                    <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                                    Saldo Awal Telah Aktif &amp; Ditetapkan
                                </span>
                                <p class="text-xs font-semibold text-slate-600 uppercase tracking-wider">
                                    Posisi Saldo Awal Kas / Bank
                                </p>
                                <p class="text-3xl sm:text-4xl font-black text-emerald-700 tracking-tight mt-1">
                                    {{ formatRupiah(props.saldoAwal.nominal) }}
                                </p>
                                <p class="text-xs text-slate-600 mt-2 flex items-center gap-1.5">
                                    <Calendar class="h-3.5 w-3.5 text-slate-500" />
                                    <span>Berlaku per tanggal: <strong class="text-slate-800">{{ formatTanggalIndo(props.saldoAwal.tanggal) }}</strong></span>
                                </p>
                            </div>

                            <div class="bg-white/90 p-4 rounded-xl border border-emerald-100 text-xs text-slate-600 space-y-1.5 max-w-md">
                                <p class="font-bold text-slate-800">Catatan Saldo Awal:</p>
                                <p class="italic text-slate-600">&ldquo;{{ props.saldoAwal.keterangan || 'Saldo Awal SPPG' }}&rdquo;</p>
                                <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-3 text-[11px] text-slate-600 flex-wrap">
                                    <span v-if="props.saldoAwal.user_name">Dicatat oleh: <strong>{{ props.saldoAwal.user_name }}</strong></span>
                                    <span v-if="props.saldoAwal.updated_at">Diperbarui: {{ formatTanggalIndo(props.saldoAwal.updated_at) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-6 py-3.5 bg-emerald-50/50 border-t border-emerald-100 flex items-center gap-2 text-xs text-emerald-800">
                        <Info class="h-4 w-4 shrink-0 text-emerald-600" />
                        <span>Saldo awal ini dihitung sebagai saldo permulaan dalam Buku Kas Umum (BKU), Transaksi, dan Ringkasan Saldo Akhir SPPG.</span>
                    </div>
                </div>

                <!-- FORM TETAPKAN SALDO AWAL BARU -->
                <div
                    v-else
                    class="rounded-2xl border border-amber-200 bg-white overflow-hidden shadow-2xs"
                >
                    <div class="p-6 sm:p-8 bg-amber-50/40">
                        <div class="flex items-start gap-3.5 mb-5">
                            <div class="h-11 w-11 rounded-2xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm shadow-amber-500/30">
                                <Wallet class="h-5 w-5" />
                            </div>
                            <div>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300 mb-1.5">
                                    Belum Ditetapkan
                                </span>
                                <h2 class="text-lg font-extrabold text-slate-900">
                                    Tetapkan Saldo Awal Kas / Bank SPPG
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Masukkan modal kas tunai awal atau saldo rekening bank pertama saat operasional SPPG dimulai.
                                </p>
                            </div>
                        </div>

                        <!-- Peringatan Rekening Bank Wajib Diisi -->
                        <div
                            v-if="isRekeningMissing"
                            class="mb-5 p-4 rounded-xl bg-rose-50 border border-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                        >
                            <div class="flex items-start gap-2.5">
                                <AlertTriangle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                                <div class="text-xs text-rose-900">
                                    <p class="font-bold">Rekening Bank (VA) Belum Diisi</p>
                                    <p class="text-[11px] text-rose-800 mt-0.5">
                                        Saldo Awal hanya dapat diisi setelah data Rekening Bank (Virtual Account) SPPG dilengkapi.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="currentTab = 'rekening'; openAddModal();"
                                class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold whitespace-nowrap cursor-pointer shrink-0"
                            >
                                Isi Rekening Bank
                            </button>
                        </div>

                        <form @submit.prevent="openSaldoAwalConfirm" class="space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">
                                        Tanggal Saldo Awal <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="saldoAwalForm.tanggal"
                                        type="date"
                                        required
                                        :disabled="isRekeningMissing"
                                        class="w-full px-3 py-2.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed"
                                    />
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">
                                        Nominal Saldo Awal (Rp) <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        :value="saldoAwalForm.nominalDisplay"
                                        @input="onSaldoAwalNominalInput"
                                        type="text"
                                        inputmode="numeric"
                                        required
                                        :disabled="isRekeningMissing"
                                        placeholder="Rp 0"
                                        class="w-full px-3 py-2.5 bg-white border border-slate-300 rounded-xl text-sm font-black text-slate-900 focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed"
                                    />
                                    <p v-if="saldoAwalError" class="text-[11px] font-medium text-rose-600 mt-1">
                                        {{ saldoAwalError }}
                                    </p>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">
                                    Keterangan / Catatan Saldo Awal
                                </label>
                                <input
                                    v-model="saldoAwalForm.keterangan"
                                    type="text"
                                    :disabled="isRekeningMissing"
                                    placeholder="Contoh: Saldo Awal Modal Kas / Bank Operasional SPPG BGN"
                                    class="w-full px-3 py-2.5 bg-white border border-slate-300 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed"
                                />
                            </div>

                            <div class="flex items-center justify-end pt-2">
                                <button
                                    type="submit"
                                    :disabled="isRekeningMissing"
                                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white text-xs font-bold transition-all shadow-xs cursor-pointer"
                                >
                                    <Save class="h-4 w-4" />
                                    <span>Tetapkan Saldo Awal</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- PANDUAN & KETENTUAN SALDO AWAL -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-2">
                            <ShieldCheck class="h-4 w-4 text-primary" />
                            Ketentuan Saldo Awal SPPG
                        </h3>
                        <ul class="text-xs text-slate-600 space-y-1.5 list-disc pl-4">
                            <li>Saldo awal merupakan saldo kas induk sebelum adanya transaksi belanja atau dropping berkala.</li>
                            <li>Dapat diubah atau di-reset kapan saja jika ada penyesuaian modal awal atau koreksi pembukuan.</li>
                            <li>Pencatatan saldo awal otomatis terintegrasi ke seluruh laporan keuangan SPPG.</li>
                        </ul>
                    </div>

                    <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-2">
                            <Wallet class="h-4 w-4 text-emerald-600" />
                            Integrasi Kas &amp; Bank
                        </h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Setelah saldo awal ditetapkan, seluruh penerimaan dan pengeluaran operasional di menu <strong>Keuangan &gt; Transaksi</strong> akan secara otomatis mengkalkulasi saldo akhir kas/bank secara real-time.
                        </p>
                    </div>
                </div>
            </div>
            </div>
        </Deferred>

        <!-- Modal Form Tambah / Edit Rekening -->
        <Modal :show="showModal" @close="showModal = false" max-width="lg">
            <div class="p-6">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-primary/10 text-primary">
                            <CreditCard class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">
                                {{ isEditing ? "Ubah Data Rekening Bank" : "Tambah Rekening Bank Baru" }}
                            </h3>
                            <p class="text-xs text-slate-600">
                                Masukkan rincian bank dan Nomor Virtual Account (VA) resmi SPPG
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal rekening bank"
                        @click="showModal = false"
                        class="p-1.5 rounded-lg text-slate-600 hover:text-slate-800 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="space-y-4">
                    <div
                        v-if="rekeningErrors.limit"
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 flex items-start gap-2"
                    >
                        <AlertCircle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                        <span>{{ rekeningErrors.limit }}</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Jenis Bank <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.jenis_bank"
                                @change="clearRekeningError('jenis_bank')"
                                :class="[
                                    'w-full px-3 py-2 rounded-xl border text-xs font-semibold text-slate-800 focus:ring-2 bg-white cursor-pointer',
                                    rekeningErrors.jenis_bank
                                        ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                        : 'border-slate-300 focus:ring-primary/20 focus:border-primary',
                                ]"
                            >
                                <option value="" disabled>-- Pilih Bank --</option>
                                <option v-for="b in bankOptions" :key="b" :value="b">
                                    {{ b }}
                                </option>
                            </select>
                            <p v-if="rekeningErrors.jenis_bank" class="text-[11px] font-medium text-rose-600 mt-1">
                                {{ rekeningErrors.jenis_bank }}
                            </p>
                        </div>

                        <div v-if="form.jenis_bank === 'Lainnya'">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Nama Bank Lainnya <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.nama_bank_lainnya"
                                @input="clearRekeningError('nama_bank_lainnya')"
                                type="text"
                                placeholder="Ketik nama bank tanpa kata Bank..."
                                :class="[
                                    'w-full px-3 py-2 rounded-xl border text-xs font-semibold text-slate-800 focus:ring-2',
                                    rekeningErrors.nama_bank_lainnya
                                        ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                        : 'border-slate-300 focus:ring-primary/20 focus:border-primary',
                                ]"
                            />
                            <p v-if="rekeningErrors.nama_bank_lainnya" class="text-[11px] font-medium text-rose-600 mt-1">
                                {{ rekeningErrors.nama_bank_lainnya }}
                            </p>
                        </div>

                        <div :class="form.jenis_bank === 'Lainnya' ? 'sm:col-span-2' : ''">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Kantor Cabang (KCP) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.kantor_cabang"
                                @input="clearRekeningError('kantor_cabang')"
                                type="text"
                                placeholder="Contoh: KCP Kota / Kabupaten"
                                :class="[
                                    'w-full px-3 py-2 rounded-xl border text-xs font-semibold text-slate-800 focus:ring-2',
                                    rekeningErrors.kantor_cabang
                                        ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                        : 'border-slate-300 focus:ring-primary/20 focus:border-primary',
                                ]"
                            />
                            <p v-if="rekeningErrors.kantor_cabang" class="text-[11px] font-medium text-rose-600 mt-1">
                                {{ rekeningErrors.kantor_cabang }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Nama Rekening (Atas Nama) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            v-model="form.nama_rekening"
                            @input="clearRekeningError('nama_rekening')"
                            type="text"
                            placeholder="Contoh: NAMA UNIT SPPG"
                            :class="[
                                'w-full px-3 py-2 rounded-xl border text-xs font-bold text-slate-900 focus:ring-2 uppercase',
                                rekeningErrors.nama_rekening
                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 focus:ring-primary/20 focus:border-primary',
                            ]"
                        />
                        <p v-if="rekeningErrors.nama_rekening" class="text-[11px] font-medium text-rose-600 mt-1">
                            {{ rekeningErrors.nama_rekening }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Nomor Virtual Account (VA) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            :value="form.nomor_virtual_account"
                            @input="handleRekeningNumericInput('nomor_virtual_account', $event)"
                            type="text"
                            inputmode="numeric"
                            placeholder="Contoh: 9881234567890001"
                            :class="[
                                'w-full px-3 py-2 rounded-xl border text-xs font-black font-mono text-primary focus:ring-2',
                                rekeningErrors.nomor_virtual_account
                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 focus:ring-primary/20 focus:border-primary',
                            ]"
                        />
                        <p v-if="rekeningErrors.nomor_virtual_account" class="text-[11px] font-medium text-rose-600 mt-1">
                            {{ rekeningErrors.nomor_virtual_account }}
                        </p>
                    </div>

                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 flex items-center gap-2">
                        <Info class="h-3.5 w-3.5 text-primary shrink-0" />
                        <span>Setiap unit SPPG hanya menggunakan 1 Rekening Virtual Account (VA) resmi.</span>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showModal = false"
                            class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
                            <span>{{ isSubmitting ? "Menyimpan..." : isEditing ? "Simpan Perubahan" : "Tambah Rekening" }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Modal Hapus Rekening -->
        <Modal :show="showDeleteModal" @close="showDeleteModal = false" max-width="sm">
            <div class="p-5 text-center">
                <div class="h-12 w-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center mx-auto mb-3">
                    <Trash2 class="h-6 w-6" />
                </div>
                <h3 class="text-base font-extrabold text-slate-900 mb-1">Hapus Rekening Bank?</h3>
                <p class="text-xs text-slate-600 mb-4">
                    Apakah Anda yakin ingin menghapus rekening
                    <span class="font-bold text-slate-800">{{ itemToDelete?.jenis_bank === 'Lainnya' ? itemToDelete?.nama_bank_lainnya : itemToDelete?.jenis_bank }} - VA {{ itemToDelete?.nomor_virtual_account || itemToDelete?.nomor_rekening }}</span>?
                </p>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-center gap-2">
                    <button
                        type="button"
                        @click="showDeleteModal = false"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDelete"
                        :disabled="isDeleting"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isDeleting" class="w-3.5 h-3.5 animate-spin" />
                        <span>{{ isDeleting ? "Menghapus..." : "Ya, Hapus Rekening" }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Modal Konfirmasi Tetapkan Saldo Awal -->
        <Modal :show="showSaldoAwalConfirmModal" @close="showSaldoAwalConfirmModal = false" max-width="md">
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4">
                    <div class="h-10 w-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                        <CheckCircle2 class="h-6 w-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Konfirmasi Saldo Awal</h3>
                        <p class="text-xs text-slate-600">Pastikan nominal yang Anda masukkan sudah sesuai</p>
                    </div>
                </div>

                <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 mb-4 space-y-2 text-xs">
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Tanggal:</span>
                        <span class="font-bold text-slate-800 text-right">{{ formatTanggalIndo(saldoAwalForm.tanggal) }}</span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Nominal:</span>
                        <span class="text-base font-black text-emerald-700 text-right">{{ saldoAwalForm.nominalDisplay }}</span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Keterangan:</span>
                        <span class="font-medium text-slate-700 text-right min-w-0 break-words">{{ saldoAwalForm.keterangan }}</span>
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showSaldoAwalConfirmModal = false"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submitSaldoAwal"
                        :disabled="isSubmittingSaldoAwal"
                        class="w-full sm:w-auto px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                    >
                        {{ isSubmittingSaldoAwal ? "Menyimpan..." : "Ya, Tetapkan Saldo Awal" }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Modal Ubah Saldo Awal -->
        <Modal :show="showEditSaldoAwalModal" @close="showEditSaldoAwalModal = false" max-width="md">
            <div class="p-6">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-600">
                            <Edit3 class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">Ubah Saldo Awal</h3>
                            <p class="text-xs text-slate-600">Perbarui nominal atau rincian saldo awal kas / bank</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal ubah saldo awal"
                        @click="showEditSaldoAwalModal = false"
                        class="p-1 rounded-lg text-slate-600 hover:text-slate-800 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form @submit.prevent="submitUpdateSaldoAwal" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Tanggal Saldo Awal <span class="text-rose-500">*</span>
                        </label>
                        <input
                            v-model="editSaldoAwalForm.tanggal"
                            type="date"
                            required
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-primary/20 focus:border-primary"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Nominal Saldo Awal (Rp) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            :value="editSaldoAwalForm.nominalDisplay"
                            @input="onEditSaldoAwalNominalInput"
                            type="text"
                            inputmode="numeric"
                            required
                            placeholder="Rp 0"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm font-black text-slate-900 focus:ring-2 focus:ring-primary/20 focus:border-primary"
                        />
                        <p v-if="editSaldoAwalError" class="text-[11px] font-medium text-rose-600 mt-1">
                            {{ editSaldoAwalError }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Keterangan
                        </label>
                        <input
                            v-model="editSaldoAwalForm.keterangan"
                            type="text"
                            placeholder="Keterangan saldo awal kas / bank..."
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 focus:ring-2 focus:ring-primary/20 focus:border-primary"
                        />
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showEditSaldoAwalModal = false"
                            class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmittingEditSaldoAwal"
                            class="w-full sm:w-auto px-5 py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            {{ isSubmittingEditSaldoAwal ? "Menyimpan..." : "Simpan Perubahan" }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Modal Tarik / Reset Saldo Awal -->
        <Modal :show="showTarikSaldoAwalModal" @close="showTarikSaldoAwalModal = false" max-width="sm">
            <div class="p-5 text-center">
                <div class="h-12 w-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center mx-auto mb-3">
                    <RotateCcw class="h-6 w-6" />
                </div>
                <h3 class="text-base font-extrabold text-slate-900 mb-1">Tarik / Reset Saldo Awal?</h3>
                <p class="text-xs text-slate-600 mb-4">
                    Apakah Anda yakin ingin menarik / me-reset Saldo Awal sebesar
                    <strong class="text-slate-800">{{ formatRupiah(props.saldoAwal?.nominal) }}</strong>?
                    Data akan di-reset ke status belum ditetapkan.
                </p>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-center gap-2">
                    <button
                        type="button"
                        @click="showTarikSaldoAwalModal = false"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeTarikSaldoAwal"
                        :disabled="isSubmittingTarikSaldoAwal"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                    >
                        {{ isSubmittingTarikSaldoAwal ? "Menarik..." : "Ya, Tarik Saldo Awal" }}
                    </button>
                </div>
            </div>
        </Modal>

        <DataMasterExcelModal
            :show="isImportKasBankOpen"
            title="Import &amp; Sinkronisasi Kas &amp; Bank"
            subtitle="Unggah file Excel untuk menyinkronkan Rekening Bank (Sheet 1) sekaligus Saldo Awal (Sheet 2)."
            :template-url="route('kas-bank.template-excel')"
            :import-url="route('kas-bank.import-excel')"
            :notes="[
                'Sheet 1 (Rekening Bank): Nomor Rekening digunakan sebagai kunci pembaruan (Upsert).',
                'Sheet 2 (Saldo Awal): Opsional, jika diisi akan menetapkan/memperbarui Saldo Awal Unit SPPG.'
            ]"
            @close="isImportKasBankOpen = false"
        />
    </AppLayout>
</template>
