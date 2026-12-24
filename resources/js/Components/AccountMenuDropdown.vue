<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import {
    ArrowLeft,
    Briefcase,
    ChevronDown,
    ChevronRight,
    CreditCard,
    Crown,
    Gift,
    Home,
    LayoutDashboard,
    LogOut,
    Shield,
    Star,
    UserCog,
} from "lucide-vue-next";
import {
    activeImpersonation,
    isLeavingImpersonation,
    leaveImpersonation,
} from "@/Services/impersonationState";
import Button from "@/Components/ui/Button.vue";
import { formatNamaLengkap } from "@/Services/wilayah";
import { clearTenantClientCaches } from "@/Services/htmlSanitizer";

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    showHomeLink: {
        type: Boolean,
        default: true,
    },
    showDashboardLink: {
        type: Boolean,
        default: true,
    },
    showProfileLink: {
        type: Boolean,
        default: true,
    },
    hidePackageBadge: {
        type: Boolean,
        default: false,
    },
    statusBadge: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const isProfileMenuOpen = ref(false);

const currentUser = computed(() => {
    const authUser = page.props.auth?.user || {};
    if (props.user?.nama || props.user?.name || props.user?.email) {
        return { ...authUser, ...props.user };
    }
    return authUser;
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
    const words = name.trim().split(/\s+/);
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return name.substring(0, 2).toUpperCase();
});

const userJabatan = computed(() => {
    if (currentUser.value?.role === "superadmin") return "";
    return currentUser.value?.jabatan || page.props.auth?.jabatan || "";
});

const userPaketBadge = computed(() => {
    if (props.hidePackageBadge) return null;
    if (currentUser.value?.role === "superadmin") return null;
    if (
        currentUser.value?.role === "guest" &&
        !currentUser.value?.active_paket_langganan &&
        currentUser.value?.status_pembayaran !== "lunas"
    ) {
        return null;
    }

    const rawKode = String(
        currentUser.value?.active_paket_langganan ||
            page.props.auth?.paket ||
            currentUser.value?.paket_langganan ||
            "",
    )
        .toLowerCase()
        .trim();
    if (!rawKode) return null;

    const kode = rawKode === "standard" ? "standart" : rawKode;
    const map = {
        free: {
            label: "Free",
            icon: Gift,
            badgeClass: "bg-amber-50 text-amber-900 border-amber-200/90",
            iconClass: "text-amber-700",
        },
        basic: {
            label: "Basic",
            icon: CreditCard,
            badgeClass: "bg-emerald-50 text-emerald-800 border-emerald-200/90",
            iconClass: "text-emerald-700",
        },
        standart: {
            label: "Standart",
            icon: Star,
            badgeClass: "bg-blue-50 text-blue-800 border-blue-200/90",
            iconClass: "text-blue-700",
        },
        pro: {
            label: "Pro",
            icon: Crown,
            badgeClass: "bg-indigo-50 text-indigo-800 border-indigo-200/90",
            iconClass: "text-indigo-700",
        },
    };

    return (
        map[kode] || {
            label: kode.toUpperCase(),
            icon: CreditCard,
            badgeClass: "bg-slate-100 text-slate-700 border-slate-200",
            iconClass: "text-slate-600",
        }
    );
});

const statusBadgeClasses = computed(() => {
    const tone = props.statusBadge?.tone || "amber";
    if (tone === "emerald") {
        return "bg-emerald-50 text-emerald-800 border-emerald-200/90";
    }
    if (tone === "rose") {
        return "bg-rose-50 text-rose-800 border-rose-200/90";
    }
    if (tone === "blue") {
        return "bg-blue-50 text-blue-800 border-blue-200/90";
    }
    return "bg-amber-50 text-amber-900 border-amber-200/90";
});

function formatRole(role) {
    if (!role) return "Guest";
    const r = String(role).toLowerCase().trim();
    if (r === "superadmin") return "Superadmin";
    if (r === "administrator") return "Administrator";
    if (r === "member") return "Member";
    if (r === "guest") return "Guest";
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
    router.post(route("logout", undefined, false));
}
</script>

<template>
    <div class="relative shrink-0">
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
                class="absolute right-0 mt-2 w-[min(19rem,calc(100vw-1.5rem))] sm:w-80 max-w-[calc(100vw-1.5rem)] rounded-2xl bg-white border border-slate-200/90 shadow-lg z-[9992] p-3 space-y-2.5 origin-top-right"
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
                        <div class="mt-1.5 space-y-1.5">
                            <div v-if="userJabatan" class="flex flex-wrap items-center gap-1.5">
                                <span
                                    title="Jabatan"
                                    class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded-md bg-blue-50 text-blue-800 border border-blue-200/80"
                                >
                                    <Briefcase class="h-2.5 w-2.5 text-blue-700 shrink-0" aria-hidden="true" />
                                    {{ userJabatan }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="userPaketBadge"
                                    title="Paket Langganan Aktif"
                                    :class="[
                                        'inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-bold rounded-md border',
                                        userPaketBadge.badgeClass,
                                    ]"
                                >
                                    <component
                                        :is="userPaketBadge.icon"
                                        :class="['h-2.5 w-2.5 shrink-0', userPaketBadge.iconClass]"
                                        aria-hidden="true"
                                    />
                                    {{ userPaketBadge.label }}
                                </span>
                                <span
                                    title="Hak Akses"
                                    class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-bold rounded-md bg-white text-slate-700 border border-slate-200/80 uppercase"
                                >
                                    <Shield class="h-2.5 w-2.5 text-slate-600 shrink-0" aria-hidden="true" />
                                    {{ formatRole(currentUser.role) }}
                                </span>
                                <span
                                    v-if="statusBadge?.label"
                                    :class="[
                                        'inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded-md border',
                                        statusBadgeClasses,
                                    ]"
                                >
                                    {{ statusBadge.label }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kembali ke Superadmin (hanya saat mode tinjau akun aktif) -->
                <button
                    v-if="activeImpersonation?.active"
                    type="button"
                    @click="closeProfileMenu(); leaveImpersonation();"
                    :disabled="isLeavingImpersonation"
                    class="w-full h-10 px-3 flex items-center justify-between rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-xs font-bold text-amber-950 transition-colors cursor-pointer disabled:opacity-60"
                >
                    <span class="flex items-center gap-2">
                        <ArrowLeft class="h-4 w-4 text-amber-700 shrink-0" aria-hidden="true" />
                        <span>Kembali ke Superadmin</span>
                    </span>
                    <ChevronRight class="h-3.5 w-3.5 text-amber-700" aria-hidden="true" />
                </button>

                <!-- Tautan Profil Saya -->
                <Link
                    v-if="showProfileLink"
                    :href="route('profile.index', undefined, false)"
                    @click="closeProfileMenu"
                    class="w-full h-10 px-3 flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 hover:bg-blue-50 hover:border-blue-200 text-xs font-semibold text-slate-800 hover:text-blue-800 transition-colors cursor-pointer"
                >
                    <span class="flex items-center gap-2">
                        <UserCog class="h-4 w-4 text-blue-600 shrink-0" aria-hidden="true" />
                        <span>Profil Saya</span>
                    </span>
                    <ChevronRight class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                </Link>

                <!-- Baris Tombol Aksi: Icon Halaman Utama, Icon Dashboard, Tombol Keluar -->
                <div class="flex items-center gap-2">
                    <Link
                        v-if="showHomeLink"
                        :href="route('home', undefined, false)"
                        @click="closeProfileMenu"
                        title="Halaman Utama"
                        aria-label="Halaman Utama"
                        class="flex items-center justify-center h-10 w-10 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 hover:text-slate-900 transition-colors cursor-pointer shrink-0"
                    >
                        <Home class="h-4 w-4 text-slate-600" aria-hidden="true" />
                    </Link>

                    <Link
                        v-if="showDashboardLink"
                        :href="route('dashboard', undefined, false)"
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
</template>
