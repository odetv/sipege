<script setup>
import { computed, ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { formatTanggalWaktuRingkasWita } from "@/lib/utils";
import {
    Briefcase,
    Check,
    CheckSquare,
    ChevronDown,
    Download,
    Layers,
    Loader2,
    Lock,
    RotateCcw,
    Save,
    Search,
    ShieldCheck,
    Square,
    Upload,
    Users,
    X,
} from "lucide-vue-next";

const props = defineProps({
    config: {
        type: Object,
        default: () => ({ modules: {}, updated_at: null }),
    },
    defaults: {
        type: Object,
        default: () => ({ modules: {} }),
    },
    roleOptions: {
        type: Object,
        default: () => ({}),
    },
    paketOptions: {
        type: Object,
        default: () => ({}),
    },
    jabatanOptions: {
        type: Object,
        default: () => ({}),
    },
});

const allPaketKeys = computed(() => {
    const keys = Object.keys(props.paketOptions || {});
    return keys.length > 0 ? keys : ["free", "basic", "standart", "pro"];
});

function cloneModules(src) {
    const out = {};
    const mods = src?.modules || {};
    const fallbackPakets = ["free", "basic", "standart", "pro"];
    for (const [key, mod] of Object.entries(mods)) {
        const clonedActions = {};
        const modPakets = Array.isArray(mod.pakets) ? [...mod.pakets] : [...fallbackPakets];
        for (const [actKey, act] of Object.entries(mod.actions || {})) {
            clonedActions[actKey] = {
                key: actKey,
                label: act.label || actKey,
                enabled: act.enabled !== false,
                roles: Array.isArray(act.roles) ? [...act.roles] : ["superadmin"],
                pakets: Array.isArray(act.pakets) ? [...act.pakets] : [...modPakets],
                all_jabatan: Boolean(act.all_jabatan),
                jabatans: Array.isArray(act.jabatans) ? [...act.jabatans] : [],
            };
        }
        out[key] = {
            key,
            label: mod.label || key,
            description: mod.description || "",
            group: mod.group || "lainnya",
            superadmin_only: Boolean(mod.superadmin_only),
            roles: Array.isArray(mod.roles) ? [...mod.roles] : ["superadmin"],
            pakets: modPakets,
            all_jabatan: Boolean(mod.all_jabatan),
            jabatans: Array.isArray(mod.jabatans) ? [...mod.jabatans] : [],
            actions: clonedActions,
        };
    }
    return out;
}

const form = useForm({
    modules: cloneModules(props.config),
});

const activeGroup = ref("all");
const activeModuleKey = ref("");
const selectedPaketFocus = ref("all"); // 'all' atau kode paket ('free'|'basic'|'standart'|'pro')
const selectedJabatanFocus = ref("all"); // 'all' atau nama jabatan spesifik untuk quick toggle kolom jabatan
const searchQuery = ref("");
const openJabatanEditorKey = ref(null); // `${modKey}` atau `${modKey}::${actKey}`

const isResetting = ref(false);
const isImporting = ref(false);
const importInputRef = ref(null);
const resetConfirmOpen = ref(false);

const groupTabs = [
    { key: "all", label: "Semua Modul" },
    { key: "utama", label: "Utama" },
    { key: "operasional", label: "Operasional" },
    { key: "laporan", label: "Laporan" },
    { key: "arsip", label: "Arsip" },
    { key: "lainnya", label: "Lainnya" },
    { key: "sistem", label: "Platform Admin" },
];

const allRoleColumns = computed(() => {
    const entries = Object.entries(props.roleOptions || {});
    const order = ["administrator", "member", "guest", "superadmin"];
    return entries.sort((a, b) => {
        const ia = order.indexOf(a[0]);
        const ib = order.indexOf(b[0]);
        return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib);
    });
});

const roleShortLabelMap = {
    administrator: "Administrator",
    member: "Member",
    guest: "Guest",
    superadmin: "Superadmin",
};

const jabatanEntries = computed(() => Object.entries(props.jabatanOptions || {}));

const paketEntries = computed(() => {
    const entries = Object.entries(props.paketOptions || {});
    if (entries.length > 0) return entries;
    return [
        ["free", "Free (Trial)"],
        ["basic", "Basic"],
        ["standart", "Standart"],
        ["pro", "Pro"],
    ];
});

const paketShortLabelMap = {
    free: "Free",
    basic: "Basic",
    standart: "Std",
    pro: "Pro",
};

const allModulesArray = computed(() => Object.values(form.modules || {}));

const totalCapabilitiesCount = computed(() => {
    return allModulesArray.value.reduce((sum, mod) => {
        return sum + 1 + Object.keys(mod.actions || {}).length;
    }, 0);
});

const modulesInActiveGroup = computed(() => {
    return allModulesArray.value.filter((m) =>
        activeGroup.value === "all" ? true : m.group === activeGroup.value
    );
});

const filteredModules = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return modulesInActiveGroup.value.filter((mod) => {
        if (activeModuleKey.value && mod.key !== activeModuleKey.value) {
            return false;
        }
        if (!q) return true;
        const modMatch =
            String(mod.label || "").toLowerCase().includes(q) ||
            String(mod.description || "").toLowerCase().includes(q) ||
            String(mod.key || "").toLowerCase().includes(q);
        if (modMatch) return true;
        return Object.entries(mod.actions || {}).some(
            ([aKey, act]) =>
                aKey.toLowerCase().includes(q) ||
                String(act.label || "").toLowerCase().includes(q)
        );
    });
});

const groupCounts = computed(() => {
    const counts = { all: allModulesArray.value.length };
    for (const tab of groupTabs) {
        if (tab.key !== "all") {
            counts[tab.key] = allModulesArray.value.filter((m) => m.group === tab.key).length;
        }
    }
    return counts;
});

function selectGroup(groupKey) {
    activeGroup.value = groupKey;
    activeModuleKey.value = "";
}

function selectModuleJump(modKey) {
    activeModuleKey.value = activeModuleKey.value === modKey ? "" : modKey;
}

function hasRoleCapability(targetObj, mod, roleKey) {
    if (roleKey === "superadmin") return true;
    if (mod.superadmin_only) return false;
    return Array.isArray(targetObj.roles) && targetObj.roles.includes(roleKey);
}

function toggleModuleRole(modKey, roleKey) {
    const mod = form.modules[modKey];
    if (!mod || mod.superadmin_only || roleKey === "superadmin") return;

    const idx = mod.roles.indexOf(roleKey);
    if (idx === -1) {
        mod.roles.push(roleKey);
    } else {
        mod.roles.splice(idx, 1);
    }
}

function toggleActionRole(modKey, actKey, roleKey) {
    const mod = form.modules[modKey];
    const act = mod?.actions?.[actKey];
    if (!act || mod?.superadmin_only || roleKey === "superadmin") return;

    const idx = act.roles.indexOf(roleKey);
    if (idx === -1) {
        act.roles.push(roleKey);
    } else {
        act.roles.splice(idx, 1);
    }
}

function toggleActionEnabled(modKey, actKey) {
    const mod = form.modules[modKey];
    const act = mod?.actions?.[actKey];
    if (!act || mod?.superadmin_only) return;
    act.enabled = !act.enabled;
}

function toggleModuleAllJabatan(modKey) {
    const mod = form.modules[modKey];
    if (!mod || mod.superadmin_only) return;
    mod.all_jabatan = !mod.all_jabatan;
    if (mod.all_jabatan) {
        mod.jabatans = Object.keys(props.jabatanOptions || {});
    }
}

function toggleModuleJabatan(modKey, jabKey) {
    const mod = form.modules[modKey];
    if (!mod || mod.superadmin_only) return;
    if (mod.all_jabatan) {
        mod.all_jabatan = false;
        mod.jabatans = Object.keys(props.jabatanOptions || {});
    }
    const idx = mod.jabatans.indexOf(jabKey);
    if (idx === -1) {
        mod.jabatans.push(jabKey);
    } else {
        mod.jabatans.splice(idx, 1);
    }
}

function toggleActionAllJabatan(modKey, actKey) {
    const mod = form.modules[modKey];
    const act = mod?.actions?.[actKey];
    if (!act || mod?.superadmin_only) return;
    act.all_jabatan = !act.all_jabatan;
    if (act.all_jabatan) {
        act.jabatans = Object.keys(props.jabatanOptions || {});
    }
}

function toggleActionJabatan(modKey, actKey, jabKey) {
    const mod = form.modules[modKey];
    const act = mod?.actions?.[actKey];
    if (!act || mod?.superadmin_only) return;
    if (act.all_jabatan) {
        act.all_jabatan = false;
        act.jabatans = Object.keys(props.jabatanOptions || {});
    }
    const idx = act.jabatans.indexOf(jabKey);
    if (idx === -1) {
        act.jabatans.push(jabKey);
    } else {
        act.jabatans.splice(idx, 1);
    }
}

function syncActionsFromModule(modKey) {
    const mod = form.modules[modKey];
    if (!mod || mod.superadmin_only) return;
    for (const act of Object.values(mod.actions || {})) {
        act.roles = [...mod.roles];
        act.pakets = Array.isArray(mod.pakets) ? [...mod.pakets] : [...allPaketKeys.value];
        act.all_jabatan = Boolean(mod.all_jabatan);
        act.jabatans = [...mod.jabatans];
    }
}

function hasPaketCapability(targetObj, mod, paketKey) {
    if (mod.superadmin_only) return false;
    return Array.isArray(targetObj.pakets) && targetObj.pakets.includes(paketKey);
}

function toggleModulePaket(modKey, paketKey) {
    const mod = form.modules[modKey];
    if (!mod || mod.superadmin_only) return;
    if (!Array.isArray(mod.pakets)) mod.pakets = [...allPaketKeys.value];
    const idx = mod.pakets.indexOf(paketKey);
    if (idx === -1) {
        mod.pakets.push(paketKey);
    } else {
        mod.pakets.splice(idx, 1);
    }
}

function toggleActionPaket(modKey, actKey, paketKey) {
    const mod = form.modules[modKey];
    const act = mod?.actions?.[actKey];
    if (!act || mod?.superadmin_only) return;
    if (!Array.isArray(act.pakets)) act.pakets = [...allPaketKeys.value];
    const idx = act.pakets.indexOf(paketKey);
    if (idx === -1) {
        act.pakets.push(paketKey);
    } else {
        act.pakets.splice(idx, 1);
    }
}

function formatJabatanSummary(targetObj) {
    if (targetObj.all_jabatan) return "Semua Jabatan";
    const list = Array.isArray(targetObj.jabatans) ? targetObj.jabatans : [];
    if (list.length === 0) return "Tidak ada jabatan";
    if (list.length <= 2) return list.join(", ");
    return `${list[0]} +${list.length - 1} lainnya`;
}

function hasJabatanFocused(targetObj) {
    if (selectedJabatanFocus.value === "all") return true;
    return Boolean(targetObj.all_jabatan || targetObj.jabatans?.includes(selectedJabatanFocus.value));
}

function toggleJabatanPopover(editorKey) {
    openJabatanEditorKey.value = openJabatanEditorKey.value === editorKey ? null : editorKey;
}

function saveChanges() {
    form.put(route("admin.pengaturan.hak-akses.update"), {
        preserveScroll: true,
        onSuccess: (page) => {
            const fresh = page?.props?.config;
            if (fresh) {
                form.defaults({ modules: cloneModules(fresh) });
                form.reset();
            }
        },
    });
}

function confirmReset() {
    isResetting.value = true;
    router.post(
        route("admin.pengaturan.hak-akses.reset"),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = page?.props?.defaults || props.defaults;
                form.defaults({ modules: cloneModules(fresh) });
                form.reset();
                resetConfirmOpen.value = false;
            },
            onFinish: () => {
                isResetting.value = false;
            },
        }
    );
}

function triggerImportFile() {
    importInputRef.value?.click();
}

function handleImportFile(e) {
    const file = e.target?.files?.[0];
    if (!file) return;
    isImporting.value = true;
    router.post(
        route("admin.pengaturan.hak-akses.import"),
        { config_file: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = page?.props?.config;
                if (fresh) {
                    form.defaults({ modules: cloneModules(fresh) });
                    form.reset();
                }
            },
            onFinish: () => {
                isImporting.value = false;
                if (importInputRef.value) {
                    importInputRef.value.value = "";
                }
            },
        }
    );
}

function formatUpdatedAt(iso) {
    if (!iso) return "Default Sistem";
    return formatTanggalWaktuRingkasWita(iso, iso);
}
</script>

<template>
    <Head title="Hak Akses - SIPEGE" />

    <AppLayout
        title="Hak Akses"
        subtitle="Editor kapabilitas per role, jabatan, modul, dan tindakan sistem"
    >
        <div class="space-y-5 pb-16">
            <!-- Top Action Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <ShieldCheck class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg font-bold text-slate-900">
                                Hak Akses
                            </h1>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                {{ allModulesArray.length }} modul &bull; {{ totalCapabilitiesCount }} kapabilitas
                            </span>
                            <span
                                v-if="form.isDirty"
                                class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-900 border border-amber-300"
                            >
                                Belum disimpan
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Kelola langsung <strong>Akses Role</strong>, <strong>Akses Paket Langganan</strong>, dan <strong>Akses Jabatan</strong> untuk setiap modul serta tindakan.
                            <span class="text-slate-700 font-medium">&bull; Pembaruan: {{ formatUpdatedAt(config?.updated_at) }}</span>
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <input
                        ref="importInputRef"
                        type="file"
                        accept=".json,application/json"
                        class="hidden"
                        @change="handleImportFile"
                    />
                    <a
                        :href="route('admin.pengaturan.hak-akses.export')"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors"
                    >
                        <Download class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Export JSON</span>
                    </a>
                    <button
                        type="button"
                        @click="triggerImportFile"
                        :disabled="isImporting"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isImporting" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                        <Upload v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Import JSON</span>
                    </button>
                    <button
                        type="button"
                        @click="resetConfirmOpen = true"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Reset</span>
                    </button>
                    <button
                        type="button"
                        @click="saveChanges"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                        <Save v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ form.processing ? "Menyimpan..." : "Simpan Perubahan" }}</span>
                    </button>
                </div>
            </div>

            <!-- Filter & Search Bar (Tanpa Tab Role Terpisah) -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                    <ShieldCheck class="w-4 h-4 text-blue-600 shrink-0" aria-hidden="true" />
                    <span>
                        Menampilkan <strong class="text-slate-900 tabular-nums">{{ filteredModules.length }}</strong> modul
                        dalam satu matriks <strong>Akses Role</strong>, <strong>Akses Paket Langganan</strong>, dan <strong>Akses Jabatan</strong>.
                    </span>
                </div>

                <!-- Search, Paket & Jabatan Focus -->
                <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <select
                            v-model="selectedPaketFocus"
                            aria-label="Fokus atau toggle paket langganan tertentu"
                            class="w-full sm:w-auto min-w-0 h-9 px-3 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-800"
                        >
                            <option value="all">Semua Paket (Free - Pro)</option>
                            <option v-for="[pKey, pLabel] in paketEntries" :key="pKey" :value="pKey">
                                Fokus Paket: {{ pLabel }}
                            </option>
                        </select>
                    </div>

                    <div class="flex items-center gap-1.5 min-w-0">
                        <Briefcase class="w-4 h-4 text-slate-500 shrink-0 hidden sm:block" aria-hidden="true" />
                        <select
                            v-model="selectedJabatanFocus"
                            aria-label="Fokus atau toggle jabatan tertentu"
                            class="w-full sm:w-auto min-w-0 h-9 px-3 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-800"
                        >
                            <option value="all">Semua Jabatan (14)</option>
                            <option v-for="[jKey, jLabel] in jabatanEntries" :key="jKey" :value="jKey">
                                Fokus Jabatan: {{ jLabel }}
                            </option>
                        </select>
                    </div>

                    <div class="relative sm:w-64">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari kapabilitas / modul..."
                            class="w-full h-9 pl-9 pr-8 rounded-lg border border-slate-300 text-xs text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Bersihkan pencarian"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer"
                        >
                            <X class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <!-- Editor 2-Column Split Workbench -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Left Rail: Groups & Module Quick Jump -->
                <aside class="lg:col-span-3 xl:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden lg:sticky lg:top-4">
                    <div class="px-4 py-3 border-b border-slate-200 bg-slate-50 flex items-center gap-2">
                        <Layers class="w-4 h-4 text-slate-600" aria-hidden="true" />
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                            Kategori Modul
                        </span>
                    </div>

                    <nav aria-label="Kategori Modul Hak Akses" class="divide-y divide-slate-100">
                        <button
                            v-for="tab in groupTabs"
                            :key="`grp-${tab.key}`"
                            type="button"
                            @click="selectGroup(tab.key)"
                            :class="[
                                'w-full px-4 py-2.5 text-left text-xs font-semibold flex items-center justify-between transition-colors cursor-pointer',
                                activeGroup === tab.key
                                    ? 'bg-blue-50 text-blue-800 border-l-2 border-l-blue-600'
                                    : 'text-slate-700 hover:bg-slate-50',
                            ]"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                class="px-1.5 py-0.5 rounded text-[10.5px] font-bold tabular-nums"
                                :class="activeGroup === tab.key ? 'bg-blue-100 text-blue-900' : 'bg-slate-100 text-slate-600'"
                            >
                                {{ groupCounts[tab.key] || 0 }}
                            </span>
                        </button>
                    </nav>

                    <!-- Quick Jump Modul dalam Grup Aktif -->
                    <div class="border-t border-slate-200 px-4 py-2.5 bg-slate-50/70">
                        <p class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-2">
                            Lompat ke Modul
                        </p>
                        <div class="space-y-1 max-h-64 overflow-y-auto pr-1">
                            <button
                                v-for="m in modulesInActiveGroup"
                                :key="`jump-${m.key}`"
                                type="button"
                                @click="selectModuleJump(m.key)"
                                :class="[
                                    'w-full px-2.5 py-1.5 rounded-md text-left text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer',
                                    activeModuleKey === m.key
                                        ? 'bg-slate-900 text-white font-semibold'
                                        : 'text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                <span class="truncate">{{ m.label }}</span>
                                <Lock v-if="m.superadmin_only" class="w-3 h-3 shrink-0 opacity-70" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </aside>

                <!-- Right Capabilities Matrix Table -->
                <div class="lg:col-span-9 xl:col-span-10 bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600">
                                    <th rowspan="2" class="py-2.5 px-4 align-middle border-r border-slate-200/80 min-w-[260px]">
                                        Modul &amp; Kapabilitas Tindakan
                                    </th>
                                    <th :colspan="allRoleColumns.length" class="py-2 px-3 text-center border-b border-r border-slate-200/80 bg-slate-100/70 text-slate-800">
                                        Akses Role
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-3 text-left align-middle border-r border-slate-200/80 whitespace-nowrap">
                                        {{
                                            selectedPaketFocus === "all"
                                                ? "Akses Paket Langganan"
                                                : `Paket: ${paketOptions[selectedPaketFocus] || selectedPaketFocus}`
                                        }}
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-3 align-middle border-r border-slate-200/80 min-w-[185px]">
                                        {{
                                            selectedJabatanFocus === "all"
                                                ? "Akses Jabatan"
                                                : `Jabatan: ${selectedJabatanFocus}`
                                        }}
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-3 text-center align-middle whitespace-nowrap w-24">
                                        Status
                                    </th>
                                </tr>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase tracking-wide text-slate-600">
                                    <th
                                        v-for="[rKey, rLabel] in allRoleColumns"
                                        :key="`hdr-${rKey}`"
                                        class="py-2 px-2 text-center whitespace-nowrap border-r border-slate-200/70"
                                        :title="rKey === 'superadmin' ? 'Role Superadmin selalu memiliki akses penuh' : `Akses untuk role ${rLabel}`"
                                    >
                                        <span class="inline-flex items-center justify-center gap-1">
                                            <Lock v-if="rKey === 'superadmin'" class="w-2.5 h-2.5 text-slate-400" aria-hidden="true" />
                                            <span>{{ roleShortLabelMap[rKey] || rLabel }}</span>
                                        </span>
                                    </th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-200 text-xs">
                                <tr v-if="filteredModules.length === 0">
                                    <td :colspan="allRoleColumns.length + 4" class="py-12 text-center text-slate-500">
                                        Tidak ada modul atau kapabilitas yang cocok dengan pencarian Anda.
                                    </td>
                                </tr>

                                <template v-for="mod in filteredModules" :key="mod.key">
                                    <!-- Baris Induk Modul -->
                                    <tr class="bg-slate-50/70">
                                        <td class="py-3 px-4 align-top">
                                            <div class="flex items-start justify-between gap-2">
                                                <div>
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="font-extrabold text-sm text-slate-900">
                                                            {{ mod.label }}
                                                        </span>
                                                        <span class="px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-700 font-mono text-[10px]">
                                                            {{ mod.key }}
                                                        </span>
                                                        <span
                                                            v-if="mod.superadmin_only"
                                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                                        >
                                                            <Lock class="w-2.5 h-2.5" aria-hidden="true" />
                                                            Superadmin Only
                                                        </span>
                                                    </div>
                                                    <p class="text-[11px] text-slate-600 mt-0.5">
                                                        {{ mod.description }}
                                                    </p>
                                                </div>

                                                <div v-if="!mod.superadmin_only" class="flex items-center gap-1 shrink-0">
                                                    <button
                                                        type="button"
                                                        @click="syncActionsFromModule(mod.key)"
                                                        class="px-2 py-1 rounded border border-slate-200 bg-white hover:bg-slate-100 text-[10.5px] font-semibold text-slate-700 cursor-pointer whitespace-nowrap"
                                                        title="Terapkan role &amp; jabatan modul ini ke semua tindakannya"
                                                    >
                                                        Salin ke Tindakan
                                                    </button>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Akses Role (Semua Role Langsung Ditampilkan sebagai Kolom) -->
                                        <td
                                            v-for="[rKey] in allRoleColumns"
                                            :key="`mod-${mod.key}-${rKey}`"
                                            class="py-3 px-2 text-center align-middle"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="hasRoleCapability(mod, mod, rKey)"
                                                :disabled="mod.superadmin_only || rKey === 'superadmin'"
                                                @change="toggleModuleRole(mod.key, rKey)"
                                                :aria-label="`Izin modul ${mod.label} untuk ${rKey}`"
                                                :title="rKey === 'superadmin' ? 'Superadmin selalu memiliki akses penuh' : ''"
                                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer disabled:opacity-55 disabled:cursor-not-allowed"
                                            />
                                        </td>

                                        <!-- Paket Langganan Scope (Modul) -->
                                        <td class="py-3 px-3 align-middle whitespace-nowrap">
                                            <span v-if="mod.superadmin_only" class="text-[11px] text-slate-500 italic">
                                                Platform
                                            </span>
                                            <template v-else-if="selectedPaketFocus !== 'all'">
                                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        :checked="hasPaketCapability(mod, mod, selectedPaketFocus)"
                                                        @change="toggleModulePaket(mod.key, selectedPaketFocus)"
                                                        class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer"
                                                    />
                                                    <span class="text-[11px] font-semibold text-slate-700">
                                                        {{ hasPaketCapability(mod, mod, selectedPaketFocus) ? "Ya" : "Tidak" }}
                                                    </span>
                                                </label>
                                            </template>
                                            <div v-else class="inline-flex items-center gap-1">
                                                <button
                                                    v-for="[pKey, pLabel] in paketEntries"
                                                    :key="`mp-${mod.key}-${pKey}`"
                                                    type="button"
                                                    :title="`${pLabel}: ${hasPaketCapability(mod, mod, pKey) ? 'Diizinkan' : 'Dibatasi'}`"
                                                    :aria-pressed="hasPaketCapability(mod, mod, pKey)"
                                                    @click="toggleModulePaket(mod.key, pKey)"
                                                    :class="[
                                                        'px-1.5 py-0.5 rounded text-[10.5px] font-bold border transition-colors cursor-pointer',
                                                        hasPaketCapability(mod, mod, pKey)
                                                            ? pKey === 'pro'
                                                                ? 'bg-indigo-50 text-indigo-800 border-indigo-300'
                                                                : pKey === 'standart'
                                                                  ? 'bg-blue-50 text-blue-800 border-blue-300'
                                                                  : pKey === 'basic'
                                                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                                                    : 'bg-amber-50 text-amber-900 border-amber-300'
                                                            : 'bg-white text-slate-400 border-slate-200 hover:text-slate-600',
                                                    ]"
                                                >
                                                    {{ paketShortLabelMap[pKey] || pKey }}
                                                </button>
                                            </div>
                                        </td>

                                        <!-- Jabatan Scope (Modul) -->
                                        <td class="py-3 px-4 align-middle relative">
                                            <span v-if="mod.superadmin_only" class="text-[11px] text-slate-500 italic">
                                                Khusus Superadmin
                                            </span>
                                            <template v-else-if="selectedJabatanFocus !== 'all'">
                                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        :checked="hasJabatanFocused(mod)"
                                                        @change="toggleModuleJabatan(mod.key, selectedJabatanFocus)"
                                                        class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600 cursor-pointer"
                                                    />
                                                    <span class="text-[11px] font-medium text-slate-700">
                                                        {{ hasJabatanFocused(mod) ? "Diizinkan" : "Ditolak" }}
                                                    </span>
                                                </label>
                                            </template>
                                            <template v-else>
                                                <button
                                                    type="button"
                                                    @click="toggleJabatanPopover(mod.key)"
                                                    class="inline-flex items-center justify-between gap-2 w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                                >
                                                    <span class="truncate">{{ formatJabatanSummary(mod) }}</span>
                                                    <ChevronDown class="w-3.5 h-3.5 text-slate-500 shrink-0" aria-hidden="true" />
                                                </button>

                                                <div
                                                    v-if="openJabatanEditorKey === mod.key"
                                                    class="mt-1.5 p-3 rounded-xl border border-slate-200 bg-white shadow-lg space-y-2 z-20 relative"
                                                >
                                                    <div class="flex items-center justify-between pb-1.5 border-b border-slate-100">
                                                        <label class="inline-flex items-center gap-1.5 font-bold text-[11px] text-slate-900 cursor-pointer">
                                                            <input
                                                                type="checkbox"
                                                                :checked="mod.all_jabatan"
                                                                @change="toggleModuleAllJabatan(mod.key)"
                                                                class="h-3.5 w-3.5 rounded border-slate-300 text-blue-600"
                                                            />
                                                            <span>Semua Jabatan</span>
                                                        </label>
                                                        <button
                                                            type="button"
                                                            @click="openJabatanEditorKey = null"
                                                            class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                                        >
                                                            Selesai
                                                        </button>
                                                    </div>
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 max-h-44 overflow-y-auto">
                                                        <label
                                                            v-for="[jKey, jLabel] in jabatanEntries"
                                                            :key="`mj-${mod.key}-${jKey}`"
                                                            class="inline-flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer py-0.5"
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                :checked="mod.all_jabatan || mod.jabatans.includes(jKey)"
                                                                @change="toggleModuleJabatan(mod.key, jKey)"
                                                                class="h-3.5 w-3.5 rounded border-slate-300 text-emerald-600"
                                                            />
                                                            <span class="truncate">{{ jLabel }}</span>
                                                        </label>
                                                    </div>
                                                </div>
                                            </template>
                                        </td>

                                        <!-- Status Modul -->
                                        <td class="py-3 px-3 text-center align-middle whitespace-nowrap">
                                            <span
                                                v-if="mod.superadmin_only"
                                                class="px-2 py-0.5 rounded text-[10.5px] font-bold bg-slate-200 text-slate-700"
                                            >
                                                Terkunci
                                            </span>
                                            <span v-else class="text-[11px] font-medium text-slate-500 tabular-nums">
                                                {{ Object.keys(mod.actions || {}).length }} aksi
                                            </span>
                                        </td>
                                    </tr>

                                    <!-- Baris Tindakan (Indented WP Capability Rows) -->
                                    <tr
                                        v-for="(act, actKey) in mod.actions"
                                        :key="`${mod.key}-${actKey}`"
                                        :class="[
                                            'transition-colors',
                                            !act.enabled ? 'bg-slate-50/40 opacity-65' : 'hover:bg-blue-50/20',
                                        ]"
                                    >
                                        <td class="py-2.5 pl-8 pr-4 align-middle">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-slate-400 select-none">&#8627;</span>
                                                <span
                                                    :class="[
                                                        'px-1.5 py-0.5 rounded text-[9.5px] font-bold uppercase tracking-wide border shrink-0',
                                                        actKey.startsWith('menu_')
                                                            ? 'bg-blue-50 text-blue-800 border-blue-200'
                                                            : actKey.startsWith('tab_')
                                                              ? 'bg-indigo-50 text-indigo-800 border-indigo-200'
                                                              : 'bg-slate-100 text-slate-600 border-slate-200',
                                                    ]"
                                                >
                                                    {{ actKey.startsWith("menu_") ? "Halaman" : actKey.startsWith("tab_") ? "Tab" : "Tindakan" }}
                                                </span>
                                                <span class="font-medium text-slate-800">{{ act.label }}</span>
                                                <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                                    {{ mod.key }}.{{ actKey }}
                                                </code>
                                            </div>
                                        </td>

                                        <!-- Akses Role (Semua Role Langsung Ditampilkan sebagai Kolom) -->
                                        <td
                                            v-for="[rKey] in allRoleColumns"
                                            :key="`act-${mod.key}-${actKey}-${rKey}`"
                                            class="py-2.5 px-2 text-center align-middle"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="rKey === 'superadmin' ? true : (act.enabled && hasRoleCapability(act, mod, rKey))"
                                                :disabled="mod.superadmin_only || rKey === 'superadmin' || !act.enabled"
                                                @change="toggleActionRole(mod.key, actKey, rKey)"
                                                :aria-label="`Tindakan ${act.label} pada ${mod.label} untuk ${rKey}`"
                                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                                            />
                                        </td>

                                        <!-- Paket Langganan Scope (Tindakan) -->
                                        <td class="py-2.5 px-3 align-middle whitespace-nowrap">
                                            <span v-if="mod.superadmin_only" class="text-[11px] text-slate-400 italic">
                                                Platform
                                            </span>
                                            <span v-else-if="!act.enabled" class="text-[11px] text-slate-400">
                                                -
                                            </span>
                                            <template v-else-if="selectedPaketFocus !== 'all'">
                                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        :checked="hasPaketCapability(act, mod, selectedPaketFocus)"
                                                        @change="toggleActionPaket(mod.key, actKey, selectedPaketFocus)"
                                                        class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer"
                                                    />
                                                    <span class="text-[11px] text-slate-700">
                                                        {{ hasPaketCapability(act, mod, selectedPaketFocus) ? "Ya" : "Tidak" }}
                                                    </span>
                                                </label>
                                            </template>
                                            <div v-else class="inline-flex items-center gap-1">
                                                <button
                                                    v-for="[pKey, pLabel] in paketEntries"
                                                    :key="`ap-${mod.key}-${actKey}-${pKey}`"
                                                    type="button"
                                                    :title="`${pLabel}: ${hasPaketCapability(act, mod, pKey) ? 'Diizinkan' : 'Dibatasi'}`"
                                                    :aria-pressed="hasPaketCapability(act, mod, pKey)"
                                                    @click="toggleActionPaket(mod.key, actKey, pKey)"
                                                    :class="[
                                                        'px-1.5 py-0.5 rounded text-[10px] font-bold border transition-colors cursor-pointer',
                                                        hasPaketCapability(act, mod, pKey)
                                                            ? pKey === 'pro'
                                                                ? 'bg-indigo-50 text-indigo-800 border-indigo-300'
                                                                : pKey === 'standart'
                                                                  ? 'bg-blue-50 text-blue-800 border-blue-300'
                                                                  : pKey === 'basic'
                                                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                                                    : 'bg-amber-50 text-amber-900 border-amber-300'
                                                            : 'bg-white text-slate-400 border-slate-200 hover:text-slate-600',
                                                    ]"
                                                >
                                                    {{ paketShortLabelMap[pKey] || pKey }}
                                                </button>
                                            </div>
                                        </td>

                                        <!-- Jabatan Scope (Tindakan) -->
                                        <td class="py-2.5 px-4 align-middle relative">
                                            <span v-if="mod.superadmin_only" class="text-[11px] text-slate-400 italic">
                                                Superadmin
                                            </span>
                                            <span v-else-if="!act.enabled" class="text-[11px] text-rose-700 font-medium">
                                                Dinonaktifkan global
                                            </span>
                                            <template v-else-if="selectedJabatanFocus !== 'all'">
                                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        :checked="hasJabatanFocused(act)"
                                                        @change="toggleActionJabatan(mod.key, actKey, selectedJabatanFocus)"
                                                        class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600 cursor-pointer"
                                                    />
                                                    <span class="text-[11px] text-slate-700">
                                                        {{ hasJabatanFocused(act) ? "Diizinkan" : "Ditolak" }}
                                                    </span>
                                                </label>
                                            </template>
                                            <template v-else>
                                                <button
                                                    type="button"
                                                    @click="toggleJabatanPopover(`${mod.key}::${actKey}`)"
                                                    class="inline-flex items-center justify-between gap-2 w-full px-2.5 py-1 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-medium text-slate-700 cursor-pointer"
                                                >
                                                    <span class="truncate">{{ formatJabatanSummary(act) }}</span>
                                                    <ChevronDown class="w-3 h-3 text-slate-400 shrink-0" aria-hidden="true" />
                                                </button>

                                                <div
                                                    v-if="openJabatanEditorKey === `${mod.key}::${actKey}`"
                                                    class="mt-1.5 p-3 rounded-xl border border-slate-200 bg-white shadow-lg space-y-2 z-20 relative"
                                                >
                                                    <div class="flex items-center justify-between pb-1.5 border-b border-slate-100">
                                                        <label class="inline-flex items-center gap-1.5 font-bold text-[11px] text-slate-900 cursor-pointer">
                                                            <input
                                                                type="checkbox"
                                                                :checked="act.all_jabatan"
                                                                @change="toggleActionAllJabatan(mod.key, actKey)"
                                                                class="h-3.5 w-3.5 rounded border-slate-300 text-blue-600"
                                                            />
                                                            <span>Semua Jabatan</span>
                                                        </label>
                                                        <button
                                                            type="button"
                                                            @click="openJabatanEditorKey = null"
                                                            class="text-[11px] font-semibold text-blue-600 hover:underline cursor-pointer"
                                                        >
                                                            Selesai
                                                        </button>
                                                    </div>
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 max-h-44 overflow-y-auto">
                                                        <label
                                                            v-for="[jKey, jLabel] in jabatanEntries"
                                                            :key="`aj-${mod.key}-${actKey}-${jKey}`"
                                                            class="inline-flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer py-0.5"
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                :checked="act.all_jabatan || act.jabatans.includes(jKey)"
                                                                @change="toggleActionJabatan(mod.key, actKey, jKey)"
                                                                class="h-3.5 w-3.5 rounded border-slate-300 text-emerald-600"
                                                            />
                                                            <span class="truncate">{{ jLabel }}</span>
                                                        </label>
                                                    </div>
                                                </div>
                                            </template>
                                        </td>

                                        <!-- Global Action Toggle -->
                                        <td class="py-2.5 px-3 text-center align-middle whitespace-nowrap">
                                            <span v-if="mod.superadmin_only" class="text-[11px] text-slate-400">
                                                Aktif
                                            </span>
                                            <button
                                                v-else
                                                type="button"
                                                @click="toggleActionEnabled(mod.key, actKey)"
                                                :class="[
                                                    'px-2 py-0.5 rounded text-[10.5px] font-bold border transition-colors cursor-pointer',
                                                    act.enabled
                                                        ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                                                        : 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100',
                                                ]"
                                            >
                                                {{ act.enabled ? "Aktif" : "Nonaktif" }}
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Reset -->
        <Teleport to="body">
            <div
                v-if="resetConfirmOpen"
                role="dialog"
                aria-modal="true"
                class="fixed inset-0 z-[99990] flex items-center justify-center p-4 bg-slate-950/60"
                @click.self="resetConfirmOpen = false"
            >
                <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 p-6 shadow-lg space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-xl bg-amber-100 text-amber-800 shrink-0">
                            <RotateCcw class="w-5 h-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                Reset Hak Akses ke Default?
                            </h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Seluruh penyesuaian role, jabatan, dan tindakan pada matriks Hak Akses akan dikembalikan ke aturan bawaan sistem SIPEGE.
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="resetConfirmOpen = false"
                            class="w-full sm:w-auto min-h-[38px] px-3.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmReset"
                            :disabled="isResetting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 min-h-[38px] px-4 py-1.5 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isResetting" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                            <span>Ya, Reset Default</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
