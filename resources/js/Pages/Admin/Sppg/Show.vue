<script setup>
import { ref, computed, nextTick } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DashboardNavTabs from "@/Pages/Dashboard/Partials/DashboardNavTabs.vue";
import DashboardUnitTab from "@/Pages/Dashboard/Partials/DashboardUnitTab.vue";
import DashboardYayasanTab from "@/Pages/Dashboard/Partials/DashboardYayasanTab.vue";
import DashboardMitraTab from "@/Pages/Dashboard/Partials/DashboardMitraTab.vue";
import DashboardProfileTab from "@/Pages/Dashboard/Partials/DashboardProfileTab.vue";
import DashboardPengawasTab from "@/Pages/Dashboard/Partials/DashboardPengawasTab.vue";
import DashboardMapTab from "@/Pages/Dashboard/Partials/DashboardMapTab.vue";
import { ArrowLeft, Building2, UserCheck, KeyRound, Check, Copy } from "lucide-vue-next";

const props = defineProps({
    unitSppg: {
        type: Object,
        required: true,
    },
    kepalaUser: {
        type: Object,
        default: null,
    },
    pengawasGizi: {
        type: Object,
        default: null,
    },
    pengawasKeuangan: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    eligibleUsers: {
        type: Array,
        default: () => [],
    },
    statusOptions: {
        type: Array,
        default: () => [],
    },
});

const activeTab = ref("overview");
const mapTabRef = ref(null);
const actionLoading = ref(null);
const copiedId = ref(false);

const safeKepalaUser = computed(() => props.kepalaUser || {});

const fullName = computed(() => {
    const u = safeKepalaUser.value;
    if (!u || !u.nama) return "Belum Ditentukan";
    const parts = [];
    if (u.gelar_depan) parts.push(String(u.gelar_depan).trim());
    parts.push(String(u.nama).trim());
    let nameStr = parts.join(" ");
    if (u.gelar_belakang) {
        nameStr += ", " + String(u.gelar_belakang).trim();
    }
    return nameStr;
});

const userInitials = computed(() => {
    const name = safeKepalaUser.value.nama || safeKepalaUser.value.name;
    if (!name) return "KS";
    const words = String(name).trim().split(" ");
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return String(name).substring(0, 2).toUpperCase();
});

const domisiliFullAddress = computed(() => {
    const u = safeKepalaUser.value;
    const pos = u.kode_pos_domisili;
    const wilayah = [
        u.desa_kelurahan_domisili ? `Desa/Kelurahan ${u.desa_kelurahan_domisili}` : "",
        u.kecamatan_domisili ? `Kecamatan ${u.kecamatan_domisili}` : "",
        u.kabupaten_domisili ? `Kabupaten/Kota ${u.kabupaten_domisili}` : "",
        u.provinsi_domisili
            ? `Provinsi ${u.provinsi_domisili}${pos ? ` (${pos})` : ""}`
            : pos
              ? `(${pos})`
              : "",
    ]
        .filter(Boolean)
        .join(", ");

    if (u.alamat_lengkap_domisili) {
        return `${u.alamat_lengkap_domisili}, ${wilayah}`;
    }
    return wilayah;
});

const unitFullAddress = computed(() => {
    const unit = props.unitSppg;
    if (!unit) return "";
    const wilayah = [
        unit.desa_kelurahan ? `Desa/Kelurahan ${unit.desa_kelurahan}` : "",
        unit.kecamatan ? `Kecamatan ${unit.kecamatan}` : "",
        unit.kabupaten ? `Kabupaten/Kota ${unit.kabupaten}` : "",
        unit.provinsi
            ? `Provinsi ${unit.provinsi}${unit.kode_pos ? ` (${unit.kode_pos})` : ""}`
            : unit.kode_pos
              ? `(${unit.kode_pos})`
              : "",
    ]
        .filter(Boolean)
        .join(", ");

    if (unit.alamat_lengkap) {
        return `${unit.alamat_lengkap}, ${wilayah}`;
    }
    return wilayah;
});

function switchTab(tab) {
    activeTab.value = tab;
    nextTick(() => {
        setTimeout(() => {
            window.dispatchEvent(new Event("resize"));
            if (tab === "maps" && mapTabRef.value?.refreshMap) {
                mapTabRef.value.refreshMap();
            }
        }, 150);
    });
}

function copyUnitCode() {
    const code = props.unitSppg?.id_sppg;
    if (!code || typeof navigator === "undefined" || !navigator.clipboard) return;
    navigator.clipboard.writeText(String(code)).then(() => {
        copiedId.value = true;
        setTimeout(() => {
            copiedId.value = false;
        }, 1600);
    });
}

function syncKepalaSppg() {
    actionLoading.value = "sync";
    router.post(
        route("admin.sppg.sync-kepala-sppg", props.unitSppg.uuid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionLoading.value = null;
            },
        }
    );
}

function regenerateTokens() {
    actionLoading.value = "token";
    router.post(
        route("admin.sppg.regenerate-tokens", props.unitSppg.uuid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionLoading.value = null;
            },
        }
    );
}

function statusBadgeClass(status) {
    const s = String(status || "").toLowerCase();
    if (s === "operasional") return "bg-emerald-50 text-emerald-800 border-emerald-200";
    if (s.includes("belum")) return "bg-slate-100 text-slate-700 border-slate-200";
    if (s.includes("suspend")) return "bg-amber-50 text-amber-800 border-amber-200";
    return "bg-rose-50 text-rose-800 border-rose-200";
}
</script>

<template>
    <Head :title="`Kelola ${unitSppg.nama} - SIPEGE`" />

    <AppLayout
        :title="unitSppg.nama"
        subtitle="Kelola rincian unit SPPG, Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, dan geospasial"
    >
        <div class="space-y-6 pb-16">
            <!-- Header Navigasi & Identitas Ringkas Unit -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Building2 class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg font-bold text-slate-900 truncate">
                                {{ unitSppg.nama }}
                            </h1>
                            <button
                                type="button"
                                @click="copyUnitCode"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 font-mono text-xs font-semibold text-slate-700 cursor-pointer"
                                title="Salin ID SPPG"
                            >
                                <span>{{ unitSppg.id_sppg }}</span>
                                <Check v-if="copiedId" class="w-3 h-3 text-emerald-600" aria-hidden="true" />
                                <Copy v-else class="w-3 h-3 text-slate-500" aria-hidden="true" />
                            </button>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border"
                                :class="statusBadgeClass(unitSppg.status)"
                            >
                                {{ unitSppg.status || "Operasional" }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600">
                            Rincian unit SPPG, Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, dan geospasial.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap shrink-0">
                    <Link
                        :href="route('admin.sppg.index')"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors"
                    >
                        <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Kembali</span>
                    </Link>
                    <button
                        type="button"
                        @click="syncKepalaSppg"
                        :disabled="actionLoading === 'sync'"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs cursor-pointer disabled:opacity-50"
                    >
                        <UserCheck class="w-3.5 h-3.5 text-blue-600" aria-hidden="true" />
                        <span>Sync Kepala SPPG</span>
                    </button>
                    <button
                        type="button"
                        @click="regenerateTokens"
                        :disabled="actionLoading === 'token'"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        <KeyRound class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Rotasi Token</span>
                    </button>
                </div>
            </div>

            <!-- Tab Serupa Dashboard Pengguna -->
            <DashboardNavTabs
                v-model:activeTab="activeTab"
                :is-perseorangan="unitSppg?.jenis_legalitas === 'Perseorangan'"
                @tab-change="switchTab"
            />

            <DashboardUnitTab
                v-show="activeTab === 'overview'"
                :unit-sppg="unitSppg"
                :submit-url="route('admin.sppg.update', unitSppg.uuid)"
                :status-options="statusOptions"
            />

            <DashboardYayasanTab
                v-show="activeTab === 'yayasan' && unitSppg?.jenis_legalitas !== 'Perseorangan'"
                :unit-sppg="unitSppg"
                :submit-url="route('admin.sppg.yayasan.update', unitSppg.uuid)"
            />

            <DashboardMitraTab
                v-show="activeTab === 'mitra'"
                :unit-sppg="unitSppg"
                :submit-url="route('admin.sppg.mitra.update', unitSppg.uuid)"
            />

            <DashboardProfileTab
                v-show="activeTab === 'profile'"
                :user="safeKepalaUser"
                :full-name="fullName"
                :user-initials="userInitials"
                :domisili-full-address="domisiliFullAddress"
                :submit-url="route('admin.sppg.kepala.update', unitSppg.uuid)"
                :allow-assign-user="true"
                :eligible-users="eligibleUsers"
                :assign-url="route('admin.sppg.kepala.update', unitSppg.uuid)"
            />

            <DashboardPengawasTab
                v-show="activeTab === 'pengawas_gizi'"
                title="Pengawas Gizi"
                role="Pengawas Gizi"
                type="gizi"
                :petugas="pengawasGizi"
                :unit-sppg="unitSppg"
                :can-manage-superadmin="true"
                :eligible-users="eligibleUsers"
                :assign-url="route('admin.sppg.pengawas.update', { unitSppg: unitSppg.uuid, type: 'gizi' })"
            />

            <DashboardPengawasTab
                v-show="activeTab === 'pengawas_keuangan'"
                title="Pengawas Keuangan"
                role="Pengawas Keuangan"
                type="keuangan"
                :petugas="pengawasKeuangan"
                :unit-sppg="unitSppg"
                :can-manage-superadmin="true"
                :eligible-users="eligibleUsers"
                :assign-url="route('admin.sppg.pengawas.update', { unitSppg: unitSppg.uuid, type: 'keuangan' })"
            />

            <DashboardMapTab
                v-show="activeTab === 'maps'"
                ref="mapTabRef"
                :user="safeKepalaUser"
                :unit-sppg="unitSppg"
                :kelompok-list="kelompokList"
                :full-name="fullName"
                :domisili-full-address="domisiliFullAddress"
                :unit-full-address="unitFullAddress"
            />
        </div>
    </AppLayout>
</template>
