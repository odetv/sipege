<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import {
    Briefcase,
    ChevronDown,
    ChevronRight,
    Home,
    LayoutDashboard,
    LogOut,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Shield,
} from "lucide-vue-next";
import Button from "@/Components/ui/Button.vue";
import { formatNamaLengkap } from "@/Services/wilayah";
import { cleanHeaderTitle, resolvePageMeta } from "@/Services/pageMeta";
import { clearTenantClientCaches } from "@/Services/htmlSanitizer";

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
const isProfileMenuOpen = ref(false);

const resolvedPageMeta = computed(() => resolvePageMeta(page));
const breadcrumbItems = computed(() => {
    const trail = resolvedPageMeta.value?.trail;
    if (Array.isArray(trail) && trail.length > 0) {
        return trail;
    }
    return [cleanHeaderTitle(props.title) || "Dashboard"];
});

const currentUser = computed(() => {
    return props.user?.nama || props.user?.name
        ? props.user
        : page.props.auth?.user || {};
});

const fullName = computed(() => {
    if (currentUser.value.nama_lengkap) return currentUser.value.nama_lengkap;
    if (currentUser.value.nama) {
        return formatNamaLengkap(
            currentUser.value.nama,
            currentUser.value.gelar_depan,
            currentUser.value.gelar_belakang,
        );
    }
    return currentUser.value.name || "Pengguna";
});

const userInitials = computed(() => {
    const name = currentUser.value.nama || currentUser.value.name;
    if (!name) return "U";
    const words = name.trim().split(" ");
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return name.substring(0, 2).toUpperCase();
});

const userJabatan = computed(() => {
    return currentUser.value?.jabatan || page.props.auth?.jabatan || "";
});

function formatRole(role) {
    if (!role) return "Guest";
    const r = String(role).toLowerCase();
    if (r === "superadmin") return "Superadmin";
    if (r === "administrator") return "Administrator";
    if (r === "staf_gizi") return "Staf Gizi";
    if (r === "staf_keuangan") return "Staf Keuangan";
    if (r === "petugas_keamanan") return "Petugas Keamanan";
    if (r === "member") return "Member";
    return role;
}

function toggleProfileMenu() {
    isProfileMenuOpen.value = !isProfileMenuOpen.value;
}

function closeProfileMenu() {
    isProfileMenuOpen.value = false;
}

function handleEscape(e) {
    if (isProfileMenuOpen.value && e.key === "Escape") {
        closeProfileMenu();
    }
}

onMounted(() => document.addEventListener("keydown", handleEscape));
onUnmounted(() => document.removeEventListener("keydown", handleEscape));

function logout() {
    closeProfileMenu();
    clearTenantClientCaches();
    router.post(route("logout"));
}
</script>

<template>
    <header
        class="h-16 bg-white border-b border-slate-200/90 px-4 sm:px-6 lg:px-8 flex items-center justify-between shrink-0 relative z-30"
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

            <div class="relative">
                <!-- Backdrop Click Outside -->
                <div
                    v-if="isProfileMenuOpen"
                    class="fixed inset-0 z-[9990]"
                    @click="closeProfileMenu"
                ></div>

                <!-- Profile Trigger Button -->
                <button
                    type="button"
                    @click="toggleProfileMenu"
                    :title="fullName"
                    aria-label="Menu Profil Akun"
                    :aria-expanded="isProfileMenuOpen"
                    class="relative z-[9991] flex items-center gap-1.5 h-10 p-1 pr-2.5 rounded-full bg-white hover:bg-slate-50 border border-slate-200/90 shadow-2xs transition-colors cursor-pointer"
                >
                    <div
                        class="h-8 w-8 rounded-full bg-blue-600 text-white font-bold text-xs flex items-center justify-center shrink-0"
                    >
                        {{ userInitials }}
                    </div>
                    <ChevronDown
                        :class="[
                            'h-3.5 w-3.5 text-slate-600 transition-transform duration-200',
                            isProfileMenuOpen ? 'rotate-180 text-primary' : '',
                        ]"
                        aria-hidden="true"
                    />
                </button>

                <!-- Profile Popover Menu -->
                <Transition
                    enter-active-class="transition ease-out duration-150"
                    enter-from-class="opacity-0 scale-95 -translate-y-1"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                    leave-active-class="transition ease-in duration-100"
                    leave-from-class="opacity-100 scale-100 translate-y-0"
                    leave-to-class="opacity-0 scale-95 -translate-y-1"
                >
                    <div
                        v-show="isProfileMenuOpen"
                        class="absolute right-0 mt-2 w-72 sm:w-80 rounded-2xl bg-white border border-slate-200/90 shadow-lg z-[9992] p-3 space-y-2.5 origin-top-right"
                    >
                        <!-- Info Akun -->
                        <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div
                                class="h-10 w-10 rounded-full bg-blue-600 text-white font-bold text-sm flex items-center justify-center shrink-0"
                            >
                                {{ userInitials }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold text-slate-900 leading-snug break-words">
                                    {{ fullName }}
                                </p>
                                <p class="text-[11px] text-slate-600 leading-tight mt-0.5 truncate">
                                    {{ currentUser.email }}
                                </p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span
                                        v-if="userJabatan"
                                        title="Jabatan"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded-md bg-blue-50 text-blue-800 border border-blue-200/80"
                                    >
                                        <Briefcase class="h-2.5 w-2.5 text-blue-700 shrink-0" aria-hidden="true" />
                                        {{ userJabatan }}
                                    </span>
                                    <span
                                        title="Hak Akses"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-bold rounded-md bg-white text-slate-700 border border-slate-200/80 uppercase"
                                    >
                                        <Shield class="h-2.5 w-2.5 text-slate-600 shrink-0" aria-hidden="true" />
                                        {{ formatRole(currentUser.role) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- 3 Tombol 1 Baris: Icon Halaman Utama, Icon Dashboard, Tombol Keluar -->
                        <div class="flex items-center gap-2">
                            <Link
                                :href="route('home')"
                                @click="closeProfileMenu"
                                title="Halaman Utama"
                                aria-label="Halaman Utama"
                                class="flex items-center justify-center h-10 w-10 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 hover:text-slate-900 transition-colors cursor-pointer shrink-0"
                            >
                                <Home class="h-4 w-4 text-slate-600" aria-hidden="true" />
                            </Link>

                            <Link
                                :href="route('dashboard')"
                                @click="closeProfileMenu"
                                title="Dashboard"
                                aria-label="Dashboard"
                                class="flex items-center justify-center h-10 w-10 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 hover:text-slate-900 transition-colors cursor-pointer shrink-0"
                            >
                                <LayoutDashboard class="h-4 w-4 text-primary" aria-hidden="true" />
                            </Link>

                            <Button
                                type="button"
                                variant="outline"
                                @click="logout"
                                title="Keluar"
                                class="flex-1 h-10 px-3 flex items-center justify-center gap-1.5 text-xs font-semibold text-rose-700 border-rose-200 hover:bg-rose-50 hover:text-rose-800 bg-white cursor-pointer transition-colors rounded-lg"
                            >
                                <LogOut class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Keluar</span>
                            </Button>
                        </div>
                    </div>
                </Transition>
            </div>
        </div>
    </header>
</template>
