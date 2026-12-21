<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { Head, router } from "@inertiajs/vue3";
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
} from "lucide-vue-next";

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
const isSimulating = ref(false);
const isSwitchingPaket = ref(false);
const isSubmittingFree = ref(false);
const showManualModal = ref(false);
const showSimulasiModal = ref(false);

const manualForm = useForm({
    catatan: "",
});

function handleEscape(e) {
    if (e.key !== "Escape") return;
    if (showManualModal.value) {
        e.preventDefault();
        showManualModal.value = false;
    } else if (showSimulasiModal.value) {
        e.preventDefault();
        showSimulasiModal.value = false;
    }
}

onMounted(() => document.addEventListener("keydown", handleEscape));
onUnmounted(() => document.removeEventListener("keydown", handleEscape));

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

function handleSimulasiBayar() {
    showSimulasiModal.value = true;
}

function confirmSimulasiBayar() {
    isSimulating.value = true;
    router.post(route("paket-langganan.simulasi"), {}, {
        onFinish: () => {
            isSimulating.value = false;
            showSimulasiModal.value = false;
        },
    });
}

function handleManualSubmit() {
    manualForm.post(route("paket-langganan.konfirmasi"), {
        onSuccess: () => {
            showManualModal.value = false;
        },
    });
}

function handleLogout() {
    router.post(route("logout"));
}
</script>

<template>
    <Head title="Pilihan Paket Langganan - SIPEGE" />

    <div class="min-h-screen bg-slate-50 py-8 px-4 sm:px-6 lg:px-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div class="flex items-center gap-3">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        width="40"
                        height="40"
                        class="h-10 w-10 object-contain"
                    />
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-extrabold text-xl tracking-tight text-slate-900">SIPEGE</span>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-blue-100 text-blue-800 border border-blue-200">Paket Langganan</span>
                        </div>
                        <p class="text-xs text-slate-600">Sistem Pengelolaan Satuan Pelayanan Pemenuhan Gizi</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <div class="h-11 flex items-center gap-2.5 px-3 rounded-xl bg-white border border-slate-200">
                        <div class="w-8 h-8 rounded-lg bg-slate-900 text-white font-bold text-xs flex items-center justify-center shrink-0">
                            {{ (user.nama || 'U').charAt(0).toUpperCase() }}
                        </div>
                        <div class="text-left hidden sm:block">
                            <span class="text-xs font-bold text-slate-900 block leading-tight max-w-[150px] truncate">
                                {{ user.nama }}
                            </span>
                            <div class="flex items-center gap-1.5 mt-0.5">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-900 text-[10px] font-semibold">
                                    Guest
                                </span>
                                <span class="text-[11px] text-slate-600 truncate max-w-[110px]">{{ user.email }}</span>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="handleLogout"
                        class="h-11 w-11 flex items-center justify-center rounded-xl bg-white border border-slate-300 hover:border-rose-300 hover:bg-rose-50 text-slate-700 hover:text-rose-700 transition-colors cursor-pointer shrink-0"
                        title="Keluar dari akun"
                        aria-label="Keluar dari akun"
                    >
                        <LogOut class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6">
                <div class="mb-6 pb-6 border-b border-slate-100">
                    <div class="flex items-center justify-between max-w-xl mx-auto relative">
                        <div class="absolute left-6 right-6 top-1/2 -translate-y-1/2 h-0.5 bg-slate-200 z-0"></div>
                        <div class="absolute left-6 w-1/2 top-1/2 -translate-y-1/2 h-0.5 bg-blue-600 z-0"></div>

                        <div class="relative z-10 flex flex-col items-center bg-white px-2">
                            <div class="w-9 h-9 rounded-lg bg-emerald-700 text-white flex items-center justify-center font-bold text-xs">
                                <Check class="w-4 h-4 stroke-[3]" aria-hidden="true" />
                            </div>
                            <span class="text-xs font-bold text-slate-900 mt-1.5">1. Buat Akun</span>
                            <span class="text-[11px] text-emerald-700 font-semibold">Guest (Selesai)</span>
                        </div>

                        <div class="relative z-10 flex flex-col items-center bg-white px-2">
                            <div class="w-9 h-9 rounded-lg bg-blue-600 text-white ring-4 ring-blue-100 flex items-center justify-center font-bold text-xs">
                                2
                            </div>
                            <span class="text-xs font-extrabold text-blue-700 mt-1.5">2. Pilih Langganan</span>
                            <span class="text-[11px] text-amber-800 font-semibold">Menuju Role Member</span>
                        </div>

                        <div class="relative z-10 flex flex-col items-center bg-white px-2">
                            <div class="w-9 h-9 rounded-lg bg-slate-100 border border-slate-300 text-slate-700 flex items-center justify-center font-bold text-xs">
                                3
                            </div>
                            <span class="text-xs font-medium text-slate-700 mt-1.5">3. Lengkapi Data</span>
                            <span class="text-[11px] text-slate-600">Profil &amp; Unit SPPG</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-50 border border-amber-200 text-amber-900 text-xs font-semibold mb-2">
                            <Clock class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Status: Akun Guest (Belum Aktif Member)</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                            Pilih Paket Langganan SIPEGE
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-700 mt-1 max-w-2xl leading-relaxed">
                            Pilih paket langganan sesuai kebutuhan operasional unit SPPG Anda. Tersedia pilihan uji coba <strong>Free 3 Hari</strong> (bila disetujui admin) serta paket berbayar <strong>Bulanan</strong> maupun <strong>Tahunan</strong>.
                        </p>
                    </div>

                    <div class="flex flex-col gap-2 shrink-0">
                        <Button
                            type="button"
                            @click="handleSimulasiBayar"
                            :disabled="isSimulating"
                            class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-4 py-2.5 rounded-xl text-xs flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <CheckCircle2 class="w-4 h-4" aria-hidden="true" />
                            <span>{{ isSimulating ? 'Memvalidasi...' : (user.paket_langganan === 'free' ? 'Simulasi Setujui Free (Mode Uji)' : 'Simulasi Pembayaran Valid (Mode Uji)') }}</span>
                        </Button>
                        <p class="text-xs text-slate-600 text-center md:text-right">
                            Opsi uji coba langsung ke status Member
                        </p>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <span>Pilihan Paket Layanan</span>
                        </h2>
                        <p class="text-xs text-slate-600">Pilih salah satu paket di bawah untuk menghitung rincian tagihan</p>
                    </div>

                    <div class="inline-flex items-center p-1 rounded-xl bg-slate-200 border border-slate-300 self-start sm:self-auto">
                        <button
                            type="button"
                            @click="gantiSiklus('bulanan')"
                            :class="[
                                'px-3 py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer',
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
                                'px-3 py-2 rounded-lg text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer',
                                selectedSiklus === 'tahunan'
                                    ? 'bg-white text-blue-700 shadow-2xs'
                                    : 'text-slate-700 hover:text-slate-900'
                            ]"
                        >
                            <span>Tagihan Tahunan</span>
                            <span class="text-[11px] px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold">Hemat 2 Bln</span>
                        </button>
                    </div>
                </div>

                <!-- 4 Cards Grid: Free, Basic, Standar, Pro -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <button
                        type="button"
                        @click="pilihPaket('free')"
                        :aria-pressed="user.paket_langganan === 'free'"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors cursor-pointer flex flex-col justify-between bg-white text-left',
                            user.paket_langganan === 'free'
                                ? 'border-blue-600 bg-blue-50/30'
                                : 'border-slate-200 hover:border-slate-300'
                        ]"
                    >
                        <span v-if="user.paket_langganan === 'free'" class="inline-block self-end px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold mb-1">
                            Dipilih
                        </span>
                        <span v-else class="inline-block self-end px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold mb-1">
                            Trial
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">Free</span>
                                <Gift class="w-4 h-4 text-blue-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                Uji coba gratis seluruh fitur operasional SPPG.
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                Rp 0
                                <span class="text-xs font-semibold text-blue-800 block mt-0.5">
                                    3 Hari (Bila Disetujui)
                                </span>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="user.paket_langganan === 'free' ? 'font-bold text-blue-700' : 'text-slate-600'">
                                {{ user.paket_langganan === 'free' ? 'Paket Aktif' : 'Pilih Paket Free' }}
                            </span>
                            <Check v-if="user.paket_langganan === 'free'" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>

                    <button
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
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">Basic</span>
                                <CreditCard class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                Akses Standar Operasional SPPG, Menu &amp; Distribusi.
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.basic?.harga_tahunan || 1000000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun (hemat Rp 200.000)</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.basic?.harga_bulanan || 100000) }}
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
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">Standar</span>
                                <Star class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                Akses Lengkap SPPG, Manajemen Petugas &amp; KPM.
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.standart?.harga_tahunan || 2000000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun (hemat Rp 400.000)</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.standart?.harga_bulanan || 200000) }}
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
                        <span v-else class="inline-block self-end px-2 py-0.5 text-[11px] font-bold mb-1 text-transparent select-none" aria-hidden="true">
                            -
                        </span>
                        <div class="w-full">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-extrabold text-slate-900 text-base">Pro</span>
                                <Crown class="w-4 h-4 text-slate-700" aria-hidden="true" />
                            </div>
                            <p class="text-xs text-slate-600 mb-3">
                                Prioritas Penuh, Ekspor Dokumen Lengkap &amp; Asisten Residu.
                            </p>
                            <div class="text-xl font-black text-slate-900">
                                <template v-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(daftar_paket.pro?.harga_tahunan || 3500000) }}
                                    <span class="text-xs font-normal text-slate-600 block">/ tahun (hemat Rp 700.000)</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(daftar_paket.pro?.harga_bulanan || 350000) }}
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

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div class="lg:col-span-7 space-y-6">
                    <Card class="border-slate-200 overflow-hidden">
                        <div class="bg-slate-900 p-5 text-white">
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center gap-2">
                                    <Receipt class="w-5 h-5 text-blue-300" aria-hidden="true" />
                                    <span class="text-xs text-slate-200 font-bold">Rincian Paket Terpilih</span>
                                </div>
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 rounded-md text-[11px] font-bold border',
                                        invoice.is_free
                                            ? 'bg-emerald-900/60 text-emerald-200 border-emerald-400/40'
                                            : 'bg-amber-900/60 text-amber-200 border-amber-400/40'
                                    ]"
                                >
                                    {{ invoice.is_free ? 'TRIAL 3 HARI (BILA DISETUJUI)' : 'MENUNGGU PEMBAYARAN' }}
                                </span>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <div>
                                    <span class="text-xs text-slate-300">{{ invoice.is_free ? 'Biaya Langganan:' : 'Total Tagihan:' }}</span>
                                    <h3 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                                        {{ formatRupiah(invoice.total) }}
                                    </h3>
                                </div>
                                <div class="text-right">
                                    <span class="text-[11px] text-slate-300 block">Nomor Invoice</span>
                                    <span class="text-xs font-mono font-bold text-blue-200">{{ invoice.nomor }}</span>
                                </div>
                            </div>
                        </div>

                        <CardContent class="p-5 sm:p-6 space-y-4 text-xs sm:text-sm">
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

                    <div v-if="user.catatan_pembayaran" class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 flex items-start gap-2.5">
                        <AlertCircle class="w-4 h-4 text-blue-700 shrink-0 mt-0.5" aria-hidden="true" />
                        <div>
                            <span class="font-bold block">Status Catatan / Pengajuan Anda:</span>
                            <p class="text-blue-800 mt-0.5">{{ user.catatan_pembayaran }}</p>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-5 space-y-6">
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
                        <CardContent class="p-4 space-y-3">
                            <div class="p-3 rounded-xl bg-white border border-slate-200 text-xs text-slate-800 space-y-1.5">
                                <span class="font-bold block">Syarat Paket Free 3 Hari:</span>
                                <ul class="list-disc pl-4 space-y-1 text-xs text-slate-700">
                                    <li>Berlaku untuk 1 kali uji coba operasional per akun SPPG.</li>
                                    <li>Masa aktif 3 hari kalender setelah disetujui.</li>
                                    <li>Dapat ditingkatkan ke paket Basic, Standar, atau Pro kapan saja.</li>
                                </ul>
                            </div>
                        </CardContent>
                        <CardFooter class="p-4 pt-0 flex flex-col gap-2">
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
                                Transfer tepat sesuai total tagihan ke salah satu rekening resmi di bawah ini:
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="p-4 space-y-3">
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

                        <CardFooter class="pt-0 p-4 flex flex-col gap-2">
                            <button
                                type="button"
                                @click="showManualModal = true"
                                class="w-full py-2.5 text-xs font-bold text-slate-800 hover:text-blue-700 bg-slate-100 hover:bg-blue-50 border border-slate-300 rounded-xl transition-colors flex items-center justify-center gap-1.5 cursor-pointer"
                            >
                                <span>Konfirmasi Bukti Transfer Manual</span>
                            </button>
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
                @click.self="showManualModal = false"
            >
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-lg border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <h4 id="manual-pay-title" class="font-bold text-slate-900 text-sm">Konfirmasi Pembayaran Manual</h4>
                        <button
                            type="button"
                            @click="showManualModal = false"
                            aria-label="Tutup dialog konfirmasi pembayaran"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center cursor-pointer"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <p class="text-xs text-slate-700">
                        Tuliskan nama bank pengirim, pemilik rekening pengirim, dan nomor referensi transaksi Anda:
                    </p>

                    <div>
                        <label for="catatan-transfer" class="sr-only">Catatan bukti transfer</label>
                        <textarea
                            id="catatan-transfer"
                            v-model="manualForm.catatan"
                            rows="3"
                            placeholder="Contoh: Transfer via BCA a.n. Nama Pengirim, Jam 14:30 WIB, Ref: 882910"
                            class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <Button type="button" variant="outline" size="sm" @click="showManualModal = false">Batal</Button>
                        <Button type="button" size="sm" @click="handleManualSubmit" :disabled="manualForm.processing">
                            Kirim Konfirmasi
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Simulasi Mode Uji -->
        <Teleport to="body">
            <div
                v-if="showSimulasiModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="simulasi-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                @click.self="showSimulasiModal = false"
            >
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-lg border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <h4 id="simulasi-modal-title" class="font-bold text-slate-900 text-sm">Konfirmasi Simulasi Mode Uji</h4>
                        <button
                            type="button"
                            @click="showSimulasiModal = false"
                            aria-label="Tutup dialog simulasi"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center cursor-pointer"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <p class="text-xs text-slate-700 leading-relaxed">
                        <template v-if="user.paket_langganan === 'free'">
                            Simulasikan persetujuan Paket Free 3 Hari oleh Admin sekarang? Akun akan beralih ke role Member dan Anda diarahkan ke pengisian profil Kepala SPPG &amp; Unit SPPG.
                        </template>
                        <template v-else>
                            Simulasikan pembayaran paket langganan sebagai LUNAS sekarang? Status akun akan beralih ke role Member dan Anda diarahkan ke pengisian profil Kepala SPPG &amp; Unit SPPG.
                        </template>
                    </p>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <Button type="button" variant="outline" size="sm" @click="showSimulasiModal = false">Batal</Button>
                        <Button type="button" size="sm" @click="confirmSimulasiBayar" :disabled="isSimulating">
                            {{ isSimulating ? 'Memproses...' : 'Ya, Jalankan Simulasi' }}
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
