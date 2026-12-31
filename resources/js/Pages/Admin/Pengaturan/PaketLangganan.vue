<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import {
    Check,
    CreditCard,
    Crown,
    Download,
    ExternalLink,
    Gift,
    Landmark,
    Loader2,
    Plus,
    RotateCcw,
    Save,
    ShieldCheck,
    Sparkles,
    Star,
    Trash2,
    Upload,
    AlertCircle,
    X,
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
    packageFeatures: {
        type: Object,
        default: () => ({}),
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
const selectedKode = ref("");
const previewSiklus = ref("bulanan"); // 'bulanan' | 'tahunan'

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

function clonePackageAccess(featuresProp) {
    const out = {};
    for (const kode of packageOrder) {
        const items = featuresProp?.[kode]?.items || [];
        const map = {};
        for (const item of items) {
            map[item.key] = Boolean(item.included);
        }
        out[kode] = map;
    }
    return out;
}

const form = useForm({
    pakets: clonePakets(props.config?.pakets || props.defaults?.pakets),
    rekening: cloneRekening(props.config?.rekening || props.defaults?.rekening),
    package_access: clonePackageAccess(props.packageFeatures),
});

const featureCatalog = computed(() => {
    for (const kode of packageOrder) {
        const items = props.packageFeatures?.[kode]?.items;
        if (Array.isArray(items) && items.length > 0) {
            return items.map((i) => ({ key: i.key, section: i.section, label: i.label }));
        }
    }
    return [];
});

const groupedFeatureCatalog = computed(() => {
    const groups = [];
    const bySection = new Map();
    for (const item of featureCatalog.value) {
        if (!bySection.has(item.section)) {
            const bucket = { section: item.section, items: [] };
            bySection.set(item.section, bucket);
            groups.push(bucket);
        }
        bySection.get(item.section).items.push(item);
    }
    return groups;
});

function liveMatrixFor(kode) {
    const map = form.package_access?.[kode] || {};
    const catalog = featureCatalog.value;
    const included = [];
    const excluded = [];

    for (const entry of catalog) {
        const isInc = Boolean(map[entry.key]);
        if (isInc) {
            included.push(entry);
        } else {
            excluded.push(entry);
        }
    }

    return {
        included_count: included.length,
        total_count: catalog.length,
        included,
        excluded,
    };
}

function setAllPackageFeatures(kode, enabled) {
    if (!form.package_access?.[kode]) return;
    for (const item of featureCatalog.value) {
        form.package_access[kode][item.key] = Boolean(enabled);
    }
}

const selectedPaket = computed(() => (selectedKode.value ? form.pakets[selectedKode.value] || null : null));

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
            const updatedFeatures = page?.props?.packageFeatures || props.packageFeatures;
            if (updated) {
                const freshPakets = clonePakets(updated.pakets);
                const freshRek = cloneRekening(updated.rekening);
                const freshAccess = clonePackageAccess(updatedFeatures);
                form.defaults({ pakets: freshPakets, rekening: freshRek, package_access: freshAccess });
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

const activeBankCount = computed(() => {
    return form.rekening.filter((r) => Boolean(r.is_active)).length;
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
            diff,
            text: `Hemat ${formatRupiah(diff)} dibanding bayar bulanan 12x`,
        };
    }
    if (diff === 0) {
        return {
            tone: "slate",
            diff: 0,
            text: "Tarif tahunan sama dengan 12x tarif bulanan",
        };
    }
    return {
        tone: "amber",
        diff,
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
    for (const kode of packageOrder) {
        const mat = liveMatrixFor(kode);
        const incLabels = mat.included.map((i) => i.label);
        const excCount = mat.excluded.length;
        const summary = incLabels.slice(0, 2);
        if (excCount > 0) {
            summary.push(`Tidak termasuk ${excCount} fitur (${mat.excluded.slice(0, 3).map((e) => e.label.split(" (")[0]).join(", ")})`);
        } else if (mat.total_count > 0) {
            summary.push(`Akses penuh seluruh ${mat.total_count} fitur platform`);
        }
        if (summary.length > 0) {
            form.pakets[kode].fitur = summary;
        }
    }

    form.put(route("admin.pengaturan.paket-langganan.update"), {
        preserveScroll: true,
        onSuccess: (page) => {
            const updatedFeatures = page?.props?.packageFeatures || props.packageFeatures;
            form.defaults({
                pakets: clonePakets(form.pakets),
                rekening: cloneRekening(form.rekening),
                package_access: clonePackageAccess(updatedFeatures),
            });
            form.reset();
        },
        onError: (errors) => {
            const firstErrKey = packageOrder.find((k) =>
                Object.keys(errors || {}).some((ek) => ek.startsWith(`pakets.${k}.`))
            );
            if (firstErrKey) {
                selectedKode.value = firstErrKey;
            }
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
                const updatedFeatures = page?.props?.packageFeatures || props.packageFeatures;
                if (updated) {
                    const freshPakets = clonePakets(updated.pakets);
                    const freshRek = cloneRekening(updated.rekening);
                    const freshAccess = clonePackageAccess(updatedFeatures);
                    form.defaults({ pakets: freshPakets, rekening: freshRek, package_access: freshAccess });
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

const previewPriceLabel = computed(() => {
    const p = selectedPaket.value;
    if (!p) return "Rp 0";
    if (selectedKode.value === "free") return "Rp 0";
    return previewSiklus.value === "tahunan"
        ? formatRupiah(p.harga_tahunan)
        : formatRupiah(p.harga_bulanan);
});

const previewCycleSuffix = computed(() => {
    const p = selectedPaket.value;
    if (!p) return "";
    if (selectedKode.value === "free") {
        const days = Math.max(1, Number(p.trial_days || 3));
        return `/ ${days} hari uji coba`;
    }
    return previewSiklus.value === "tahunan" ? "/ tahun" : "/ bulan";
});

const selectedLiveMatrix = computed(() => {
    if (!selectedKode.value) {
        return { included_count: 0, total_count: 0, included: [], excluded: [] };
    }
    return liveMatrixFor(selectedKode.value);
});

function cardPriceLabel(kode) {
    const p = form.pakets[kode];
    if (!p) return "Rp 0";
    if (kode === "free") return "Rp 0";
    return previewSiklus.value === "tahunan"
        ? formatRupiah(p.harga_tahunan)
        : formatRupiah(p.harga_bulanan);
}

function cardCycleSuffix(kode) {
    const p = form.pakets[kode];
    if (!p) return "";
    if (kode === "free") {
        const days = Math.max(1, Number(p.trial_days || 3));
        return `${days} Hari (Sekali Pakai)`;
    }
    return previewSiklus.value === "tahunan" ? "/ tahun" : "/ bulan";
}

function iconColorClass(kode) {
    if (kode === "free") return "text-blue-700";
    if (kode === "standart") return "text-amber-600";
    if (kode === "pro") return "text-indigo-700";
    return "text-slate-700";
}

const fieldErrorsForSelected = computed(() => {
    if (!selectedKode.value) return [];
    const errs = form.errors || {};
    const prefix = `pakets.${selectedKode.value}.`;
    return Object.entries(errs)
        .filter(([k]) => k.startsWith(prefix))
        .map(([, msg]) => msg);
});
</script>

<template>
    <AppLayout title="Paket Langganan">
        <Head title="Paket Langganan - SIPEGE" />

        <form @submit.prevent="submitConfig" class="space-y-6 pb-16">
            <!-- Header Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <CreditCard class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg font-bold text-slate-900">
                                Paket Langganan
                            </h1>
                            <span
                                v-if="hasUnsavedChanges"
                                class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-900 border border-amber-300"
                            >
                                Belum disimpan
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Atur tarif bulanan dan tahunan, durasi uji coba gratis, daftar fitur layanan, serta rekening transfer tujuan pengguna.
                            <span v-if="config?.updated_at" class="text-slate-700 font-medium">
                                &bull; Diperbarui {{ config.updated_at }}
                            </span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('admin.pengguna.index')"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors"
                    >
                        <span>Kelola Pengguna</span>
                        <ExternalLink class="w-3.5 h-3.5 text-slate-500" aria-hidden="true" />
                    </Link>

                    <a
                        :href="route('admin.pengaturan.paket-langganan.export')"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors"
                    >
                        <Download class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                        <span>Ekspor JSON</span>
                    </a>

                    <button
                        type="button"
                        @click="openImportModal"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Upload class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                        <span>Impor JSON</span>
                    </button>

                    <button
                        type="button"
                        @click="showResetModal = true"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <RotateCcw class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                        <span>Reset</span>
                    </button>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                        <Save v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ form.processing ? "Menyimpan..." : "Simpan Pengaturan" }}</span>
                    </button>
                </div>
            </div>

            <!-- Strip Metrik Terpadu (1 kontainer rata dengan pemisah) -->
            <div class="bg-white rounded-xl border border-slate-200 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 lg:divide-x divide-slate-200">
                <div class="p-4">
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Pengguna</p>
                    <p class="text-xl font-extrabold text-slate-900 mt-1 tabular-nums">{{ summaryStats.total_pengguna || 0 }}</p>
                </div>

                <div class="p-4">
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Langganan Aktif</p>
                    <p class="text-xl font-extrabold text-emerald-700 mt-1 tabular-nums">{{ summaryStats.total_berlangganan_aktif || 0 }}</p>
                </div>

                <Link
                    :href="route('admin.pengguna.index', { status_pembayaran: 'menunggu_pembayaran' })"
                    class="p-4 hover:bg-amber-50/50 transition-colors flex items-center justify-between gap-2 group"
                >
                    <div>
                        <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider group-hover:text-amber-900">
                            Menunggu Tinjauan
                        </p>
                        <p class="text-xl font-extrabold text-amber-800 mt-1 tabular-nums">{{ summaryStats.menunggu_persetujuan || 0 }}</p>
                    </div>
                    <ExternalLink class="w-4 h-4 text-slate-400 group-hover:text-amber-700 shrink-0" aria-hidden="true" />
                </Link>

                <div class="p-4">
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Tarif Lunas Tercatat</p>
                    <p class="text-lg font-extrabold text-slate-900 mt-1 tabular-nums truncate">
                        {{ formatRupiah(summaryStats.total_nominal_tercatat || 0) }}
                    </p>
                </div>
            </div>

            <!-- Pemilih Paket Interaktif + Workspace Split (Editor + Pratinjau Real-Time) -->
            <div class="space-y-4">
                <!-- Selector 4 Paket -->
                <div
                    role="tablist"
                    aria-label="Pilih paket langganan untuk diatur"
                    class="grid grid-cols-2 lg:grid-cols-4 gap-2.5"
                >
                    <button
                        v-for="kode in packageOrder"
                        :key="`tab-${kode}`"
                        type="button"
                        role="tab"
                        :aria-selected="selectedKode === kode"
                        @click="selectedKode = selectedKode === kode ? '' : kode"
                        :class="[
                            'text-left p-3.5 rounded-xl border transition-colors cursor-pointer flex flex-col justify-between gap-2 min-h-[94px]',
                            selectedKode === kode
                                ? 'bg-slate-900 text-white border-slate-900 shadow-sm'
                                : 'bg-white text-slate-900 border-slate-200 hover:border-slate-300 hover:bg-slate-50/70',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2 w-full">
                            <div class="flex items-center gap-2 min-w-0">
                                <component
                                    :is="packageIcon(kode)"
                                    class="w-4 h-4 shrink-0"
                                    :class="selectedKode === kode ? 'text-blue-300' : 'text-slate-600'"
                                    aria-hidden="true"
                                />
                                <span class="font-bold text-xs sm:text-sm truncate">
                                    {{ form.pakets[kode].nama || kode.toUpperCase() }}
                                </span>
                            </div>
                            <span
                                class="w-2 h-2 rounded-full shrink-0"
                                :class="form.pakets[kode].is_active ? 'bg-emerald-400' : 'bg-slate-400'"
                                :title="form.pakets[kode].is_active ? 'Ditampilkan' : 'Disembunyikan'"
                            ></span>
                        </div>

                        <div class="flex items-baseline justify-between gap-2 w-full">
                            <span
                                class="text-sm font-extrabold tabular-nums truncate"
                                :class="selectedKode === kode ? 'text-white' : 'text-slate-900'"
                            >
                                {{ kode === "free" ? `Trial ${form.pakets.free.trial_days || 3} Hari` : formatRupiah(form.pakets[kode].harga_bulanan) }}
                            </span>
                            <span
                                class="text-[11px] font-medium shrink-0 tabular-nums"
                                :class="selectedKode === kode ? 'text-slate-300' : 'text-slate-500'"
                            >
                                {{ packageStats[kode]?.lunas_aktif || 0 }}/{{ packageStats[kode]?.total || 0 }} akun
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-1.5 flex-wrap">
                            <span
                                class="px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums"
                                :class="selectedKode === kode ? 'bg-emerald-500/20 text-emerald-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'"
                            >
                                {{ liveMatrixFor(kode).included_count }}/{{ liveMatrixFor(kode).total_count }} Fitur
                            </span>
                            <span
                                v-if="form.pakets[kode].is_popular"
                                class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                :class="selectedKode === kode ? 'bg-amber-400/20 text-amber-200' : 'bg-amber-50 text-amber-800 border border-amber-200'"
                            >
                                Rekomendasi
                            </span>
                            <span
                                v-if="!form.pakets[kode].is_active"
                                class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                                :class="selectedKode === kode ? 'bg-white/15 text-slate-200' : 'bg-slate-100 text-slate-600'"
                            >
                                Tersembunyi
                            </span>
                        </div>
                    </button>
                </div>

                <!-- Split Editor (Kiri) + Pratinjau Kartu Pelanggan (Kanan) -->
                <div v-if="selectedPaket" class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <!-- Kolom Kiri: Form Editor Paket Terpilih -->
                    <section class="lg:col-span-7 rounded-xl bg-white border border-slate-200 overflow-hidden">
                        <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-sm sm:text-base font-bold text-slate-900">
                                        Ubah {{ selectedPaket.nama || selectedKode.toUpperCase() }}
                                    </h2>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold uppercase">
                                        {{ selectedKode }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    <strong class="text-slate-800 tabular-nums">{{ packageStats[selectedKode]?.total || 0 }}</strong> pengguna terdaftar pada paket ini &bull;
                                    <Link
                                        :href="route('admin.pengguna.index', { paket: selectedKode })"
                                        class="text-blue-600 font-semibold hover:underline"
                                    >
                                        Lihat daftar pengguna
                                    </Link>
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    v-if="selectedKode !== 'free'"
                                    type="button"
                                    @click="togglePackagePopular(selectedKode)"
                                    :aria-pressed="selectedPaket.is_popular"
                                    :class="[
                                        'min-h-[36px] px-3 py-1.5 rounded-lg border text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer',
                                        selectedPaket.is_popular
                                            ? 'bg-amber-50 border-amber-300 text-amber-900'
                                            : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50',
                                    ]"
                                >
                                    <Sparkles class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>{{ selectedPaket.is_popular ? "Rekomendasi" : "Jadikan Rekomendasi" }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="togglePackageActive(selectedKode)"
                                    :disabled="selectedKode !== 'free' && selectedPaket.is_active && activePaidCount <= 1"
                                    :aria-pressed="selectedPaket.is_active"
                                    :class="[
                                        'min-h-[36px] px-3 py-1.5 rounded-lg border text-xs font-semibold inline-flex items-center gap-1.5 transition-colors',
                                        selectedKode !== 'free' && selectedPaket.is_active && activePaidCount <= 1
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900 cursor-not-allowed opacity-75'
                                            : selectedPaket.is_active
                                              ? 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100 cursor-pointer'
                                              : 'bg-slate-100 border-slate-300 text-slate-800 hover:bg-slate-200 cursor-pointer',
                                    ]"
                                >
                                    <Check v-if="selectedPaket.is_active" class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>{{ selectedPaket.is_active ? "Ditampilkan" : "Disembunyikan" }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="p-5 space-y-5 text-xs">
                            <div
                                v-if="fieldErrorsForSelected.length > 0"
                                class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 space-y-0.5"
                            >
                                <p v-for="(errMsg, idx) in fieldErrorsForSelected" :key="idx" class="font-medium">
                                    {{ errMsg }}
                                </p>
                            </div>

                            <!-- Nama & Label Ringkas -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label :for="`pkg-nama-${selectedKode}`" class="block font-semibold text-slate-800">
                                        Nama Paket <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        :id="`pkg-nama-${selectedKode}`"
                                        v-model="selectedPaket.nama"
                                        type="text"
                                        maxlength="60"
                                        class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-semibold focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label :for="`pkg-badge-${selectedKode}`" class="block font-semibold text-slate-800">
                                            Label Tarif Ringkas
                                        </label>
                                        <button
                                            type="button"
                                            @click="autoFillBadge(selectedKode)"
                                            class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                        >
                                            Isi Otomatis
                                        </button>
                                    </div>
                                    <input
                                        :id="`pkg-badge-${selectedKode}`"
                                        v-model="selectedPaket.badge"
                                        type="text"
                                        maxlength="40"
                                        :placeholder="formatCompactBadge(selectedKode)"
                                        class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-medium focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                    />
                                </div>
                            </div>

                            <!-- Durasi Free Trial atau Harga Bulanan/Tahunan -->
                            <div v-if="selectedKode === 'free'" class="space-y-1.5">
                                <label for="pkg-trial-days" class="block font-semibold text-slate-800">
                                    Durasi Uji Coba Gratis (Hari) <span class="text-rose-600">*</span>
                                </label>
                                <div class="flex flex-wrap items-center gap-3">
                                    <input
                                        id="pkg-trial-days"
                                        v-model.number="selectedPaket.trial_days"
                                        type="number"
                                        min="1"
                                        max="30"
                                        class="w-28 h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                    />
                                    <span class="font-semibold text-slate-700">Hari Operasional</span>
                                    <span class="text-[11px] text-slate-500">
                                        Rp 0, terbatas 1x klaim per akun dengan persetujuan Superadmin.
                                    </span>
                                </div>
                            </div>

                            <div v-else class="space-y-3">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="space-y-1.5">
                                        <label :for="`pkg-bulanan-${selectedKode}`" class="block font-semibold text-slate-800">
                                            Tarif Bulanan (Rp) <span class="text-rose-600">*</span>
                                        </label>
                                        <input
                                            :id="`pkg-bulanan-${selectedKode}`"
                                            v-model.number="selectedPaket.harga_bulanan"
                                            type="number"
                                            min="0"
                                            step="1000"
                                            class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                        />
                                        <p class="text-[11px] text-slate-600 tabular-nums">
                                            Tampil: <strong>{{ formatRupiah(selectedPaket.harga_bulanan) }}</strong> / bulan
                                        </p>
                                    </div>

                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <label :for="`pkg-tahunan-${selectedKode}`" class="block font-semibold text-slate-800">
                                                Tarif Tahunan (Rp) <span class="text-rose-600">*</span>
                                            </label>
                                            <button
                                                type="button"
                                                @click="setTenMonthsYearly(selectedKode)"
                                                class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                            >
                                                Set 10x Bulanan
                                            </button>
                                        </div>
                                        <input
                                            :id="`pkg-tahunan-${selectedKode}`"
                                            v-model.number="selectedPaket.harga_tahunan"
                                            type="number"
                                            min="0"
                                            step="1000"
                                            class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold tabular-nums focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                        />
                                        <p class="text-[11px] text-slate-600 tabular-nums">
                                            Tampil: <strong>{{ formatRupiah(selectedPaket.harga_tahunan) }}</strong> / tahun
                                        </p>
                                    </div>
                                </div>

                                <div
                                    v-if="yearlySavingsInfo(selectedKode)"
                                    :class="[
                                        'px-3 py-2 rounded-lg border text-[11px] font-semibold',
                                        yearlySavingsInfo(selectedKode).tone === 'emerald'
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                            : yearlySavingsInfo(selectedKode).tone === 'amber'
                                              ? 'bg-amber-50 border-amber-200 text-amber-900'
                                              : 'bg-slate-50 border-slate-200 text-slate-700',
                                    ]"
                                >
                                    {{ yearlySavingsInfo(selectedKode).text }}
                                </div>
                            </div>

                            <!-- Deskripsi Paket -->
                            <div class="space-y-1.5">
                                <label :for="`pkg-ket-${selectedKode}`" class="block font-semibold text-slate-800">
                                    Deskripsi Singkat Paket <span class="text-rose-600">*</span>
                                </label>
                                <textarea
                                    :id="`pkg-ket-${selectedKode}`"
                                    v-model="selectedPaket.keterangan"
                                    rows="2"
                                    maxlength="300"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-900 text-xs focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                ></textarea>
                            </div>

                            <!-- Checklist Akses Fitur Paket (Sinkron dengan Hak Akses & Kartu Pengguna) -->
                            <div class="space-y-3 pt-3 border-t border-slate-200">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-bold text-slate-900 text-xs">
                                                Akses Fitur Pada Paket Ini
                                            </span>
                                            <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10.5px] font-bold tabular-nums">
                                                {{ selectedLiveMatrix.included_count }}/{{ selectedLiveMatrix.total_count }} Fitur Aktif
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 mt-0.5">
                                            Perubahan langsung memperbarui kartu pilihan paket pengguna dan aturan paket pada Hak Akses.
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            @click="setAllPackageFeatures(selectedKode, true)"
                                            class="px-2.5 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                        >
                                            Aktifkan Semua
                                        </button>
                                        <Link
                                            :href="route('admin.pengaturan.hak-akses.index')"
                                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-700 hover:underline"
                                        >
                                            <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Detail Role & Jabatan</span>
                                        </Link>
                                    </div>
                                </div>

                                <div class="space-y-3">
                                    <div
                                        v-for="group in groupedFeatureCatalog"
                                        :key="`${selectedKode}-grp-${group.section}`"
                                        class="rounded-xl border border-slate-200 overflow-hidden"
                                    >
                                        <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                                {{ group.section }}
                                            </span>
                                            <span class="text-[10.5px] text-slate-500 font-medium tabular-nums">
                                                {{ group.items.filter((i) => form.package_access?.[selectedKode]?.[i.key]).length }}/{{ group.items.length }} aktif
                                            </span>
                                        </div>

                                        <div class="divide-y divide-slate-100">
                                            <label
                                                v-for="feat in group.items"
                                                :key="`${selectedKode}-feat-${feat.key}`"
                                                class="px-3.5 py-2.5 flex items-center justify-between gap-3 cursor-pointer hover:bg-slate-50/80 transition-colors"
                                            >
                                                <div class="flex items-start gap-2.5 min-w-0">
                                                    <input
                                                        v-model="form.package_access[selectedKode][feat.key]"
                                                        type="checkbox"
                                                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600/20 cursor-pointer shrink-0"
                                                    />
                                                    <span
                                                        class="text-xs leading-snug"
                                                        :class="form.package_access?.[selectedKode]?.[feat.key] ? 'font-semibold text-slate-900' : 'text-slate-500'"
                                                    >
                                                        {{ feat.label }}
                                                    </span>
                                                </div>
                                                <span
                                                    class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0"
                                                    :class="
                                                        form.package_access?.[selectedKode]?.[feat.key]
                                                            ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
                                                            : 'bg-slate-100 text-slate-500 border border-slate-200'
                                                    "
                                                >
                                                    {{ form.package_access?.[selectedKode]?.[feat.key] ? "Didapat" : "Tidak Termasuk" }}
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Kolom Kanan: Pratinjau Langsung Kartu Pelanggan (Identik dengan Auth/PaketLangganan.vue) -->
                    <aside class="lg:col-span-5 lg:sticky lg:top-4 space-y-3">
                        <div class="rounded-xl bg-white border border-slate-200 p-4 sm:p-5 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                        Pratinjau Kartu Pengguna
                                    </p>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Identik dengan tampilan pilihan paket pengguna
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <div
                                        v-if="selectedKode !== 'free'"
                                        class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-[11px] font-semibold"
                                    >
                                        <button
                                            type="button"
                                            @click="previewSiklus = 'bulanan'"
                                            :class="[
                                                'px-2.5 py-1 rounded-md transition-colors cursor-pointer',
                                                previewSiklus === 'bulanan' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                            ]"
                                        >
                                            Bulanan
                                        </button>
                                        <button
                                            type="button"
                                            @click="previewSiklus = 'tahunan'"
                                            :class="[
                                                'px-2.5 py-1 rounded-md transition-colors cursor-pointer',
                                                previewSiklus === 'tahunan' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                            ]"
                                        >
                                            Tahunan
                                        </button>
                                    </div>
                                    <button
                                        type="button"
                                        @click="selectedKode = ''"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                    >
                                        Lihat 4 Kartu
                                    </button>
                                </div>
                            </div>

                            <!-- Simulated Customer Plan Card (Identik dengan Auth/PaketLangganan.vue) -->
                            <div
                                :class="[
                                    'rounded-xl border-2 p-4 flex flex-col justify-between transition-colors',
                                    !selectedPaket.is_active
                                        ? 'border-dashed border-slate-300 bg-slate-50 opacity-75'
                                        : 'border-blue-600 bg-blue-50/20',
                                ]"
                            >
                                <div class="space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <component :is="packageIcon(selectedKode)" :class="['w-4 h-4 shrink-0', iconColorClass(selectedKode)]" aria-hidden="true" />
                                            <span class="font-extrabold text-slate-900 text-base truncate">
                                                {{ (selectedPaket.nama || selectedKode).replace(/^Paket\s+/i, "") }}
                                            </span>
                                        </div>
                                        <span v-if="!selectedPaket.is_active" class="px-2 py-0.5 rounded-md bg-slate-200 text-slate-700 text-[11px] font-bold shrink-0">
                                            Disembunyikan
                                        </span>
                                        <span v-else-if="selectedKode === 'free'" class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold shrink-0">
                                            Trial
                                        </span>
                                        <span v-else-if="selectedPaket.is_popular" class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold shrink-0">
                                            Rekomendasi
                                        </span>
                                    </div>

                                    <p class="text-xs text-slate-600 leading-relaxed">
                                        {{ selectedPaket.keterangan || "Belum ada deskripsi paket." }}
                                    </p>

                                    <div class="text-xl font-black text-slate-900 tabular-nums">
                                        {{ previewPriceLabel }}
                                        <span
                                            :class="selectedKode === 'free' ? 'text-xs font-semibold text-blue-800 block mt-0.5' : 'text-xs font-normal text-slate-600'"
                                        >
                                            {{ previewCycleSuffix }}
                                        </span>
                                    </div>

                                    <p
                                        v-if="selectedKode !== 'free' && previewSiklus === 'tahunan' && yearlySavingsInfo(selectedKode)?.diff > 0"
                                        class="text-[11px] font-bold text-emerald-700"
                                    >
                                        {{ yearlySavingsInfo(selectedKode).text }}
                                    </p>

                                    <div class="pt-3 border-t border-slate-200/80 space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-bold uppercase tracking-wide text-slate-700">Fitur Didapat</span>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold tabular-nums">
                                                {{ selectedLiveMatrix.included_count }}/{{ selectedLiveMatrix.total_count }} Fitur
                                            </span>
                                        </div>

                                        <ul class="space-y-1.5">
                                            <li
                                                v-for="item in selectedLiveMatrix.included"
                                                :key="`prev-inc-${item.key}`"
                                                class="flex items-start gap-1.5 text-[11.5px] text-slate-800 leading-snug"
                                            >
                                                <Check class="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5 stroke-[2.5]" aria-hidden="true" />
                                                <span>{{ item.label }}</span>
                                            </li>
                                            <li v-if="selectedLiveMatrix.included.length === 0" class="text-[11px] text-slate-500 italic">
                                                Belum ada fitur yang diaktifkan.
                                            </li>
                                        </ul>

                                        <div v-if="selectedLiveMatrix.excluded.length > 0" class="pt-2 border-t border-dashed border-slate-200 space-y-1.5">
                                            <span class="block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">
                                                Tidak Termasuk ({{ selectedLiveMatrix.excluded.length }})
                                            </span>
                                            <ul class="space-y-1">
                                                <li
                                                    v-for="item in selectedLiveMatrix.excluded"
                                                    :key="`prev-exc-${item.key}`"
                                                    class="flex items-start gap-1.5 text-[11px] text-slate-500 leading-snug"
                                                >
                                                    <X class="w-3.5 h-3.5 text-rose-500 shrink-0 mt-0.5" aria-hidden="true" />
                                                    <span>{{ item.label }}</span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                    <span class="font-bold text-blue-700">
                                        {{ !selectedPaket.is_active ? "Paket Disembunyikan" : `Pilih ${(selectedPaket.nama || selectedKode).replace(/^Paket\s+/i, "")}` }}
                                    </span>
                                    <Check v-if="selectedPaket.is_active" class="w-4 h-4 text-blue-700 stroke-[3]" aria-hidden="true" />
                                </div>
                            </div>
                        </div>
                    </aside>
                </div>

                <!-- Kondisi Awal: Tampilan 4 Kartu Paket Identik Pengguna (Klik Kartu untuk Mengatur) -->
                <div v-else class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2.5 px-1">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Perbandingan Tampilan Kartu Paket Pengguna
                            </h2>
                            <p class="text-xs text-slate-600">
                                Klik salah satu kartu di bawah atau selector di atas untuk mengubah tarif, keterangan, dan checklist fiturnya.
                            </p>
                        </div>

                        <div class="inline-flex items-center p-1 rounded-xl bg-slate-200 border border-slate-300 text-xs font-bold">
                            <button
                                type="button"
                                @click="previewSiklus = 'bulanan'"
                                :class="[
                                    'px-3 py-1.5 rounded-lg transition-colors cursor-pointer',
                                    previewSiklus === 'bulanan' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-700 hover:text-slate-900',
                                ]"
                            >
                                Bulanan
                            </button>
                            <button
                                type="button"
                                @click="previewSiklus = 'tahunan'"
                                :class="[
                                    'px-3 py-1.5 rounded-lg transition-colors cursor-pointer flex items-center gap-1.5',
                                    previewSiklus === 'tahunan' ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-700 hover:text-slate-900',
                                ]"
                            >
                                <span>Tahunan</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800">Hemat</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3.5 sm:gap-4 items-stretch">
                        <button
                            v-for="kode in packageOrder"
                            :key="`overview-${kode}`"
                            type="button"
                            @click="selectedKode = kode"
                            :class="[
                                'relative p-4 rounded-xl border-2 transition-colors flex flex-col justify-between text-left h-full cursor-pointer',
                                !form.pakets[kode].is_active
                                    ? 'border-dashed border-slate-300 bg-slate-50 opacity-80'
                                    : form.pakets[kode].is_popular
                                      ? 'border-blue-600 bg-blue-50/20 hover:bg-blue-50/35'
                                      : 'border-slate-200 bg-white hover:border-blue-400',
                            ]"
                        >
                            <div class="w-full flex flex-col flex-1">
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <component :is="packageIcon(kode)" :class="['w-4 h-4 shrink-0', iconColorClass(kode)]" aria-hidden="true" />
                                        <span class="font-extrabold text-slate-900 text-base truncate">
                                            {{ (form.pakets[kode].nama || kode).replace(/^Paket\s+/i, "") }}
                                        </span>
                                    </div>
                                    <span v-if="!form.pakets[kode].is_active" class="px-2 py-0.5 rounded-md bg-slate-200 text-slate-700 text-[11px] font-bold shrink-0">
                                        Tersembunyi
                                    </span>
                                    <span v-else-if="kode === 'free'" class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold shrink-0">
                                        Trial
                                    </span>
                                    <span v-else-if="form.pakets[kode].is_popular" class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold shrink-0">
                                        Rekomendasi
                                    </span>
                                </div>

                                <p class="text-xs text-slate-600 mb-3 leading-relaxed">
                                    {{ form.pakets[kode].keterangan || "-" }}
                                </p>

                                <div class="text-xl font-black text-slate-900 tabular-nums">
                                    {{ cardPriceLabel(kode) }}
                                    <span
                                        :class="kode === 'free' ? 'text-xs font-semibold text-blue-800 block mt-0.5' : 'text-xs font-normal text-slate-600'"
                                    >
                                        {{ cardCycleSuffix(kode) }}
                                    </span>
                                </div>

                                <div class="mt-3.5 pt-3 border-t border-slate-100 space-y-2.5 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold uppercase tracking-wide text-slate-700">Fitur Didapat</span>
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold tabular-nums">
                                            {{ liveMatrixFor(kode).included_count }}/{{ liveMatrixFor(kode).total_count }} Fitur
                                        </span>
                                    </div>

                                    <ul class="space-y-1.5">
                                        <li
                                            v-for="item in liveMatrixFor(kode).included"
                                            :key="`ov-inc-${kode}-${item.key}`"
                                            class="flex items-start gap-1.5 text-[11.5px] text-slate-800 leading-snug"
                                        >
                                            <Check class="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5 stroke-[2.5]" aria-hidden="true" />
                                            <span>{{ item.label }}</span>
                                        </li>
                                    </ul>

                                    <div v-if="liveMatrixFor(kode).excluded.length > 0" class="pt-2 border-t border-dashed border-slate-200 space-y-1.5">
                                        <span class="block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">
                                            Tidak Termasuk ({{ liveMatrixFor(kode).excluded.length }})
                                        </span>
                                        <ul class="space-y-1">
                                            <li
                                                v-for="item in liveMatrixFor(kode).excluded"
                                                :key="`ov-exc-${kode}-${item.key}`"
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
                                <span class="text-slate-600 font-medium tabular-nums">
                                    {{ packageStats[kode]?.lunas_aktif || 0 }}/{{ packageStats[kode]?.total || 0 }} akun
                                </span>
                                <span class="font-bold text-blue-700">
                                    Ubah Paket →
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Rekening Tujuan Transfer Pembayaran Manual -->
            <section class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <Landmark class="w-4 h-4 text-slate-700 shrink-0" aria-hidden="true" />
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Rekening Tujuan Transfer ({{ activeBankCount }} aktif dari {{ form.rekening.length }})
                            </h2>
                            <p class="text-xs text-slate-600">
                                Rekening aktif ditampilkan kepada pengguna sebelum mengunggah bukti transfer.
                            </p>
                        </div>
                    </div>

                    <button
                        v-if="form.rekening.length < 5"
                        type="button"
                        @click="addRekening"
                        class="inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-800 cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Tambah Rekening</span>
                    </button>
                </div>

                <div class="divide-y divide-slate-200 text-xs">
                    <div
                        v-for="(bank, bIdx) in form.rekening"
                        :key="`bank-${bIdx}`"
                        class="p-4 sm:px-5 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end"
                    >
                        <div class="sm:col-span-2 space-y-1">
                            <label :for="`bank-name-${bIdx}`" class="block font-semibold text-slate-800">
                                Bank <span class="text-rose-600">*</span>
                            </label>
                            <input
                                :id="`bank-name-${bIdx}`"
                                v-model="bank.bank"
                                type="text"
                                maxlength="30"
                                placeholder="BCA"
                                class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-bold uppercase focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                            />
                        </div>

                        <div class="sm:col-span-3 space-y-1">
                            <label :for="`bank-num-${bIdx}`" class="block font-semibold text-slate-800">
                                Nomor Rekening <span class="text-rose-600">*</span>
                            </label>
                            <input
                                :id="`bank-num-${bIdx}`"
                                v-model="bank.nomor"
                                type="text"
                                maxlength="40"
                                placeholder="8270958258"
                                class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-mono font-bold focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                            />
                        </div>

                        <div class="sm:col-span-4 space-y-1">
                            <label :for="`bank-holder-${bIdx}`" class="block font-semibold text-slate-800">
                                Atas Nama Pemilik <span class="text-rose-600">*</span>
                            </label>
                            <input
                                :id="`bank-holder-${bIdx}`"
                                v-model="bank.atas_nama"
                                type="text"
                                maxlength="100"
                                placeholder="Nama pemilik rekening"
                                class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900 font-semibold focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                            />
                        </div>

                        <div class="sm:col-span-3 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="bank.is_active = !bank.is_active"
                                :class="[
                                    'flex-1 sm:flex-initial h-10 px-3 rounded-lg border text-xs font-semibold cursor-pointer transition-colors',
                                    bank.is_active
                                        ? 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100'
                                        : 'bg-slate-100 border-slate-300 text-slate-700 hover:bg-slate-200',
                                ]"
                            >
                                {{ bank.is_active ? "Aktif" : "Nonaktif" }}
                            </button>

                            <button
                                v-if="form.rekening.length > 1"
                                type="button"
                                @click="removeRekening(bIdx)"
                                aria-label="Hapus rekening"
                                class="h-10 w-10 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-300 text-slate-600 hover:text-rose-700 flex items-center justify-center shrink-0 cursor-pointer"
                                title="Hapus rekening ini"
                            >
                                <Trash2 class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Bar Aksi Bawah (hanya muncul menonjol saat ada perubahan belum tersimpan) -->
            <div
                v-if="hasUnsavedChanges"
                class="p-4 rounded-xl bg-amber-50 border border-amber-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div class="flex items-center gap-2 text-xs text-amber-950 font-medium">
                    <AlertCircle class="w-4 h-4 text-amber-700 shrink-0" aria-hidden="true" />
                    <span>Ada perubahan konfigurasi yang belum disimpan ke sistem.</span>
                </div>
                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2">
                    <button
                        type="button"
                        @click="form.reset()"
                        :disabled="form.processing"
                        class="min-h-[38px] px-4 py-1.5 rounded-lg border border-amber-300 bg-white hover:bg-amber-100/50 text-xs font-semibold text-slate-800 cursor-pointer"
                    >
                        Batalkan Perubahan
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Save class="w-4 h-4" aria-hidden="true" />
                        <span>{{ form.processing ? "Menyimpan..." : "Simpan Pengaturan" }}</span>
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
