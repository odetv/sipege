<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import {
    CreditCard,
    Check,
    CheckCircle2,
    Clock,
    Crown,
    Gift,
    Landmark,
    Plus,
    RotateCcw,
    Save,
    Sparkles,
    Star,
    Trash2,
    Users,
    AlertCircle,
    ExternalLink,
    X,
    Download,
    Upload,
    Loader2,
} from "lucide-vue-next";

const props = defineProps({
    config: {
        type: Object,
        default: () => ({ pakets: {}, rekening: [], updated_at: null }),
    },
    defaults: {
        type: Object,
        default: () => ({ pakets: {}, rekening: [] }),
    },
    packageStats: {
        type: Object,
        default: () => ({}),
    },
    summaryStats: {
        type: Object,
        default: () => ({}),
    },
});

const packageOrder = ["free", "basic", "standart", "pro"];

function clonePakets(src) {
    const out = {};
    for (const kode of packageOrder) {
        const p = src?.[kode] || {};
        out[kode] = {
            kode,
            nama: p.nama || `Paket ${kode.charAt(0).toUpperCase() + kode.slice(1)}`,
            badge: p.badge || "",
            is_free: kode === "free",
            is_active: p.is_active !== false,
            is_popular: kode === "free" ? false : Boolean(p.is_popular),
            trial_days: kode === "free" ? Number(p.trial_days || 3) : 0,
            harga_bulanan: kode === "free" ? 0 : Number(p.harga_bulanan || 0),
            harga_tahunan: kode === "free" ? 0 : Number(p.harga_tahunan || 0),
            keterangan: p.keterangan || "",
            fitur: Array.isArray(p.fitur) && p.fitur.length > 0 ? [...p.fitur] : [""],
        };
    }
    return out;
}

function cloneRekening(list) {
    if (!Array.isArray(list) || list.length === 0) {
        return [
            {
                bank: "BCA",
                nomor: "8270958258",
                atas_nama: "I Gede Gelgel Abdiutama",
                is_active: true,
            },
        ];
    }
    return list.map((r) => ({
        bank: r.bank || "",
        nomor: r.nomor || "",
        atas_nama: r.atas_nama || "",
        is_active: r.is_active !== false,
    }));
}

const form = useForm({
    pakets: clonePakets(props.config?.pakets || props.defaults?.pakets),
    rekening: cloneRekening(props.config?.rekening || props.defaults?.rekening),
});

const showResetModal = ref(false);
const isResetting = ref(false);

// Import JSON Config Modal States
const isImportModalOpen = ref(false);
const importFileInputRef = ref(null);
const importPreview = ref(null);
const importParseError = ref("");
const importForm = useForm({
    file: null,
});

function openImportModal() {
    importPreview.value = null;
    importParseError.value = "";
    importForm.reset();
    importForm.clearErrors();
    isImportModalOpen.value = true;
}

function closeImportModal() {
    if (importForm.processing) return;
    isImportModalOpen.value = false;
}

function handleImportFileChange(e) {
    const file = e.target?.files?.[0] || null;
    importPreview.value = null;
    importParseError.value = "";
    importForm.clearErrors();

    if (!file) {
        importForm.file = null;
        return;
    }

    importForm.file = file;
    const reader = new FileReader();
    reader.onload = () => {
        try {
            const parsed = JSON.parse(String(reader.result || "{}"));
            const sections = [];
            if (parsed?.pakets && typeof parsed.pakets === "object") {
                const keys = ["free", "basic", "standart", "pro"].filter((k) => Boolean(parsed.pakets[k]));
                if (keys.length > 0) {
                    sections.push(`Daftar Paket (${keys.map((k) => parsed.pakets[k]?.nama || k).join(", ")})`);
                }
            }
            if (Array.isArray(parsed?.rekening) && parsed.rekening.length > 0) {
                sections.push(`Rekening Tujuan (${parsed.rekening.length} rekening)`);
            }
            if (sections.length === 0) {
                importParseError.value = "File JSON tidak memuat bagian konfigurasi pakets atau rekening SIPEGE.";
                return;
            }
            importPreview.value = {
                fileName: file.name,
                exportedAt: parsed?.meta?.exported_at || "",
                sections,
            };
        } catch {
            importParseError.value = "Format file bukan JSON yang valid.";
        }
    };
    reader.readAsText(file);
}

function submitImportConfig() {
    if (!importForm.file || importParseError.value) return;
    importForm.post(route("admin.pengaturan.paket-langganan.import"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (page) => {
            const updated = page?.props?.config;
            if (updated) {
                const freshPakets = clonePakets(updated.pakets);
                const freshRek = cloneRekening(updated.rekening);
                form.defaults({ pakets: freshPakets, rekening: freshRek });
                form.reset();
            }
            isImportModalOpen.value = false;
            importForm.reset();
            importPreview.value = null;
        },
    });
}

const activePaidCount = computed(() => {
    return ["basic", "standart", "pro"].filter((k) => Boolean(form.pakets[k]?.is_active)).length;
});

const hasUnsavedChanges = computed(() => form.isDirty);

function formatRupiah(val) {
    const num = Number(val) || 0;
    return "Rp " + num.toLocaleString("id-ID");
}

function formatCompactBadge(kode) {
    const p = form.pakets[kode];
    if (!p) return "";
    if (kode === "free") {
        const days = Math.max(1, Number(p.trial_days || 3));
        return `Trial ${days} Hari`;
    }
    const val = Number(p.harga_bulanan || 0);
    if (val <= 0) return "Gratis";
    if (val >= 1000000) {
        const jt = (val / 1000000).toFixed(1).replace(/\.0$/, "").replace(".", ",");
        return `${jt}jt / bln`;
    }
    if (val >= 1000) {
        const rb = (val / 1000).toFixed(1).replace(/\.0$/, "").replace(".", ",");
        return `${rb}rb / bln`;
    }
    return `Rp ${val.toLocaleString("id-ID")} / bln`;
}

function autoFillBadge(kode) {
    if (!form.pakets[kode]) return;
    form.pakets[kode].badge = formatCompactBadge(kode);
}

function setTenMonthsYearly(kode) {
    const p = form.pakets[kode];
    if (!p || kode === "free") return;
    p.harga_tahunan = Math.max(0, Number(p.harga_bulanan || 0) * 10);
}

function yearlySavingsInfo(kode) {
    const p = form.pakets[kode];
    if (!p || kode === "free") return null;
    const monthly12 = Number(p.harga_bulanan || 0) * 12;
    const yearly = Number(p.harga_tahunan || 0);
    const diff = monthly12 - yearly;
    if (monthly12 <= 0) return null;
    if (diff > 0) {
        return {
            tone: "emerald",
            text: `Hemat ${formatRupiah(diff)} dibanding bayar bulanan 12x`,
        };
    }
    if (diff === 0) {
        return {
            tone: "slate",
            text: "Tarif tahunan sama dengan 12x tarif bulanan",
        };
    }
    return {
        tone: "amber",
        text: `Lebih tinggi ${formatRupiah(Math.abs(diff))} dari 12x tarif bulanan`,
    };
}

function togglePackageActive(kode) {
    const p = form.pakets[kode];
    if (!p) return;
    if (kode !== "free" && p.is_active && activePaidCount.value <= 1) {
        return;
    }
    p.is_active = !p.is_active;
}

function togglePackagePopular(kode) {
    if (kode === "free") return;
    const nextVal = !form.pakets[kode].is_popular;
    for (const k of ["basic", "standart", "pro"]) {
        form.pakets[k].is_popular = k === kode ? nextVal : false;
    }
}

function addFitur(kode) {
    const list = form.pakets[kode]?.fitur;
    if (!list || list.length >= 8) return;
    list.push("");
}

function removeFitur(kode, idx) {
    const list = form.pakets[kode]?.fitur;
    if (!list || list.length <= 1) {
        if (list && list.length === 1) list[0] = "";
        return;
    }
    list.splice(idx, 1);
}

function addRekening() {
    if (form.rekening.length >= 5) return;
    form.rekening.push({
        bank: "",
        nomor: "",
        atas_nama: "",
        is_active: true,
    });
}

function removeRekening(idx) {
    if (form.rekening.length <= 1) return;
    form.rekening.splice(idx, 1);
}

function submitConfig() {
    form.put(route("admin.pengaturan.paket-langganan.update"), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults({
                pakets: clonePakets(form.pakets),
                rekening: cloneRekening(form.rekening),
            });
            form.reset();
        },
    });
}

function executeReset() {
    isResetting.value = true;
    router.post(
        route("admin.pengaturan.paket-langganan.reset"),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                const updated = page?.props?.config;
                if (updated) {
                    const freshPakets = clonePakets(updated.pakets);
                    const freshRek = cloneRekening(updated.rekening);
                    form.defaults({ pakets: freshPakets, rekening: freshRek });
                    form.reset();
                }
                showResetModal.value = false;
            },
            onFinish: () => {
                isResetting.value = false;
            },
        },
    );
}

function packageIcon(kode) {
    if (kode === "free") return Gift;
    if (kode === "basic") return CreditCard;
    if (kode === "standart") return Star;
    return Crown;
}
</script>

<template>
    <AppLayout title="Paket Langganan - Admin Pengaturan SIPEGE">
        <Head title="Paket Langganan - Admin Pengaturan SIPEGE" />

        <form @submit.prevent="submitConfig" class="space-y-5 pb-14">
            <!-- Header Card -->
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex items-start gap-3">
                    <div class="p-2.5 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 shrink-0">
                        <CreditCard class="h-5 w-5 sm:h-6 sm:w-6" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">
                                Pengaturan Paket Langganan
                            </h1>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                Admin Panel
                            </span>
                            <span
                                v-if="hasUnsavedChanges"
                                class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200"
                            >
                                Perubahan belum disimpan
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">
                            Kelola nama paket, tarif bulanan/tahunan, durasi Free Trial, daftar fitur, dan rekening transfer tujuan yang tampil kepada pengguna.
                        </p>
                        <p v-if="config?.updated_at" class="text-[11px] text-slate-600 mt-1 font-medium">
                            Terakhir diperbarui: <span class="text-slate-800 font-semibold">{{ config.updated_at }}</span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <Link
                        :href="route('admin.pengguna.index')"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <Users class="w-3.5 h-3.5 text-slate-600" />
                        <span>Daftar Pengguna</span>
                    </Link>

                    <a
                        :href="route('admin.pengaturan.paket-langganan.export')"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                        title="Unduh konfigurasi paket langganan & rekening sebagai file JSON"
                    >
                        <Download class="w-3.5 h-3.5 text-emerald-700" aria-hidden="true" />
                        <span>Ekspor JSON</span>
                    </a>

                    <button
                        type="button"
                        @click="openImportModal"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-xs font-bold text-emerald-900 transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                        title="Impor konfigurasi paket langganan & rekening dari file JSON"
                    >
                        <Upload class="w-3.5 h-3.5 text-emerald-700" aria-hidden="true" />
                        <span>Impor JSON</span>
                    </button>

                    <button
                        type="button"
                        @click="showResetModal = true"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-700 transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <RotateCcw class="w-3.5 h-3.5 text-slate-600" />
                        <span>Reset Bawaan</span>
                    </button>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <Save class="w-3.5 h-3.5" />
                        <span>{{ form.processing ? "Menyimpan..." : "Simpan Pengaturan" }}</span>
                    </button>
                </div>
            </div>

            <!-- Ringkasan Langganan Pengguna (4 Cards) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-blue-50 text-blue-700 shrink-0">
                        <Users class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider">Total Pengguna</p>
                        <p class="text-xl font-bold text-slate-900 tabular-nums">{{ summaryStats.total_pengguna || 0 }}</p>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-emerald-50 text-emerald-700 shrink-0">
                        <CheckCircle2 class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider">Langganan Aktif</p>
                        <p class="text-xl font-bold text-emerald-800 tabular-nums">{{ summaryStats.total_berlangganan_aktif || 0 }}</p>
                    </div>
                </div>

                <Link
                    :href="route('admin.pengguna.index', { status_pembayaran: 'menunggu_pembayaran' })"
                    class="p-4 rounded-xl bg-white border border-slate-200 hover:border-amber-300 shadow-2xs flex items-center gap-3 transition-colors cursor-pointer group"
                >
                    <div class="p-2.5 rounded-lg bg-amber-50 text-amber-800 shrink-0">
                        <Clock class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider flex items-center gap-1">
                            <span>Menunggu Tinjauan</span>
                            <ExternalLink class="w-3 h-3 text-slate-500 group-hover:text-amber-800" />
                        </p>
                        <p class="text-xl font-bold text-amber-900 tabular-nums">{{ summaryStats.menunggu_persetujuan || 0 }}</p>
                    </div>
                </Link>

                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-slate-100 text-slate-700 shrink-0">
                        <CreditCard class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider">Tarif Lunas Tercatat</p>
                        <p class="text-base sm:text-lg font-bold text-slate-900 tabular-nums truncate">
                            {{ formatRupiah(summaryStats.total_nominal_tercatat || 0) }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Editor 4 Paket Langganan -->
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                    <div>
                        <h2 class="text-sm sm:text-base font-bold text-slate-900">
                            Konfigurasi Pilihan Paket
                        </h2>
                        <p class="text-xs text-slate-600">
                            Perubahan tarif, deskripsi, dan status paket langsung berlaku pada halaman pilih paket pengguna dan panel pengguna admin.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <section
                        v-for="kode in packageOrder"
                        :key="kode"
                        :class="[
                            'rounded-2xl bg-white border shadow-2xs overflow-hidden flex flex-col',
                            form.pakets[kode].is_active ? 'border-slate-200' : 'border-slate-200 bg-slate-50/60 opacity-90',
                        ]"
                    >
                        <!-- Header Paket -->
                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    :class="[
                                        'p-2 rounded-lg border shrink-0',
                                        kode === 'free'
                                            ? 'bg-blue-50 text-blue-700 border-blue-200'
                                            : kode === 'pro'
                                              ? 'bg-amber-50 text-amber-800 border-amber-200'
                                              : 'bg-white text-slate-800 border-slate-200',
                                    ]"
                                >
                                    <component :is="packageIcon(kode)" class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-bold text-sm text-slate-900">{{ form.pakets[kode].nama || kode.toUpperCase() }}</span>
                                        <span class="px-1.5 py-0.5 rounded-md font-mono text-[10px] font-bold uppercase bg-slate-200 text-slate-800">
                                            {{ kode }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px] text-slate-600 mt-0.5">
                                        <span>
                                            <strong class="text-slate-800 tabular-nums">{{ packageStats[kode]?.total || 0 }}</strong> pengguna
                                            (<strong class="text-emerald-800 tabular-nums">{{ packageStats[kode]?.lunas_aktif || 0 }}</strong> aktif)
                                        </span>
                                        <Link
                                            :href="route('admin.pengguna.index', { paket: kode })"
                                            class="font-semibold text-blue-600 hover:underline inline-flex items-center gap-0.5"
                                        >
                                            <span>Lihat</span>
                                            <ExternalLink class="w-3 h-3" />
                                        </Link>
                                    </div>
                                </div>
                            </div>

                            <!-- Controls Status & Popular -->
                            <div class="flex items-center gap-1.5">
                                <button
                                    v-if="kode !== 'free'"
                                    type="button"
                                    @click="togglePackagePopular(kode)"
                                    :aria-pressed="form.pakets[kode].is_popular"
                                    :class="[
                                        'px-2.5 py-1.5 rounded-lg border text-[11px] font-bold inline-flex items-center gap-1 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                        form.pakets[kode].is_popular
                                            ? 'bg-amber-50 border-amber-300 text-amber-900'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-100',
                                    ]"
                                    title="Tandai sebagai paket rekomendasi utama"
                                >
                                    <Sparkles class="w-3 h-3" />
                                    <span>{{ form.pakets[kode].is_popular ? "Rekomendasi" : "Standar" }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="togglePackageActive(kode)"
                                    :disabled="kode !== 'free' && form.pakets[kode].is_active && activePaidCount <= 1"
                                    :aria-pressed="form.pakets[kode].is_active"
                                    :class="[
                                        'px-2.5 py-1.5 rounded-lg border text-[11px] font-bold inline-flex items-center gap-1 transition-colors focus-visible:outline-2 focus-visible:outline-blue-600',
                                        kode !== 'free' && form.pakets[kode].is_active && activePaidCount <= 1
                                            ? 'bg-emerald-50 border-emerald-300 text-emerald-900 cursor-not-allowed opacity-80'
                                            : form.pakets[kode].is_active
                                              ? 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100 cursor-pointer'
                                              : 'bg-slate-200 border-slate-300 text-slate-800 hover:bg-slate-300 cursor-pointer',
                                    ]"
                                    :title="
                                        kode !== 'free' && form.pakets[kode].is_active && activePaidCount <= 1
                                            ? 'Minimal 1 paket berbayar harus tetap aktif'
                                            : 'Aktifkan atau sembunyikan paket ini dari pengguna'
                                    "
                                >
                                    <Check v-if="form.pakets[kode].is_active" class="w-3 h-3" />
                                    <span>{{ form.pakets[kode].is_active ? "Ditampilkan" : "Disembunyikan" }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Form Body Paket -->
                        <div class="p-4 sm:p-5 space-y-4 text-xs flex-1">
                            <!-- Nama & Badge -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label :for="`pkg-nama-${kode}`" class="block font-bold text-slate-800">
                                        Nama Paket <span class="text-rose-700">*</span>
                                    </label>
                                    <input
                                        :id="`pkg-nama-${kode}`"
                                        v-model="form.pakets[kode].nama"
                                        type="text"
                                        maxlength="60"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-semibold focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                    />
                                    <p v-if="form.errors[`pakets.${kode}.nama`]" class="text-[11px] text-rose-700 font-semibold">
                                        {{ form.errors[`pakets.${kode}.nama`] }}
                                    </p>
                                </div>

                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <label :for="`pkg-badge-${kode}`" class="block font-bold text-slate-800">
                                            Label Tarif Ringkas
                                        </label>
                                        <button
                                            type="button"
                                            @click="autoFillBadge(kode)"
                                            class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                        >
                                            Isi Otomatis
                                        </button>
                                    </div>
                                    <input
                                        :id="`pkg-badge-${kode}`"
                                        v-model="form.pakets[kode].badge"
                                        type="text"
                                        maxlength="40"
                                        :placeholder="formatCompactBadge(kode)"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-medium focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                    />
                                </div>
                            </div>

                            <!-- Durasi Trial (Free) atau Tarif Bulanan & Tahunan -->
                            <div v-if="kode === 'free'" class="space-y-1.5">
                                <label :for="`pkg-trial-days`" class="block font-bold text-slate-800">
                                    Durasi Uji Coba Gratis (Hari) <span class="text-rose-700">*</span>
                                </label>
                                <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                                    <div class="flex items-center gap-2">
                                        <input
                                            id="pkg-trial-days"
                                            v-model.number="form.pakets.free.trial_days"
                                            type="number"
                                            min="1"
                                            max="30"
                                            class="w-28 px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                        />
                                        <span class="font-semibold text-slate-700">Hari Operasional</span>
                                    </div>
                                    <span class="text-[11px] text-slate-600">
                                        Tarif Rp 0 &bull; Terbatas 1 kali klaim per akun dengan persetujuan Admin
                                    </span>
                                </div>
                                <p v-if="form.errors['pakets.free.trial_days']" class="text-[11px] text-rose-700 font-semibold">
                                    {{ form.errors["pakets.free.trial_days"] }}
                                </p>
                            </div>

                            <div v-else class="space-y-2">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="space-y-1">
                                        <label :for="`pkg-bulanan-${kode}`" class="block font-bold text-slate-800">
                                            Tarif Bulanan (Rp) <span class="text-rose-700">*</span>
                                        </label>
                                        <input
                                            :id="`pkg-bulanan-${kode}`"
                                            v-model.number="form.pakets[kode].harga_bulanan"
                                            type="number"
                                            min="0"
                                            step="1000"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                        />
                                        <p class="text-[11px] text-slate-600 tabular-nums">
                                            Tampil: <strong>{{ formatRupiah(form.pakets[kode].harga_bulanan) }}</strong> / bulan
                                        </p>
                                    </div>

                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <label :for="`pkg-tahunan-${kode}`" class="block font-bold text-slate-800">
                                                Tarif Tahunan (Rp) <span class="text-rose-700">*</span>
                                            </label>
                                            <button
                                                type="button"
                                                @click="setTenMonthsYearly(kode)"
                                                class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                                title="Atur harga tahunan sama dengan 10 bulan (hemat 2 bulan)"
                                            >
                                                Set 10x Bulanan
                                            </button>
                                        </div>
                                        <input
                                            :id="`pkg-tahunan-${kode}`"
                                            v-model.number="form.pakets[kode].harga_tahunan"
                                            type="number"
                                            min="0"
                                            step="1000"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                        />
                                        <p class="text-[11px] text-slate-600 tabular-nums">
                                            Tampil: <strong>{{ formatRupiah(form.pakets[kode].harga_tahunan) }}</strong> / tahun
                                        </p>
                                    </div>
                                </div>

                                <div
                                    v-if="yearlySavingsInfo(kode)"
                                    :class="[
                                        'px-3 py-1.5 rounded-lg border text-[11px] font-semibold',
                                        yearlySavingsInfo(kode).tone === 'emerald'
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                            : yearlySavingsInfo(kode).tone === 'amber'
                                              ? 'bg-amber-50 border-amber-200 text-amber-900'
                                              : 'bg-slate-50 border-slate-200 text-slate-700',
                                    ]"
                                >
                                    {{ yearlySavingsInfo(kode).text }}
                                </div>
                            </div>

                            <!-- Deskripsi Paket -->
                            <div class="space-y-1">
                                <label :for="`pkg-ket-${kode}`" class="block font-bold text-slate-800">
                                    Deskripsi Singkat Paket <span class="text-rose-700">*</span>
                                </label>
                                <textarea
                                    :id="`pkg-ket-${kode}`"
                                    v-model="form.pakets[kode].keterangan"
                                    rows="2"
                                    maxlength="300"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 text-xs focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                ></textarea>
                            </div>

                            <!-- Daftar Fitur Paket -->
                            <div class="space-y-2 pt-1 border-t border-slate-100">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-slate-800">Daftar Fitur Layanan (Maks. 8 Poin)</span>
                                    <button
                                        v-if="form.pakets[kode].fitur.length < 8"
                                        type="button"
                                        @click="addFitur(kode)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-blue-50 hover:text-blue-700 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                    >
                                        <Plus class="w-3 h-3" />
                                        <span>Tambah Poin</span>
                                    </button>
                                </div>

                                <div class="space-y-1.5">
                                    <div
                                        v-for="(_, fIdx) in form.pakets[kode].fitur"
                                        :key="fIdx"
                                        class="flex items-center gap-1.5"
                                    >
                                        <input
                                            v-model="form.pakets[kode].fitur[fIdx]"
                                            type="text"
                                            maxlength="140"
                                            placeholder="Contoh: Akses Dashboard & Work Order Harian"
                                            class="flex-1 px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white text-slate-800 text-xs focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                                        />
                                        <button
                                            type="button"
                                            @click="removeFitur(kode, fIdx)"
                                            aria-label="Hapus poin fitur"
                                            class="h-8 w-8 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-300 text-slate-600 hover:text-rose-700 flex items-center justify-center shrink-0 cursor-pointer"
                                            title="Hapus poin fitur"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Pengaturan Rekening Tujuan Transfer Manual -->
            <section class="rounded-2xl bg-white border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 sm:py-4 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-lg bg-white border border-slate-200 text-slate-800 shrink-0">
                            <Landmark class="w-4 h-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Rekening Tujuan Transfer Pembayaran Manual
                            </h2>
                            <p class="text-xs text-slate-600">
                                Rekening aktif ditampilkan kepada pengguna sebagai tujuan transfer sebelum mengunggah bukti pembayaran.
                            </p>
                        </div>
                    </div>

                    <button
                        v-if="form.rekening.length < 5"
                        type="button"
                        @click="addRekening"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-800 cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <Plus class="w-3.5 h-3.5" />
                        <span>Tambah Rekening</span>
                    </button>
                </div>

                <div class="p-4 sm:p-5 space-y-3 text-xs">
                    <div
                        v-for="(bank, bIdx) in form.rekening"
                        :key="bIdx"
                        class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end"
                    >
                        <div class="sm:col-span-2 space-y-1">
                            <label :for="`bank-name-${bIdx}`" class="block font-bold text-slate-800">
                                Nama Bank <span class="text-rose-700">*</span>
                            </label>
                            <input
                                :id="`bank-name-${bIdx}`"
                                v-model="bank.bank"
                                type="text"
                                maxlength="30"
                                placeholder="BCA"
                                class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold uppercase focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                            />
                        </div>

                        <div class="sm:col-span-4 space-y-1">
                            <label :for="`bank-num-${bIdx}`" class="block font-bold text-slate-800">
                                Nomor Rekening <span class="text-rose-700">*</span>
                            </label>
                            <input
                                :id="`bank-num-${bIdx}`"
                                v-model="bank.nomor"
                                type="text"
                                maxlength="40"
                                placeholder="8270958258"
                                class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-mono font-bold focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                            />
                        </div>

                        <div class="sm:col-span-4 space-y-1">
                            <label :for="`bank-holder-${bIdx}`" class="block font-bold text-slate-800">
                                Atas Nama Pemilik <span class="text-rose-700">*</span>
                            </label>
                            <input
                                :id="`bank-holder-${bIdx}`"
                                v-model="bank.atas_nama"
                                type="text"
                                maxlength="100"
                                placeholder="Nama pemilik rekening"
                                class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 font-semibold focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                            />
                        </div>

                        <div class="sm:col-span-2 flex items-center justify-end gap-1.5">
                            <button
                                type="button"
                                @click="bank.is_active = !bank.is_active"
                                :class="[
                                    'flex-1 sm:flex-initial px-3 py-2 rounded-lg border text-[11px] font-bold cursor-pointer transition-colors',
                                    bank.is_active
                                        ? 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100'
                                        : 'bg-slate-200 border-slate-300 text-slate-800 hover:bg-slate-300',
                                ]"
                            >
                                {{ bank.is_active ? "Aktif" : "Nonaktif" }}
                            </button>

                            <button
                                v-if="form.rekening.length > 1"
                                type="button"
                                @click="removeRekening(bIdx)"
                                aria-label="Hapus rekening"
                                class="h-9 w-9 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-300 text-slate-600 hover:text-rose-700 flex items-center justify-center shrink-0 cursor-pointer"
                                title="Hapus rekening ini"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Bar Aksi Bawah -->
            <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-2 text-xs text-slate-600">
                    <AlertCircle class="w-4 h-4 text-blue-600 shrink-0" />
                    <span>Pastikan tarif dan nomor rekening sudah benar sebelum menyimpan perubahan.</span>
                </div>
                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2">
                    <button
                        v-if="hasUnsavedChanges"
                        type="button"
                        @click="form.reset()"
                        :disabled="form.processing"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                    >
                        Batalkan Edit
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Save class="w-4 h-4" />
                        <span>{{ form.processing ? "Menyimpan..." : "Simpan Pengaturan Paket" }}</span>
                    </button>
                </div>
            </div>
        </form>

        <!-- Modal Impor Konfigurasi Paket Langganan (.json) -->
        <Teleport to="body">
            <div
                v-if="isImportModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="import-paket-title"
                tabindex="-1"
                @keydown.esc="closeImportModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <button
                    type="button"
                    aria-label="Tutup dialog impor paket langganan"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/60 cursor-default"
                    @click="closeImportModal"
                ></button>

                <div class="relative z-10 w-full max-w-lg max-h-[92dvh] flex flex-col rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto">
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="h-9 w-9 rounded-lg bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center justify-center shrink-0">
                                <Upload class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <div class="min-w-0">
                                <h2 id="import-paket-title" class="text-sm font-bold text-slate-900">
                                    Impor Konfigurasi Paket Langganan
                                </h2>
                                <p class="text-xs text-slate-600 truncate">
                                    Pulihkan tarif paket, durasi trial, fitur, dan rekening transfer dari file JSON.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeImportModal"
                            aria-label="Tutup dialog impor paket langganan"
                            class="h-8 w-8 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 flex items-center justify-center cursor-pointer shrink-0"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <form @submit.prevent="submitImportConfig" class="p-4 sm:p-5 space-y-4 text-xs flex-1 min-h-0 overflow-y-auto">
                        <div class="space-y-1.5">
                            <label for="paket-import-file" class="block font-bold text-slate-800">
                                Pilih Berkas Konfigurasi (.json) <span class="text-rose-700">*</span>
                            </label>
                            <input
                                id="paket-import-file"
                                ref="importFileInputRef"
                                type="file"
                                accept=".json,application/json"
                                @change="handleImportFileChange"
                                class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-bold file:bg-slate-50 file:text-slate-800 hover:file:bg-slate-100 cursor-pointer border border-slate-300 rounded-xl p-1.5 bg-white"
                            />
                        </div>

                        <div
                            v-if="importParseError || importForm.errors.file"
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 flex items-start gap-2"
                        >
                            <AlertCircle class="h-4 w-4 text-rose-700 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{{ importParseError || importForm.errors.file }}</span>
                        </div>

                        <div
                            v-if="importPreview"
                            class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-emerald-900">
                                    Konfigurasi Terdeteksi:
                                </span>
                                <span v-if="importPreview.exportedAt" class="text-[10.5px] text-emerald-800 font-mono">
                                    {{ String(importPreview.exportedAt).slice(0, 19).replace("T", " ") }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="sec in importPreview.sections"
                                    :key="sec"
                                    class="px-2 py-1 rounded-md bg-white border border-emerald-300 text-emerald-900 font-bold text-[11px]"
                                >
                                    {{ sec }}
                                </span>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] leading-relaxed">
                            Pengaturan paket aktif dan rekening transfer akan diperbarui sesuai isi file JSON tanpa mengubah riwayat pengguna yang sudah berlangganan.
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-200">
                            <button
                                type="button"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="w-full sm:w-auto px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer text-center"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="!importForm.file || Boolean(importParseError) || importForm.processing"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="importForm.processing" class="h-3.5 w-3.5 animate-spin shrink-0" />
                                <Upload v-else class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ importForm.processing ? "Mengimpor..." : "Impor & Terapkan" }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Reset Bawaan -->
        <Teleport to="body">
            <div
                v-if="showResetModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="reset-paket-modal-title"
                tabindex="-1"
                @keydown.esc="!isResetting && (showResetModal = false)"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <button
                    type="button"
                    aria-label="Tutup modal konfirmasi reset"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/60 cursor-default"
                    @click="!isResetting && (showResetModal = false)"
                ></button>

                <div class="relative z-10 w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-lg overflow-hidden my-auto">
                    <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-lg bg-amber-100 text-amber-800 shrink-0">
                                <RotateCcw class="w-4 h-4" />
                            </div>
                            <h3 id="reset-paket-modal-title" class="text-sm font-bold text-slate-900">
                                Kembalikan ke Pengaturan Bawaan?
                            </h3>
                        </div>
                        <button
                            type="button"
                            @click="!isResetting && (showResetModal = false)"
                            aria-label="Tutup dialog"
                            class="h-8 w-8 rounded-lg text-slate-600 hover:bg-slate-200/70 flex items-center justify-center cursor-pointer"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="p-5 text-xs text-slate-700 leading-relaxed space-y-2">
                        <p>
                            Seluruh nama paket, tarif bulanan/tahunan, durasi Free Trial (3 hari), daftar fitur, serta rekening tujuan transfer BCA bawaan akan dipulihkan.
                        </p>
                        <p class="text-slate-600">
                            Pengguna yang sudah aktif berlangganan tidak akan terpengaruh masa berlakunya.
                        </p>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                        <button
                            type="button"
                            @click="showResetModal = false"
                            :disabled="isResetting"
                            class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeReset"
                            :disabled="isResetting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            <span>{{ isResetting ? "Memulihkan..." : "Ya, Reset Bawaan" }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
