<script setup>
import { ref, nextTick, watch, onMounted, onBeforeUnmount } from "vue";
import { usePage } from "@inertiajs/vue3";
import Sidebar from "./Partials/Sidebar.vue";
import Header from "./Partials/Header.vue";
import Footer from "./Partials/Footer.vue";
import SystemWarningsModal from "@/Components/SystemWarningsModal.vue";
import MissingLogoWarningModal from "@/Components/MissingLogoWarningModal.vue";
import SuperadminAccessWarningModal from "@/Components/SuperadminAccessWarningModal.vue";
import ImpersonationBanner from "@/Components/ImpersonationBanner.vue";
import PageRouteSkeleton from "@/Components/Skeletons/PageRouteSkeleton.vue";
import { syncResolvedLogos } from "@/Services/unitLogoResolver";
import { syncKopConfigForUnit } from "@/Services/kopDokumenHelper";
import {
    isRouteNavigating,
    navigatingTargetPath,
    navigatingTargetSearch,
    activeAppLayoutCount,
} from "@/Services/navigationSkeletonState";

function handleGlobalEscape(e) {
    if (e.key === "Escape" && isMobileSidebarOpen.value) {
        closeMobileSidebar();
    }
}

onMounted(() => {
    activeAppLayoutCount.value++;
    document.addEventListener("keydown", handleGlobalEscape);
});

onBeforeUnmount(() => {
    activeAppLayoutCount.value = Math.max(0, activeAppLayoutCount.value - 1);
    document.removeEventListener("keydown", handleGlobalEscape);
});

const page = usePage();
watch(
    () => page.props.resolvedLogos,
    (logos) => {
        if (logos && typeof logos === "object") {
            syncResolvedLogos(logos);
        }
    },
    { immediate: true, deep: true },
);

watch(
    () => page.props.unitSppg,
    (unit) => {
        syncKopConfigForUnit(unit || null);
    },
    { immediate: true, deep: true },
);

const props = defineProps({
    title: {
        type: String,
        default: "",
    },
    subtitle: {
        type: String,
        default: "",
    },
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(["toggleCollapse"]);

const isMobileSidebarOpen = ref(false);
const isCollapsed = ref(false);

function toggleCollapse() {
    isCollapsed.value = !isCollapsed.value;
    emit("toggleCollapse", isCollapsed.value);
    nextTick(() => {
        setTimeout(() => {
            window.dispatchEvent(new Event("resize"));
        }, 310);
    });
}

function openMobileSidebar() {
    isMobileSidebarOpen.value = true;
}

function closeMobileSidebar() {
    isMobileSidebarOpen.value = false;
}

defineExpose({
    isCollapsed,
    isMobileSidebarOpen,
    toggleCollapse,
});
</script>

<template>
    <div
        class="h-screen h-[100dvh] w-screen overflow-hidden bg-slate-50/70 text-slate-900 flex"
    >
        <!-- Backdrop Mobile -->
        <div
            v-if="isMobileSidebarOpen"
            @click="closeMobileSidebar"
            class="fixed inset-0 z-[9998] bg-slate-900/50 lg:hidden transition-opacity"
        ></div>

        <!-- Reusable Sidebar -->
        <Sidebar
            :user="user"
            :unit-sppg="unitSppg"
            :is-collapsed="isCollapsed"
            :is-mobile-open="isMobileSidebarOpen"
            @update:is-mobile-open="isMobileSidebarOpen = $event"
            @update:is-collapsed="isCollapsed = $event"
        />

        <!-- Main Wrapper -->
        <div class="flex-1 flex flex-col h-screen h-[100dvh] overflow-hidden min-w-0">
            <ImpersonationBanner variant="bar" />
            <!-- Reusable Header -->
            <slot
                name="header"
                :is-collapsed="isCollapsed"
                :toggle-collapse="toggleCollapse"
                :open-mobile="openMobileSidebar"
            >
                <Header
                    :title="title"
                    :subtitle="subtitle"
                    :user="user"
                    :unit-sppg="unitSppg"
                    :is-collapsed="isCollapsed"
                    @toggle-collapse="toggleCollapse"
                    @open-mobile="openMobileSidebar"
                >
                    <template #breadcrumbs>
                        <slot name="breadcrumbs" />
                    </template>
                    <template #actions>
                        <slot name="header-actions" />
                    </template>
                </Header>
            </slot>

            <!-- Scrollable Page Container -->
            <div class="flex-1 flex flex-col justify-between overflow-y-auto min-h-0">
                <main class="flex-1 p-4 sm:p-6 lg:p-8 space-y-6">
                    <PageRouteSkeleton
                        v-if="isRouteNavigating"
                        :target-path="navigatingTargetPath"
                        :target-search="navigatingTargetSearch"
                    />
                    <div v-show="!isRouteNavigating" class="space-y-6">
                        <slot
                            :is-collapsed="isCollapsed"
                            :toggle-collapse="toggleCollapse"
                        />
                    </div>
                </main>

                <!-- Reusable Footer -->
                <slot name="footer">
                    <Footer />
                </slot>
            </div>
        </div>

        <!-- Global Pop Up Modal Pengingat Peringatan Sistem Saat Awal Membuka Web (Hanya Role Unit SPPG) -->
        <SystemWarningsModal v-if="!page.props?.auth?.isSuperAdmin" />

        <!-- Global Modal Peringatan Slot Logo Wajib Belum Diisi Sebelum Download (Hanya Role Unit SPPG) -->
        <MissingLogoWarningModal v-if="!page.props?.auth?.isSuperAdmin" />

        <!-- Global Modal Peringatan Akses Langsung URL Fitur Operasional oleh Superadmin -->
        <SuperadminAccessWarningModal v-if="page.props?.auth?.isSuperAdmin" />
    </div>
</template>
