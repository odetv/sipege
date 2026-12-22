<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { Head, router, useForm, usePage } from "@inertiajs/vue3";
import Button from "@/Components/ui/Button.vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import CardFooter from "@/Components/ui/CardFooter.vue";
import {
    CreditCard,
    CheckCircle2,
    Clock,
    AlertCircle,
    Copy,
    Check,
    LogOut,
    ShieldCheck,
    Receipt,
    Crown,
    Star,
    Gift,
    Send,
    X,
    Upload,
    Image as ImageIcon,
    Trash2,
    Loader2,
} from "lucide-vue-next";
import {
    ASSET_MAX_IMAGE_BYTES,
    compressImageToMaxBytes,
    formatBytesReadable,
    isImageFile,
} from "@/Services/fileCompressionHelper";

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    daftar_paket: {
        type: Object,
        default: () => ({}),
    },
    invoice: {
        type: Object,
        required: true,
    },
    rekening: {
        type: Array,
        default: () => [],
    },
});

const selectedSiklus = ref(props.user.siklus_langganan === 'tahunan' ? 'tahunan' : 'bulanan');
const copiedIndex = ref(null);
const isSwitchingPaket = ref(false);
const isSubmittingFree = ref(false);
const showManualModal = ref(false);

const proofInputRef = ref(null);
const proofPreviewUrl = ref("");
const proofOriginalSize = ref(0);
const proofFinalSize = ref(0);
const isCompressingProof = ref(false);
const proofError = ref("");

const manualForm = useForm({
    bukti_transfer: null,
    catatan: "",
});

function clearProofFile() {
    if (proofPreviewUrl.value) {
        URL.revokeObjectURL(proofPreviewUrl.value);
        proofPreviewUrl.value = "";
    }
    manualForm.bukti_transfer = null;
    proofOriginalSize.value = 0;
    proofFinalSize.value = 0;
    proofError.value = "";
    if (proofInputRef.value) {
        proofInputRef.value.value = "";
    }
}

async function handleProofFileChange(event) {
    const files = event?.target?.files || event?.dataTransfer?.files;
    const rawFile = files?.[0];
    if (!rawFile) return;

    proofError.value = "";
    manualForm.clearErrors("bukti_transfer");

    if (!isImageFile(rawFile)) {
        proofError.value = "Harap unggah 1 file foto bukti transfer (JPG, PNG, atau WEBP).";
        if (proofInputRef.value) proofInputRef.value.value = "";
        return;
    }

    isCompressingProof.value = true;
    try {
        const result = await compressImageToMaxBytes(rawFile, ASSET_MAX_IMAGE_BYTES);
        if (proofPreviewUrl.value) {
            URL.revokeObjectURL(proofPreviewUrl.value);
        }
        manualForm.bukti_transfer = result.file;
        proofOriginalSize.value = result.originalSize;
        proofFinalSize.value = result.finalSize;
        proofPreviewUrl.value = URL.createObjectURL(result.file);
    } catch (err) {
        proofError.value = err?.message || "Gagal mengompresi foto bukti transfer ke maksimal 100 KB.";
        clearProofFile();
    } finally {
        isCompressingProof.value = false;
    }
}

function openManualModal() {
    if (props.user?.has_submitted_bukti) return;
    proofError.value = "";
    manualForm.clearErrors();
    showManualModal.value = true;
}

function closeManualModal() {
    if (manualForm.processing || isCompressingProof.value) return;
    showManualModal.value = false;
}

function handleEscape(e) {
    if (e.key !== "Escape") return;
    if (showManualModal.value) {
        e.preventDefault();
        closeManualModal();
    }
}

onMounted(() => document.addEventListener("keydown", handleEscape));
onUnmounted(() => {
    document.removeEventListener("keydown", handleEscape);
    if (proofPreviewUrl.value) {
        URL.revokeObjectURL(proofPreviewUrl.value);
    }
});

function copyToClipboard(text, index) {
    if (navigator?.clipboard?.writeText) {
        navigator.clipboard.writeText(text);
        copiedIndex.value = index;
        setTimeout(() => {
            copiedIndex.value = null;
        }, 2000);
    }
}

function formatRupiah(val) {
    const num = Number(val) || 0;
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(num);
}

function gantiSiklus(siklus) {
    selectedSiklus.value = siklus;
    if (props.user.paket_langganan !== 'free') {
        pilihPaket(props.user.paket_langganan, siklus);
    }
}

function pilihPaket(kodePaket, siklus = selectedSiklus.value) {
    if (kodePaket === 'free' && props.user.has_used_trial) return;
    if (props.user.paket_langganan === kodePaket && props.user.siklus_langganan === siklus) return;
    isSwitchingPaket.value = true;
    router.post(route("paket-langganan.update-paket"), {
        paket_langganan: kodePaket,
        siklus_langganan: kodePaket === 'free' ? '3_hari' : siklus,
    }, {
        preserveScroll: true,
        onFinish: () => {
            isSwitchingPaket.value = false;
        },
    });
}

function handleAjukanFree() {
    isSubmittingFree.value = true;
    router.post(route("paket-langganan.ajukan-free"), {}, {
        preserveScroll: true,
        onFinish: () => {
            isSubmittingFree.value = false;
        },
    });
}

function handleManualSubmit() {
    if (isCompressingProof.value) return;
    if (!manualForm.bukti_transfer) {
        proofError.value = "Foto bukti transfer wajib diunggah (1 foto, maks. 100 KB).";
        return;
    }

    manualForm.post(route("paket-langganan.konfirmasi"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showManualModal.value = false;
            manualForm.reset();
            clearProofFile();
        },
    });
}

function handleLogout() {
    router.post(route("logout"));
}
</script>

<template>
    <Head title="Pilihan Paket Langganan - SIPEGE" />

    <div class="min-h-screen bg-slate-50 pt-3 pb-8 sm:py-6 lg:py-8 px-3.5 sm:px-6 lg:px-8">
        <div class="max-w-5xl mx-auto space-y-3.5 sm:space-y-5">
            <!-- Header -->
            <header class="flex items-center justify-between gap-2.5 pb-2.5 sm:pb-3.5 border-b border-slate-200">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        width="38"
                        height="38"
                        class="h-9 w-9 sm:h-10 sm:w-10 object-contain shrink-0"
                    />
                    <span class="font-extrabold text-lg sm:text-xl tracking-tight text-slate-900">SIPEGE</span>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <div class="flex items-center gap-2.5 p-1 sm:py-1.5 sm:pl-2 sm:pr-4 rounded-full bg-white border border-slate-200 shadow-2xs">
                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-slate-900 text-white font-bold text-xs flex items-center justify-center shrink-0">
                            {{ (user.nama || 'U').charAt(0).toUpperCase() }}
                        </div>
                        <div class="text-left hidden sm:block">
                            <span class="text-xs font-bold text-slate-900 block leading-snug max-w-[160px] truncate">
                                {{ user.nama }}
                            </span>
                            <div class="flex items-center gap-1.5 mt-1">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold leading-none border"
                                    :class="user.is_expired ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-amber-50 border-amber-200 text-amber-900'"
                                >
                                    {{ user.is_expired ? 'Masa Aktif Habis' : (user.role === 'guest' ? 'Guest' : user.role) }}
                                </span>
                                <span class="text-[11px] text-slate-600 truncate max-w-[120px] leading-none">{{ user.email }}</span>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="handleLogout"
                        class="h-10 w-10 sm:h-11 sm:w-11 flex items-center justify-center rounded-full bg-white border border-slate-300 hover:border-rose-300 hover:bg-rose-50 text-slate-700 hover:text-rose-700 transition-colors cursor-pointer shrink-0 shadow-2xs"
                        title="Keluar dari akun"
                        aria-label="Keluar dari akun"
                    >
                        <LogOut class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>
            </header>

            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6">
                <div v-if="!user.is_expired" class="mb-4 pb-4 sm:mb-5 sm:pb-5 border-b border-slate-100">
                    <div class="grid grid-cols-3 gap-2 max-w-xl mx-auto relative">
                        <div class="absolute left-[16%] right-[16%] top-4 h-0.5 bg-slate-200 z-0"></div>
                        <div class="absolute left-[16%] w-[34%] top-4 h-0.5 bg-blue-600 z-0"></div>

                        <div class="relative z-10 flex flex-col items-center text-center">
                            <div class="w-8 h-8 rounded-lg bg-emerald-700 text-white flex items-center justify-center font-bold text-xs ring-4 ring-white">
                                <Check class="w-4 h-4 stroke-[3]" aria-hidden="true" />
                            </div>
                            <span class="text-[11px] sm:text-xs font-bold text-slate-900 mt-1.5 leading-tight">1. Buat Akun</span>
                            <span class="text-[10px] sm:text-[11px] text-emerald-700 font-semibold leading-tight">Selesai</span>
                        </div>

                        <div class="relative z-10 flex flex-col items-center text-center">
                            <div class="w-8 h-8 rounded-lg bg-blue-600 text-white ring-4 ring-blue-100 flex items-center justify-center font-bold text-xs">
                                2
                            </div>
                            <span class="text-[11px] sm:text-xs font-extrabold text-blue-700 mt-1.5 leading-tight">2. Langganan</span>
                            <span class="text-[10px] sm:text-[11px] text-amber-800 font-semibold leading-tight">Aktivasi Member</span>
                        </div>

                        <div class="relative z-10 flex flex-col items-center text-center">
                            <div class="w-8 h-8 rounded-lg bg-slate-100 border border-slate-300 text-slate-700 flex items-center justify-center font-bold text-xs ring-4 ring-white">
                                3
                            </div>
                            <span class="text-[11px] sm:text-xs font-medium text-slate-700 mt-1.5 leading-tight">3. Data SPPG</span>
                            <span class="text-[10px] sm:text-[11px] text-slate-600 leading-tight">Profil &amp; Unit</span>
                        </div>
                    </div>
                </div>

                <div>
                    <div
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] sm:text-xs font-semibold mb-2 border"
                        :class="user.is_expired ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-amber-50 border-amber-200 text-amber-900'"
                    >
                        <Clock class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>
                            {{
                                user.is_expired
                                    ? `Masa Aktif Berakhir (${user.tgl_berakhir_langganan || 'Segera Perpanjang'})`
                                    : 'Status: Akun Guest (Belum Aktif Member)'
                            }}
                        </span>
                    </div>
                    <h1 class="text-lg sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        {{ user.is_expired ? 'Perpanjang Paket Langganan SIPEGE' : 'Pilih Paket Langganan SIPEGE' }}
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-700 mt-1 max-w-2xl leading-relaxed">
                        Pilih paket langganan sesuai kebutuhan operasional unit SPPG Anda. Tersedia pilihan uji coba <strong>Free 3 Hari</strong> (bila disetujui admin) serta paket berbayar <strong>Bulanan</strong> maupun <strong>Tahunan</strong>.
                    </p>
                </div>
            </div>

            <div class="space-y-3.5 sm:space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">
                            Pilihan Paket Layanan
                        </h2>
                        <p class="text-xs text-slate-600">Pilih salah satu paket di bawah untuk menghitung rincian tagihan</p>
                    </div>

                    <div class="grid grid-cols-2 sm:inline-flex items-center p-1 rounded-xl bg-slate-200 border border-slate-300 w-full sm:w-auto">
                        <button
                            type="button"
                            @click="gantiSiklus('bulanan')"
                            :class="[
                                'px-3 py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer text-center',
                                selectedSiklus === 'bulanan'
                                    ? 'bg-white text-slate-900 shadow-2xs'
                                    : 'text-slate-700 hover:text-slate-900'
                            ]"
                        >
                            Tagihan Bulanan
                        </button>
                        <button
                            type="button"
                            @click="gantiSiklus('tahunan')"
                            :class="[
                                'px-3 py-2 rounded-lg text-xs font-bold transition-colors flex items-center justify-center gap-1.5 cursor-pointer',
                                selectedSiklus === 'tahunan'
                                    ? 'bg-white text-blue-700 shadow-2xs'
                                    : 'text-slate-700 hover:text-slate-900'
                            ]"
                        >
                            <span>Tahunan</span>
                            <span class="text-[10.5px] px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold whitespace-nowrap">Hemat 2 Bln</span>
                        </button>
                    </div>
                </div>

                <!-- Cards Grid: Free, Basic, Standart, Pro (Berdasarkan Konfigurasi Admin) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                    <button
                        v-if="daftar_paket.free?.is_active !== false"
                        type="button"
                        @click="pilihPaket('free')"
                        :disabled="user.has_used_trial"
                        :aria-pressed="user.paket_langganan === 'free'"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors flex flex-col justify-between text-left',
                            user.has_used_trial
                                ? 'border-slate-200 bg-slate-50/80 opacity-65 cursor-not-allowed'
                                : user.paket_langganan === 'free'
                                ? 'border-blue-600 bg-blue-50/30 cursor-pointer'
                                : 'border-slate-200 bg-white hover:border-slate-300 cursor-pointer'
                        ]"
                    >
                        <span v-if="user.has_used_trial" class="inline-block self-end px-2 py-0.5 rounded-md bg-slate-200 text-slate-700 text-[11px] font-bold mb-1">
                            Sudah Digunakan
                        </span>
                        <span v-else-if="user.paket_langganan === 'free'" class="inline-block self-end px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold mb-1">
                            Dipilih
                        </span>
                        <span v-else class="inline-block self-end px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold mb-1">
                            Trial
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">{{ (daftar_paket.free?.nama || 'Free').replace(/^Paket\s+/i, '') }}</span>
                                <Gift class="w-4 h-4 text-blue-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                {{ user.has_used_trial ? `Uji coba Free ${daftar_paket.free?.trial_days || 3} hari hanya berlaku 1 kali per akun.` : (daftar_paket.free?.keterangan || 'Uji coba gratis seluruh fitur operasional SPPG.') }}
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                Rp 0
                                <span class="text-xs font-semibold text-blue-800 block mt-0.5">
                                    {{ daftar_paket.free?.trial_days || 3 }} Hari (Sekali Pakai)
                                </span>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="user.has_used_trial ? 'text-slate-500 font-semibold' : user.paket_langganan === 'free' ? 'font-bold text-blue-700' : 'text-slate-600'">
                                {{ user.has_used_trial ? 'Trial Tidak Tersedia Lagi' : (user.paket_langganan === 'free' ? 'Paket Aktif' : 'Pilih Paket Free') }}
                            </span>
                            <Check v-if="!user.has_used_trial && user.paket_langganan === 'free'" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>

                    <button
                        v-if="daftar_paket.basic?.is_active !== false"
                        type="button"
                        @click="pilihPaket('basic')"
                        :aria-pressed="user.paket_langganan === 'basic'"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors cursor-pointer flex flex-col justify-between bg-white text-left',
                            user.paket_langganan === 'basic'
                                ? 'border-blue-600 bg-blue-50/30'
                                : 'border-slate-200 hover:border-slate-300'
                        ]"
                    >
                        <span v-if="user.paket_langganan === 'basic'" class="inline-block self-end px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold mb-1">
                            Dipilih
                        </span>
                        <span v-else-if="daftar_paket.basic?.is_popular" class="inline-block self-end px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold mb-1">
                            Rekomendasi
                        </span>
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">{{ (daftar_paket.basic?.nama || 'Basic').replace(/^Paket\s+/i, '') }}</span>
                                <CreditCard class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                {{ daftar_paket.basic?.keterangan || 'Akses Standar Operasional SPPG, Menu & Distribusi.' }}
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.basic?.harga_tahunan ?? 1000000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.basic?.harga_bulanan ?? 100000) }}
                                    <span class="text-xs font-normal text-slate-600">/ bulan</span>
                                </template>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="user.paket_langganan === 'basic' ? 'font-bold text-blue-700' : 'text-slate-600'">
                                {{ user.paket_langganan === 'basic' ? 'Paket Aktif' : 'Pilih Basic' }}
                            </span>
                            <Check v-if="user.paket_langganan === 'basic'" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>

                    <button
                        v-if="daftar_paket.standart?.is_active !== false"
                        type="button"
                        @click="pilihPaket('standart')"
                        :aria-pressed="user.paket_langganan === 'standart'"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors cursor-pointer flex flex-col justify-between bg-white text-left',
                            user.paket_langganan === 'standart'
                                ? 'border-blue-600 bg-blue-50/30'
                                : 'border-slate-200 hover:border-slate-300'
                        ]"
                    >
                        <span v-if="user.paket_langganan === 'standart'" class="inline-block self-end px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold mb-1">
                            Dipilih
                        </span>
                        <span v-else-if="daftar_paket.standart?.is_popular" class="inline-block self-end px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold mb-1">
                            Rekomendasi
                        </span>
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">{{ (daftar_paket.standart?.nama || 'Standar').replace(/^Paket\s+/i, '') }}</span>
                                <Star class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                {{ daftar_paket.standart?.keterangan || 'Akses Lengkap SPPG, Manajemen Petugas & KPM.' }}
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.standart?.harga_tahunan ?? 2000000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.standart?.harga_bulanan ?? 200000) }}
                                    <span class="text-xs font-normal text-slate-600">/ bulan</span>
                                </template>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="user.paket_langganan === 'standart' ? 'font-bold text-blue-700' : 'text-slate-600'">
                                {{ user.paket_langganan === 'standart' ? 'Paket Aktif' : 'Pilih Standar' }}
                            </span>
                            <Check v-if="user.paket_langganan === 'standart'" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>

                    <button
                        v-if="daftar_paket.pro?.is_active !== false"
                        type="button"
                        @click="pilihPaket('pro')"
                        :aria-pressed="user.paket_langganan === 'pro'"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors cursor-pointer flex flex-col justify-between bg-white text-left',
                            user.paket_langganan === 'pro'
                                ? 'border-blue-600 bg-blue-50/30'
                                : 'border-slate-200 hover:border-slate-300'
                        ]"
                    >
                        <span v-if="user.paket_langganan === 'pro'" class="inline-block self-end px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold mb-1">
                            Dipilih
                        </span>
                        <span v-else-if="daftar_paket.pro?.is_popular" class="inline-block self-end px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold mb-1">
                            Rekomendasi
                        </span>
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">{{ (daftar_paket.pro?.nama || 'Pro').replace(/^Paket\s+/i, '') }}</span>
                                <Crown class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                {{ daftar_paket.pro?.keterangan || 'Prioritas Penuh, Ekspor Dokumen Lengkap & Asisten Residu.' }}
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.pro?.harga_tahunan ?? 3500000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.pro?.harga_bulanan ?? 350000) }}
                                    <span class="text-xs font-normal text-slate-600">/ bulan</span>
                                </template>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="user.paket_langganan === 'pro' ? 'font-bold text-blue-700' : 'text-slate-600'">
                                {{ user.paket_langganan === 'pro' ? 'Paket Aktif' : 'Pilih Pro' }}
                            </span>
                            <Check v-if="user.paket_langganan === 'pro'" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                <div class="lg:col-span-7 space-y-4 sm:space-y-5">
                    <Card class="border-slate-200 overflow-hidden">
                        <div class="bg-slate-900 p-4 sm:p-5 text-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <div class="flex items-center gap-2">
                                    <Receipt class="w-4 h-4 sm:w-5 sm:h-5 text-blue-300 shrink-0" aria-hidden="true" />
                                    <span class="text-xs text-slate-200 font-bold">Rincian Paket Terpilih</span>
                                </div>
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 rounded-md text-[10.5px] sm:text-[11px] font-bold border',
                                        invoice.is_free
                                            ? 'bg-emerald-900/60 text-emerald-200 border-emerald-400/40'
                                            : 'bg-amber-900/60 text-amber-200 border-amber-400/40'
                                    ]"
                                >
                                    {{ invoice.is_free ? 'TRIAL 3 HARI (BILA DISETUJUI)' : 'MENUNGGU PEMBAYARAN' }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <span class="text-xs text-slate-300">{{ invoice.is_free ? 'Biaya Langganan:' : 'Total Tagihan:' }}</span>
                                    <h3 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                                        {{ formatRupiah(invoice.total) }}
                                    </h3>
                                </div>
                                <div class="sm:text-right">
                                    <span class="text-[11px] text-slate-300 block">Nomor Invoice</span>
                                    <span class="text-xs font-mono font-bold text-blue-200 break-all">{{ invoice.nomor }}</span>
                                </div>
                            </div>
                        </div>

                        <CardContent className="p-4 pt-5 sm:p-6 sm:pt-6 space-y-4 text-xs sm:text-sm">
                            <div class="grid grid-cols-2 gap-4 pb-4 border-b border-slate-100">
                                <div>
                                    <span class="text-slate-600 text-xs block">Tanggal Invoice:</span>
                                    <span class="font-semibold text-slate-900">{{ invoice.tanggal }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-600 text-xs block">Batas Waktu:</span>
                                    <span class="font-semibold text-rose-700">{{ invoice.jatuh_tempo }}</span>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <span class="text-xs font-bold text-slate-700 block">Item Layanan</span>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-bold text-slate-900">{{ invoice.item }}</p>
                                        <p class="text-xs text-slate-600 mt-0.5">Durasi Layanan: {{ invoice.periode }}</p>
                                        <p class="text-xs text-emerald-800 font-semibold mt-1 inline-flex items-center gap-1">
                                            <Check class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Mengaktifkan Akun Pengguna ke Role Member</span>
                                        </p>
                                    </div>
                                    <span class="font-extrabold text-slate-900 shrink-0">{{ formatRupiah(invoice.subtotal) }}</span>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 space-y-1.5">
                                <div class="flex justify-between text-slate-600 text-xs">
                                    <span>Subtotal Tagihan</span>
                                    <span>{{ formatRupiah(invoice.subtotal) }}</span>
                                </div>
                                <div class="flex justify-between text-slate-600 text-xs">
                                    <span>Pajak (PPN 0%)</span>
                                    <span>Rp 0</span>
                                </div>
                                <div class="flex justify-between font-black text-slate-900 text-base pt-2 border-t border-slate-200">
                                    <span>Total Yang Harus Dibayar</span>
                                    <span class="text-blue-700">{{ formatRupiah(invoice.total) }}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <div v-if="user.catatan_pembayaran || user.bukti_pembayaran_url" class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 space-y-2.5">
                        <div class="flex items-start gap-2.5">
                            <AlertCircle class="w-4 h-4 text-blue-700 shrink-0 mt-0.5" aria-hidden="true" />
                            <div>
                                <span class="font-bold block">Status Catatan / Konfirmasi Pembayaran:</span>
                                <p v-if="user.catatan_pembayaran" class="text-blue-800 mt-0.5">{{ user.catatan_pembayaran }}</p>
                            </div>
                        </div>
                        <div v-if="user.bukti_pembayaran_url" class="pt-1 pl-6 flex items-center gap-3">
                            <a
                                :href="user.bukti_pembayaran_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-2.5 p-1.5 rounded-xl bg-white border border-blue-200 hover:border-blue-400 transition-colors"
                            >
                                <img
                                    :src="user.bukti_pembayaran_url"
                                    alt="Bukti Transfer Terunggah"
                                    class="h-12 w-12 object-cover rounded-lg"
                                />
                                <span class="text-xs font-bold text-blue-800 pr-2">Bukti Transfer Terunggah</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-5 space-y-4 sm:space-y-5">
                    <Card v-if="invoice.is_free" class="border-blue-200 bg-blue-50/30">
                        <CardHeader class="pb-3 border-b border-blue-100">
                            <CardTitle class="text-base font-bold text-slate-900 flex items-center gap-2">
                                <Gift class="w-4 h-4 text-blue-700" aria-hidden="true" />
                                <span>Pengajuan Paket Free (Trial 3 Hari)</span>
                            </CardTitle>
                            <CardDescription class="text-xs text-slate-700">
                                Paket Free 3 Hari tidak dipungut biaya transfer, namun membutuhkan persetujuan oleh Administrator sebelum aktivasi role Member.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-4 pt-4 space-y-3">
                            <div class="p-3 rounded-xl bg-white border border-slate-200 text-xs text-slate-800 space-y-1.5">
                                <span class="font-bold block">Syarat Paket Free 3 Hari:</span>
                                <ul class="list-disc pl-4 space-y-1 text-xs text-slate-700">
                                    <li>Berlaku untuk 1 kali uji coba operasional per akun SPPG.</li>
                                    <li>Masa aktif 3 hari kalender setelah disetujui.</li>
                                    <li>Dapat ditingkatkan ke paket Basic, Standar, atau Pro kapan saja.</li>
                                </ul>
                            </div>
                        </CardContent>
                        <CardFooter className="p-4 pt-0 flex flex-col gap-2">
                            <Button
                                type="button"
                                @click="handleAjukanFree"
                                :disabled="isSubmittingFree"
                                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs py-2.5 rounded-xl flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <Send class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>{{ isSubmittingFree ? 'Mengirim Pengajuan...' : 'Ajukan Paket Free ke Admin' }}</span>
                            </Button>
                        </CardFooter>
                    </Card>

                    <Card v-else class="border-slate-200">
                        <CardHeader class="pb-3 border-b border-slate-100">
                            <CardTitle class="text-base font-bold text-slate-900 flex items-center gap-2">
                                <CreditCard class="w-4 h-4 text-blue-700" aria-hidden="true" />
                                <span>Rekening Tujuan Transfer</span>
                            </CardTitle>
                            <CardDescription class="text-xs text-slate-600">
                                Transfer tepat sesuai total tagihan ke rekening resmi BCA di bawah ini:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-4 pt-4 space-y-3">
                            <div
                                v-for="(bank, idx) in rekening"
                                :key="bank.bank"
                                class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white hover:border-blue-400 transition-colors"
                            >
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="text-xs font-extrabold px-2 py-0.5 rounded-md bg-slate-800 text-white">
                                        {{ bank.bank }}
                                    </span>
                                    <span class="text-xs text-slate-600 font-medium">Bank Transfer</span>
                                </div>

                                <div class="flex items-center justify-between mt-2">
                                    <div>
                                        <span class="text-xs text-slate-600 block">Nomor Rekening:</span>
                                        <span class="font-mono font-extrabold text-slate-900 text-sm tracking-wide">{{ bank.nomor }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        @click="copyToClipboard(bank.nomor.replace(/-/g, ''), idx)"
                                        class="inline-flex items-center gap-1 px-3 py-2 text-xs font-medium rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 transition-colors cursor-pointer"
                                    >
                                        <template v-if="copiedIndex === idx">
                                            <Check class="w-3.5 h-3.5 text-emerald-700" aria-hidden="true" />
                                            <span class="text-emerald-800 text-xs">Tersalin</span>
                                        </template>
                                        <template v-else>
                                            <Copy class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                                            <span class="text-xs">Salin</span>
                                        </template>
                                    </button>
                                </div>

                                <div class="mt-1.5 pt-1.5 border-t border-slate-200 text-xs text-slate-600">
                                    a.n. <strong class="text-slate-800">{{ bank.atas_nama }}</strong>
                                </div>
                            </div>
                        </CardContent>

                        <CardFooter className="pt-0 p-4 flex flex-col gap-2">
                            <button
                                v-if="!user.has_submitted_bukti"
                                type="button"
                                @click="openManualModal"
                                class="w-full min-h-[42px] py-2.5 px-4 text-xs font-bold text-slate-800 hover:text-blue-700 bg-slate-100 hover:bg-blue-50 border border-slate-300 rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <Upload class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Konfirmasi &amp; Upload Bukti Transfer</span>
                            </button>
                            <div
                                v-else
                                class="w-full py-2.5 px-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-semibold flex items-center justify-center gap-2 text-center"
                            >
                                <CheckCircle2 class="w-4 h-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                <span>Bukti transfer telah dikirim. Menunggu verifikasi Admin.</span>
                            </div>
                        </CardFooter>
                    </Card>

                    <div class="p-4 rounded-xl border border-slate-200 bg-white text-xs text-slate-700 flex items-center gap-3">
                        <ShieldCheck class="w-6 h-6 text-emerald-700 shrink-0" aria-hidden="true" />
                        <div>
                            <span class="font-bold text-slate-900 block">Aktivasi Otomatis Role Member</span>
                            <span>Setelah pembayaran terverifikasi valid atau disetujui, akun langsung naik ke status Member untuk pengisian data unit SPPG.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Manual -->
        <Teleport to="body">
            <div
                v-if="showManualModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="manual-pay-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                @click.self="closeManualModal"
            >
                <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 shadow-lg border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div>
                            <h4 id="manual-pay-title" class="font-bold text-slate-900 text-sm">Konfirmasi Pembayaran Manual</h4>
                            <p class="text-[11px] text-slate-500 mt-0.5">Wajib unggah 1 foto bukti transfer (kompres otomatis maks. 100 KB)</p>
                        </div>
                        <button
                            type="button"
                            @click="closeManualModal"
                            aria-label="Tutup dialog konfirmasi pembayaran"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center cursor-pointer shrink-0"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-slate-800">
                            Foto Bukti Transfer <span class="text-rose-600">*</span>
                            <span class="font-normal text-slate-500 ml-1">(Hanya 1 foto, JPG/PNG/WEBP)</span>
                        </label>

                        <input
                            ref="proofInputRef"
                            type="file"
                            accept="image/jpeg,image/jpg,image/png,image/webp"
                            class="hidden"
                            @change="handleProofFileChange"
                        />

                        <div
                            v-if="isCompressingProof"
                            class="p-6 rounded-xl border-2 border-dashed border-blue-300 bg-blue-50/50 text-center space-y-2"
                        >
                            <Loader2 class="w-6 h-6 text-blue-600 animate-spin mx-auto" aria-hidden="true" />
                            <p class="text-xs font-semibold text-blue-900">Mengompresi foto bukti transfer ke maksimal 100 KB...</p>
                        </div>

                        <div
                            v-else-if="proofPreviewUrl"
                            class="p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-2.5"
                        >
                            <div class="relative rounded-lg overflow-hidden bg-white border border-slate-200">
                                <img
                                    :src="proofPreviewUrl"
                                    alt="Preview Bukti Transfer"
                                    class="w-full max-h-52 object-contain mx-auto"
                                />
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                <div class="flex items-center gap-1.5 text-emerald-800 font-semibold">
                                    <CheckCircle2 class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                    <span>
                                        Siap dikirim: {{ formatBytesReadable(proofFinalSize) }}
                                        <span v-if="proofOriginalSize > proofFinalSize" class="text-slate-500 font-normal">
                                            (dari {{ formatBytesReadable(proofOriginalSize) }})
                                        </span>
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="proofInputRef?.click()"
                                        class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-50 font-semibold cursor-pointer"
                                    >
                                        Ganti Foto
                                    </button>
                                    <button
                                        type="button"
                                        @click="clearProofFile"
                                        aria-label="Hapus foto bukti transfer"
                                        class="p-1.5 rounded-lg bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 cursor-pointer"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <button
                            v-else
                            type="button"
                            @click="proofInputRef?.click()"
                            @dragover.prevent
                            @drop.prevent="handleProofFileChange"
                            class="w-full p-6 rounded-xl border-2 border-dashed border-slate-300 hover:border-blue-500 bg-slate-50 hover:bg-blue-50/40 transition-colors text-center space-y-2 cursor-pointer"
                        >
                            <div class="mx-auto w-10 h-10 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center">
                                <ImageIcon class="w-5 h-5" aria-hidden="true" />
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-800">Pilih atau Seret 1 Foto Bukti Transfer</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">Otomatis dikompres menjadi maksimal 100 KB</p>
                            </div>
                        </button>

                        <p v-if="proofError || manualForm.errors.bukti_transfer" class="text-xs font-semibold text-rose-600">
                            {{ proofError || manualForm.errors.bukti_transfer }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="catatan-transfer" class="block text-xs font-bold text-slate-800">
                            Catatan Tambahan <span class="font-normal text-slate-500">(Opsional)</span>
                        </label>
                        <textarea
                            id="catatan-transfer"
                            v-model="manualForm.catatan"
                            rows="2"
                            placeholder="Contoh: Transfer via BCA a.n. Nama Pengirim, Ref: 882910"
                            class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600"
                        ></textarea>
                        <p v-if="manualForm.errors.catatan" class="text-xs font-semibold text-rose-600">
                            {{ manualForm.errors.catatan }}
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <Button type="button" variant="outline" size="sm" @click="closeManualModal">Batal</Button>
                        <Button
                            type="button"
                            size="sm"
                            @click="handleManualSubmit"
                            :disabled="manualForm.processing || isCompressingProof || !manualForm.bukti_transfer"
                        >
                            {{ manualForm.processing ? 'Mengirim...' : 'Kirim Konfirmasi' }}
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
