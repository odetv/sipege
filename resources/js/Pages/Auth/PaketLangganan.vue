<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import AccountMenuDropdown from "@/Components/AccountMenuDropdown.vue";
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
    Calendar,
    ArrowLeft,
    AlertCircle,
    Copy,
    Check,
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
    package_features: {
        type: Object,
        default: () => ({}),
    },
    validity_previews: {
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

const paidCyclePreview = computed(() => {
    return props.validity_previews?.[selectedSiklus.value] || props.validity_previews?.bulanan || null;
});

const freeTrialPreview = computed(() => {
    return props.validity_previews?.["3_hari"] || null;
});

const activeMasaBerlaku = computed(() => {
    if (props.user?.paket_langganan === "free") {
        return freeTrialPreview.value || props.invoice?.masa_berlaku || null;
    }
    return paidCyclePreview.value || props.invoice?.masa_berlaku || null;
});

const packageMeta = [
    { kode: "free", fallbackNama: "Free", fallbackKeterangan: "Uji coba gratis seluruh fitur operasional SIPEGE.", icon: Gift, iconColor: "text-blue-700" },
    { kode: "basic", fallbackNama: "Basic", fallbackKeterangan: "Operasional inti SPPG, Data Master, Penerimaan, Gizi, Label & Laporan Umum.", icon: CreditCard, iconColor: "text-slate-700" },
    { kode: "standart", fallbackNama: "Standart", fallbackKeterangan: "Seluruh fitur Basic ditambah Keuangan, Laporan Petugas & PM, Aset Digital & Backup.", icon: Star, iconColor: "text-amber-600" },
    { kode: "pro", fallbackNama: "Pro", fallbackKeterangan: "Akses penuh seluruh modul termasuk Keamanan, Laporan Residu AI & Surat.", icon: Crown, iconColor: "text-indigo-700" },
];

const packageCards = computed(() => {
    return packageMeta
        .map((meta) => {
            const cfg = props.daftar_paket?.[meta.kode] || {};
            if (cfg.is_active === false) return null;

            const isFree = meta.kode === "free";
            // Saat perpanjangan paket aktif, paket uji coba Free Trial tidak ditawarkan
            if (isFree && props.user?.is_renewal) return null;

            const disabled = isFree && Boolean(props.user?.has_used_trial);
            const selected = props.user?.paket_langganan === meta.kode;
            const isCurrentActive = Boolean(props.user?.is_renewal && props.user?.active_paket_langganan === meta.kode);
            const featureData = props.package_features?.[meta.kode] || {
                included_count: 0,
                total_count: 0,
                included: [],
                excluded: [],
            };

            return {
                ...meta,
                cfg,
                nama: (cfg.nama || meta.fallbackNama).replace(/^Paket\s+/i, ""),
                keterangan: isFree && props.user?.has_used_trial
                    ? `Uji coba Free ${cfg.trial_days || 3} hari hanya berlaku 1 kali per akun.`
                    : (cfg.keterangan || meta.fallbackKeterangan),
                isFree,
                disabled,
                selected,
                isCurrentActive,
                preview: isFree ? freeTrialPreview.value : paidCyclePreview.value,
                features: featureData,
            };
        })
        .filter(Boolean);
});

const selectedCardSummary = computed(() => {
    return packageCards.value.find((card) => card.selected) || null;
});

const manualForm = useForm({
    bukti_transfer: null,
    catatan: "",
    paket_langganan: props.user?.paket_langganan || "basic",
    siklus_langganan: props.user?.siklus_langganan === "tahunan" ? "tahunan" : "bulanan",
});
const showManualModal = ref(false);

const proofInputRef = ref(null);
const proofPreviewUrl = ref("");
const proofOriginalSize = ref(0);
const proofFinalSize = ref(0);
const isCompressingProof = ref(false);
const proofError = ref("");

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

    manualForm.paket_langganan = props.user?.paket_langganan === "free" ? "basic" : (props.user?.paket_langganan || "basic");
    manualForm.siklus_langganan = selectedSiklus.value === "tahunan" ? "tahunan" : "bulanan";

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

const canAccessAppLinks = computed(() => Boolean(props.user?.is_renewal && !props.user?.is_expired));

const headerStatusBadge = computed(() => {
    if (props.user?.is_expired) {
        return { label: "Masa Aktif Habis", tone: "rose" };
    }
    if (props.user?.is_renewal) {
        return { label: "Perpanjangan", tone: "emerald" };
    }
    if (props.user?.has_submitted_bukti) {
        return { label: "Menunggu Verifikasi", tone: "amber" };
    }
    return null;
});
</script>

<template>
    <Head title="Pilihan Paket Langganan - SIPEGE" />

    <div class="min-h-screen bg-slate-50 pt-2 pb-8 sm:pt-3.5 sm:pb-8 lg:pt-4 lg:pb-10 px-3.5 sm:px-6 lg:px-8">
        <div class="w-full space-y-3 sm:space-y-4">
            <!-- Header -->
            <header class="relative z-30 flex items-center justify-between gap-2.5 pb-2.5 sm:pb-3 border-b border-slate-200">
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

                <AccountMenuDropdown
                    :user="user"
                    :show-profile-link="canAccessAppLinks"
                    :show-dashboard-link="canAccessAppLinks"
                    :hide-package-badge="Boolean(user.is_expired)"
                    :status-badge="headerStatusBadge"
                />
            </header>

            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6">
                <div v-if="!user.is_expired && !user.is_renewal" class="mb-4 pb-4 sm:mb-5 sm:pb-5 border-b border-slate-100">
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
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] sm:text-xs font-semibold border"
                            :class="
                                user.is_expired
                                    ? 'bg-rose-50 border-rose-200 text-rose-800'
                                    : user.is_renewal
                                        ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                        : 'bg-amber-50 border-amber-200 text-amber-900'
                            "
                        >
                            <Clock class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span>
                                {{
                                    user.is_expired
                                        ? `Masa Aktif Berakhir (${user.tgl_berakhir_langganan || 'Segera Perpanjang'})`
                                        : user.is_renewal
                                            ? `Perpanjangan Paket Aktif (Berlaku s.d. ${user.tgl_berakhir_langganan || '-'})`
                                            : 'Status: Akun Guest (Belum Aktif Member)'
                                }}
                            </span>
                        </div>
                        <Link
                            v-if="user.is_renewal"
                            :href="route('profile.index', undefined, false)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 transition-colors"
                        >
                            <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Kembali ke Profil</span>
                        </Link>
                    </div>
                    <h1 class="text-lg sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        {{ (user.is_expired || user.is_renewal) ? 'Perpanjang Paket Langganan SIPEGE' : 'Pilih Paket Langganan SIPEGE' }}
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-700 mt-1 max-w-3xl leading-relaxed">
                        <template v-if="user.is_renewal">
                            Paket aktif Anda saat ini: <strong>{{ user.active_paket_nama }}</strong> (berlaku hingga <strong>{{ user.tgl_berakhir_langganan || '-' }}</strong><span v-if="user.sisa_hari !== null">, sisa {{ user.sisa_hari }} hari</span>). Memilih paket di bawah menghitung tagihan perpanjangan yang otomatis ditambahkan setelah tanggal berakhir saat ini &mdash; paket aktif Anda tetap berjalan normal sebelum pembayaran disetujui.
                        </template>
                        <template v-else>
                            Pilih paket langganan sesuai kebutuhan operasional unit SPPG Anda. Tersedia pilihan uji coba <strong>Free {{ daftar_paket.free?.trial_days || 3 }} Hari</strong> (bila disetujui admin) serta paket berbayar <strong>Bulanan</strong> maupun <strong>Tahunan</strong>.
                        </template>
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

                <!-- Cards Grid: Free (awal/expired), Basic, Standart, Pro (Disinkronkan dengan Hak Akses) -->
                <div
                    :class="[
                        'grid grid-cols-1 gap-3.5 sm:gap-4 items-stretch',
                        user.is_renewal ? 'md:grid-cols-3' : 'md:grid-cols-2 xl:grid-cols-4',
                    ]"
                >
                    <button
                        v-for="card in packageCards"
                        :key="card.kode"
                        type="button"
                        @click="pilihPaket(card.kode)"
                        :disabled="card.disabled || user.has_submitted_bukti"
                        :aria-pressed="card.selected"
                        :class="[
                            'relative p-4 rounded-xl border-2 transition-colors flex flex-col justify-between text-left h-full',
                            card.disabled || (user.has_submitted_bukti && !card.selected)
                                ? 'border-slate-200 bg-slate-50/80 opacity-65 cursor-not-allowed'
                                : card.selected
                                ? 'border-blue-600 bg-blue-50/30 cursor-pointer'
                                : 'border-slate-200 bg-white hover:border-slate-300 cursor-pointer'
                        ]"
                    >
                        <div class="w-full flex flex-col flex-1">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <component :is="card.icon" :class="['w-4 h-4 shrink-0', card.iconColor]" aria-hidden="true" />
                                    <span class="font-extrabold text-slate-900 text-base truncate">{{ card.nama }}</span>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span v-if="card.isCurrentActive" class="inline-block px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10.5px] font-bold">
                                        Saat Ini
                                    </span>
                                    <span v-if="card.disabled" class="inline-block px-2 py-0.5 rounded-md bg-slate-200 text-slate-700 text-[11px] font-bold">
                                        Sudah Digunakan
                                    </span>
                                    <span v-else-if="card.selected" class="inline-block px-2 py-0.5 rounded-md bg-blue-600 text-white text-[11px] font-bold">
                                        Dipilih
                                    </span>
                                    <span v-else-if="card.isFree" class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold">
                                        Trial
                                    </span>
                                    <span v-else-if="card.cfg?.is_popular" class="inline-block px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold">
                                        Rekomendasi
                                    </span>
                                </div>
                            </div>

                            <p class="text-xs text-slate-600 mb-3 leading-relaxed">
                                {{ card.keterangan }}
                            </p>

                            <div class="text-xl font-black text-slate-900">
                                <template v-if="card.isFree">
                                    Rp 0
                                    <span class="text-xs font-semibold text-blue-800 block mt-0.5">
                                        {{ card.cfg?.trial_days || 3 }} Hari (Sekali Pakai)
                                    </span>
                                </template>
                                <template v-else-if="selectedSiklus === 'tahunan'">
                                    {{ formatRupiah(card.cfg?.harga_tahunan ?? 0) }}
                                    <span class="text-xs font-normal text-slate-600">/ tahun</span>
                                </template>
                                <template v-else>
                                    {{ formatRupiah(card.cfg?.harga_bulanan ?? 0) }}
                                    <span class="text-xs font-normal text-slate-600">/ bulan</span>
                                </template>
                            </div>

                            <div class="mt-2.5 p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-700 space-y-1">
                                <span class="font-semibold text-slate-900 flex items-center gap-1">
                                    <Calendar class="w-3 h-3 text-blue-700 shrink-0" aria-hidden="true" />
                                    <span>{{ card.preview?.durasi_label || (card.isFree ? `${card.cfg?.trial_days || 3} Hari Kalender` : (selectedSiklus === 'tahunan' ? '1 Tahun (12 Bulan)' : '1 Bulan')) }}</span>
                                </span>
                                <template v-if="!card.isFree && card.preview?.is_akumulasi">
                                    <span class="block text-[10.5px] text-slate-600">
                                        Dihitung dari: <strong class="text-slate-800">{{ card.preview.estimasi_mulai_waktu }}</strong>
                                    </span>
                                    <span class="block text-[10.5px] font-semibold text-blue-800">
                                        Berlaku baru s.d.: {{ card.preview.estimasi_berakhir_waktu }}
                                    </span>
                                </template>
                                <span v-else class="block text-[10.5px] text-slate-600">
                                    Estimasi s.d. {{ card.preview?.estimasi_berakhir || '-' }}
                                </span>
                            </div>

                            <!-- Matriks Fitur Didapat & Tidak Didapat -->
                            <div class="mt-3.5 pt-3 border-t border-slate-100 space-y-2.5 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wide text-slate-700">Fitur Didapat</span>
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold tabular-nums">
                                        {{ card.features.included_count }}/{{ card.features.total_count }} Fitur
                                    </span>
                                </div>

                                <ul class="space-y-1.5">
                                    <li
                                        v-for="item in card.features.included"
                                        :key="`${card.kode}-inc-${item.key}`"
                                        class="flex items-start gap-1.5 text-[11.5px] text-slate-800 leading-snug"
                                    >
                                        <Check class="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5 stroke-[2.5]" aria-hidden="true" />
                                        <span>{{ item.label }}</span>
                                    </li>
                                </ul>

                                <div v-if="card.features.excluded?.length > 0" class="pt-2 border-t border-dashed border-slate-200 space-y-1.5">
                                    <span class="block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">
                                        Tidak Termasuk ({{ card.features.excluded.length }})
                                    </span>
                                    <ul class="space-y-1">
                                        <li
                                            v-for="item in card.features.excluded"
                                            :key="`${card.kode}-exc-${item.key}`"
                                            class="flex items-start gap-1.5 text-[11px] text-slate-500 leading-snug"
                                        >
                                            <X class="w-3.5 h-3.5 text-rose-500 shrink-0 mt-0.5" aria-hidden="true" />
                                            <span>{{ item.label }}</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs w-full">
                            <span :class="card.disabled ? 'text-slate-500 font-semibold' : card.selected ? 'font-bold text-blue-700' : 'text-slate-700 font-medium'">
                                {{
                                    card.disabled
                                        ? 'Trial Tidak Tersedia Lagi'
                                        : card.selected
                                          ? (user.is_renewal ? 'Dipilih untuk Perpanjangan' : 'Paket Dipilih')
                                          : (user.is_renewal ? `Perpanjang ke ${card.nama}` : `Pilih ${card.nama}`)
                                }}
                            </span>
                            <Check v-if="!card.disabled && card.selected" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                        </div>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5 items-stretch">
                <div class="lg:col-span-7 flex flex-col gap-4 sm:gap-5">
                    <Card class="border-slate-200 overflow-hidden flex-1 flex flex-col">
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
                                            : user.has_submitted_bukti
                                              ? 'bg-blue-900/60 text-blue-200 border-blue-400/40'
                                              : 'bg-amber-900/60 text-amber-200 border-amber-400/40'
                                    ]"
                                >
                                    {{
                                        invoice.is_free
                                            ? 'TRIAL 3 HARI (BILA DISETUJUI)'
                                            : user.has_submitted_bukti
                                              ? 'MENUNGGU VERIFIKASI ADMIN'
                                              : user.is_renewal
                                                ? 'TAGIHAN PERPANJANGAN'
                                                : 'MENUNGGU PEMBAYARAN'
                                    }}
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

                        <CardContent className="p-4 pt-5 sm:p-6 sm:pt-6 space-y-4 text-xs sm:text-sm flex-1 flex flex-col justify-between">
                            <div class="space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pb-4 border-b border-slate-100">
                                <div>
                                    <span class="text-slate-600 text-xs block">Tanggal Invoice:</span>
                                    <span class="font-semibold text-slate-900">{{ invoice.tanggal }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-600 text-xs block">Batas Waktu:</span>
                                    <span class="font-semibold text-rose-700">{{ invoice.jatuh_tempo }}</span>
                                </div>
                            </div>

                            <div v-if="user.is_renewal" class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="text-[11px] font-semibold text-emerald-800 block">Langganan Aktif Saat Ini</span>
                                    <span class="font-bold text-slate-900">
                                        {{ user.active_paket_nama }} ({{ user.active_siklus_langganan === 'tahunan' ? 'Tahunan' : 'Bulanan' }})
                                    </span>
                                </div>
                                <div class="sm:text-right">
                                    <span class="text-[11px] text-emerald-800 block">Berlaku Hingga</span>
                                    <span class="font-bold text-emerald-900">{{ user.tgl_berakhir_langganan || '-' }}</span>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <span class="text-xs font-bold text-slate-700 block">Item Layanan</span>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-bold text-slate-900">{{ invoice.item }}</p>
                                        <p class="text-xs text-slate-600 mt-0.5">Tambahan Durasi: {{ activeMasaBerlaku?.durasi_label || invoice.periode }}</p>
                                        <p class="text-xs text-emerald-800 font-semibold mt-1 inline-flex items-center gap-1">
                                            <Check class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>{{ (user.is_expired || user.is_renewal) ? 'Memperpanjang Masa Aktif Langganan Unit SPPG' : 'Mengaktifkan Akun Pengguna ke Role Member' }}</span>
                                        </p>
                                    </div>
                                    <span class="font-extrabold text-slate-900 shrink-0">{{ formatRupiah(invoice.subtotal) }}</span>
                                </div>
                            </div>

                            <div v-if="activeMasaBerlaku" class="p-3.5 rounded-xl bg-blue-50/60 border border-blue-200 space-y-2.5">
                                <div class="flex items-center gap-1.5 text-xs font-bold text-slate-900">
                                    <Calendar class="w-4 h-4 text-blue-700 shrink-0" aria-hidden="true" />
                                    <span>Rincian Masa Berlaku Paket Dipilih</span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                                    <div class="p-2.5 rounded-lg bg-white border border-blue-100">
                                        <span class="text-[11px] text-slate-500 block">Durasi Paket</span>
                                        <span class="font-bold text-slate-900">{{ activeMasaBerlaku.durasi_label }}</span>
                                    </div>
                                    <div class="p-2.5 rounded-lg bg-white border border-blue-100">
                                        <span class="text-[11px] text-slate-500 block">Mulai Berlaku</span>
                                        <span class="font-bold text-slate-900">{{ activeMasaBerlaku.estimasi_mulai }}</span>
                                        <span class="block text-[10px] text-slate-500 mt-0.5">
                                            {{ activeMasaBerlaku.is_akumulasi ? 'Setelah masa aktif saat ini' : 'Sejak disetujui Admin' }}
                                        </span>
                                    </div>
                                    <div class="p-2.5 rounded-lg bg-white border border-blue-100">
                                        <span class="text-[11px] text-slate-500 block">Estimasi Berakhir</span>
                                        <span class="font-bold text-blue-800">{{ activeMasaBerlaku.estimasi_berakhir_waktu || activeMasaBerlaku.estimasi_berakhir }}</span>
                                    </div>
                                </div>
                                <p class="text-[11px] text-slate-700 leading-relaxed">
                                    {{ activeMasaBerlaku.ringkasan }}
                                </p>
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

                <div class="lg:col-span-5 flex flex-col gap-4 sm:gap-5">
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

                    <div class="flex-1 flex flex-col justify-between gap-4 p-4 sm:p-5 rounded-xl border border-slate-200 bg-white text-xs text-slate-700">
                        <div class="space-y-4">
                            <div class="flex items-start gap-3">
                                <div class="h-9 w-9 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0">
                                    <ShieldCheck class="w-5 h-5" aria-hidden="true" />
                                </div>
                                <div>
                                    <span class="font-bold text-slate-900 text-sm block">
                                        {{
                                            user.is_renewal
                                                ? 'Perpanjangan Otomatis Masa Aktif'
                                                : user.is_expired
                                                  ? 'Pemulihan Otomatis Akses Unit SPPG'
                                                  : 'Aktivasi Otomatis Role Member'
                                        }}
                                    </span>
                                    <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">
                                        {{
                                            user.is_renewal
                                                ? 'Setelah pembayaran diverifikasi Administrator, masa aktif paket baru langsung ditambahkan pada tanggal berakhir langganan Anda saat ini.'
                                                : user.is_expired
                                                  ? 'Setelah pembayaran diverifikasi Administrator, akses seluruh anggota dan operasional unit SPPG otomatis aktif kembali.'
                                                  : 'Setelah pembayaran terverifikasi valid atau disetujui, akun langsung naik ke status Member untuk pengisian data unit SPPG.'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="pt-3.5 border-t border-slate-100 space-y-2.5">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 block">
                                    Alur Proses {{ invoice.is_free ? 'Pengajuan Trial' : 'Pembayaran & Verifikasi' }}
                                </span>

                                <ol class="space-y-2.5">
                                    <li class="flex items-start gap-2.5">
                                        <span class="h-5 w-5 rounded-full bg-blue-50 border border-blue-200 text-blue-700 font-bold text-[11px] flex items-center justify-center shrink-0 mt-0.5">1</span>
                                        <div>
                                            <span class="font-semibold text-slate-900 block">
                                                {{ invoice.is_free ? 'Ajukan Permohonan Free Trial' : `Transfer Tepat Sejumlah ${formatRupiah(invoice.total)}` }}
                                            </span>
                                            <span class="text-[11px] text-slate-600">
                                                {{ invoice.is_free ? 'Klik tombol Ajukan Paket Free ke Admin di atas tanpa biaya transfer.' : 'Gunakan nomor rekening resmi tujuan di atas agar nominal cocok dengan invoice.' }}
                                            </span>
                                        </div>
                                    </li>
                                    <li class="flex items-start gap-2.5">
                                        <span class="h-5 w-5 rounded-full bg-blue-50 border border-blue-200 text-blue-700 font-bold text-[11px] flex items-center justify-center shrink-0 mt-0.5">2</span>
                                        <div>
                                            <span class="font-semibold text-slate-900 block">
                                                {{ invoice.is_free ? 'Pemeriksaan Kelayakan Akun' : 'Unggah Foto Bukti Transfer' }}
                                            </span>
                                            <span class="text-[11px] text-slate-600">
                                                {{ invoice.is_free ? 'Administrator meninjau pengajuan uji coba operasional unit SPPG Anda.' : 'Unggah 1 foto struk/bukti transfer (JPG/PNG/WEBP, otomatis dikompres maks. 100 KB).' }}
                                            </span>
                                        </div>
                                    </li>
                                    <li class="flex items-start gap-2.5">
                                        <span class="h-5 w-5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold text-[11px] flex items-center justify-center shrink-0 mt-0.5">3</span>
                                        <div>
                                            <span class="font-semibold text-slate-900 block">Verifikasi Admin &amp; Aktivasi Paket</span>
                                            <span class="text-[11px] text-slate-600">
                                                {{ user.is_renewal ? 'Masa berlaku diperpanjang tanpa mengganggu operasional yang sedang berjalan.' : 'Akses dashboard & fitur sesuai paket langsung terbuka otomatis setelah disetujui.' }}
                                            </span>
                                        </div>
                                    </li>
                                </ol>
                            </div>
                        </div>

                        <div
                            v-if="selectedCardSummary"
                            class="p-3 rounded-xl bg-slate-50 border border-slate-200/90 flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <span class="text-[10.5px] font-semibold text-slate-500 block">Ringkasan Pilihan Aktif</span>
                                <span class="font-bold text-slate-900 block truncate">
                                    Paket {{ selectedCardSummary.nama }} &bull; {{ activeMasaBerlaku?.durasi_label || invoice.periode }}
                                </span>
                            </div>
                            <span class="px-2 py-1 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold whitespace-nowrap shrink-0">
                                {{ selectedCardSummary.features?.included_count || 0 }}/{{ selectedCardSummary.features?.total_count || 0 }} Fitur
                            </span>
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

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                        <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" @click="closeManualModal">Batal</Button>
                        <Button
                            type="button"
                            size="sm"
                            className="w-full sm:w-auto"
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
