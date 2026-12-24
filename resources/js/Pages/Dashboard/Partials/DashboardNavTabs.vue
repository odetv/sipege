<script setup>
import { Building2, User, Map, Landmark, Handshake } from "lucide-vue-next";
import { usePermissions } from "@/Services/permissions";

const { can } = usePermissions();

defineProps({
    activeTab: {
        type: String,
        required: true,
    },
    isPerseorangan: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:activeTab", "tabChange"]);

function selectTab(tab) {
    emit("update:activeTab", tab);
    emit("tabChange", tab);
}
</script>

<template>
    <div
        role="tablist"
        aria-label="Tab Informasi Dashboard SPPG"
        class="flex items-center justify-start gap-2 border-b border-slate-200 pb-2 overflow-x-auto mb-6"
    >
        <button
            v-if="can('dashboard', 'tab_overview')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'overview'"
            @click="selectTab('overview')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'overview'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <Building2 class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Unit SPPG</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_yayasan') && !isPerseorangan"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'yayasan'"
            @click="selectTab('yayasan')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'yayasan'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <Landmark class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Yayasan</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_mitra')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'mitra'"
            @click="selectTab('mitra')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'mitra'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <Handshake class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Mitra</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_profile')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'profile'"
            @click="selectTab('profile')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'profile'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <User class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Kepala SPPG</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_pengawas_gizi')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'pengawas_gizi'"
            @click="selectTab('pengawas_gizi')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'pengawas_gizi'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <User class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Pengawas Gizi</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_pengawas_keuangan')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'pengawas_keuangan'"
            @click="selectTab('pengawas_keuangan')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'pengawas_keuangan'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <User class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Data Pengawas Keuangan</span>
        </button>

        <button
            v-if="can('dashboard', 'tab_maps')"
            type="button"
            role="tab"
            :aria-selected="activeTab === 'maps'"
            @click="selectTab('maps')"
            :class="[
                'px-3.5 py-2.5 sm:px-4 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer flex items-center justify-start text-left gap-2 shrink-0 whitespace-nowrap',
                activeTab === 'maps'
                    ? 'bg-white text-blue-700 border border-slate-300'
                    : 'text-slate-700 hover:text-slate-900 hover:bg-white/70',
            ]"
        >
            <Map class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>Peta &amp; Geospasial</span>
        </button>
    </div>
</template>
