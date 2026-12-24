<script setup>
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import {
    ChevronRight,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
} from "lucide-vue-next";
import AccountMenuDropdown from "@/Components/AccountMenuDropdown.vue";
import { cleanHeaderTitle, resolvePageMeta } from "@/Services/pageMeta";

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
    isCollapsed: {
        type: Boolean,
        default: false,
    },
});

defineEmits(["toggleCollapse", "openMobile"]);

const page = usePage();

const resolvedPageMeta = computed(() => resolvePageMeta(page));
const breadcrumbItems = computed(() => {
    const trail = resolvedPageMeta.value?.trail;
    if (Array.isArray(trail) && trail.length > 0) {
        return trail;
    }
    return [cleanHeaderTitle(props.title) || "Dashboard"];
});
</script>

<template>
    <header
        class="h-16 bg-white border-b border-slate-200/90 px-4 sm:px-6 lg:px-8 flex items-center justify-between shrink-0 relative z-30 print:hidden"
    >
        <div class="flex items-center gap-3 min-w-0">
            <!-- Desktop Toggle Expand/Collapse Sidebar Button -->
            <button
                type="button"
                @click="$emit('toggleCollapse')"
                class="hidden lg:flex items-center justify-center h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200/80 transition-colors cursor-pointer shrink-0"
                :title="isCollapsed ? 'Perluas Sidebar' : 'Ciutkan Sidebar'"
                aria-label="Toggle Sidebar"
            >
                <PanelLeftOpen v-if="isCollapsed" class="h-4 w-4 text-primary" />
                <PanelLeftClose v-else class="h-4 w-4" />
            </button>

            <!-- Mobile Menu Button -->
            <button
                type="button"
                @click="$emit('openMobile')"
                class="p-2 rounded-lg text-slate-600 hover:bg-slate-100 lg:hidden cursor-pointer shrink-0"
                aria-label="Buka Menu"
            >
                <Menu class="h-5 w-5" />
            </button>

            <!-- Breadcrumbs -->
            <slot name="breadcrumbs">
                <nav
                    aria-label="Navigasi halaman aktif"
                    class="flex items-center gap-1.5 sm:gap-2 text-xs sm:text-sm text-slate-600 min-w-0 overflow-hidden"
                >
                    <template v-for="(item, idx) in breadcrumbItems" :key="idx">
                        <ChevronRight
                            v-if="idx > 0"
                            class="h-3.5 w-3.5 text-slate-400 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            :class="
                                idx === breadcrumbItems.length - 1
                                    ? 'font-bold text-slate-900 truncate'
                                    : 'font-medium text-slate-600 truncate max-w-[110px] sm:max-w-none'
                            "
                        >
                            {{ item }}
                        </span>
                    </template>
                </nav>
            </slot>
        </div>

        <!-- Right Side Actions & Profile Dropdown -->
        <div class="flex items-center gap-2.5 shrink-0">
            <slot name="actions" />

            <AccountMenuDropdown :user="props.user" />
        </div>
    </header>
</template>
