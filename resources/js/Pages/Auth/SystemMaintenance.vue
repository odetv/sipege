<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import axios from "axios";
import { Head, Link, router } from "@inertiajs/vue3";
import { RefreshCw, LogOut, Wrench } from "lucide-vue-next";

const props = defineProps({
    message: {
        type: String,
        default: "Sistem sedang dalam pemeliharaan dan pemulihan data oleh Administrator.",
    },
    startedAt: {
        type: String,
        default: null,
    },
    isAuthenticated: {
        type: Boolean,
        default: false,
    },
});

const countdown = ref(10);
const isChecking = ref(false);
let tickTimer = null;

function reloadPage() {
    router.visit(props.isAuthenticated ? "/dashboard" : "/", { replace: true });
}

async function checkSystemActive() {
    if (document.visibilityState !== "visible" || isChecking.value) return;
    isChecking.value = true;
    try {
        const res = await axios.get("/sedang-perbaikan/status");
        if (res.data?.active) {
            window.location.replace(props.isAuthenticated ? "/dashboard" : "/");
            return;
        }
    } catch {
        // Abaikan error jaringan sementara saat menunggu pemeliharaan selesai
    } finally {
        isChecking.value = false;
        countdown.value = 10;
    }
}

onMounted(() => {
    tickTimer = setInterval(() => {
        if (document.visibilityState !== "visible" || isChecking.value) return;
        if (countdown.value <= 1) {
            checkSystemActive();
        } else {
            countdown.value -= 1;
        }
    }, 1000);
});

onUnmounted(() => {
    if (tickTimer) clearInterval(tickTimer);
});
</script>

<template>
    <Head title="Sistem Sedang Dalam Perbaikan - SIPEGE" />

    <div class="min-h-screen bg-slate-50 flex flex-col justify-center items-center p-4 sm:p-6">
        <div class="w-full max-w-[540px] bg-white rounded-3xl border border-slate-200 shadow-xs px-6 py-8 sm:px-10 sm:py-10 text-center space-y-6">
            <!-- Ilustrasi SVG Pemeliharaan & Pemulihan Sistem -->
            <div class="flex justify-center">
                <svg
                    viewBox="0 0 280 180"
                    class="w-64 h-40 select-none"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                >
                    <!-- Background soft blob -->
                    <ellipse cx="140" cy="148" rx="108" ry="16" fill="#E2E8F0" opacity="0.65" />
                    <circle cx="140" cy="86" r="68" fill="#EFF6FF" />

                    <!-- Server Rack / Cloud Box -->
                    <rect x="78" y="42" width="124" height="88" rx="14" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="2.5" />
                    <rect x="92" y="56" width="96" height="18" rx="5" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="1.5" />
                    <circle cx="104" cy="65" r="3.5" fill="#10B981" />
                    <rect x="115" y="63" width="44" height="4" rx="2" fill="#94A3B8" />

                    <rect x="92" y="82" width="96" height="18" rx="5" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="1.5" />
                    <circle cx="104" cy="91" r="3.5" fill="#F59E0B" />
                    <rect x="115" y="89" width="56" height="4" rx="2" fill="#94A3B8" />

                    <!-- Progress Bar inside Server -->
                    <rect x="92" y="109" width="96" height="8" rx="4" fill="#E2E8F0" />
                    <rect x="92" y="109" width="64" height="8" rx="4" fill="#2563EB" />

                    <!-- Gear Badge (Right) -->
                    <circle cx="196" cy="112" r="24" fill="#DBEAFE" stroke="#FFFFFF" stroke-width="4" />
                    <path
                        d="M196 101V104M196 120V123M185 112H188M204 112H207M188.2 104.2L190.3 106.3M201.7 117.7L203.8 119.8M203.8 104.2L201.7 106.3M190.3 117.7L188.2 119.8"
                        stroke="#1D4ED8"
                        stroke-width="2.4"
                        stroke-linecap="round"
                    />
                    <circle cx="196" cy="112" r="5" fill="#FFFFFF" stroke="#1D4ED8" stroke-width="2.4" />

                    <!-- Shield Check Badge (Left) -->
                    <circle cx="84" cy="48" r="20" fill="#D1FAE5" stroke="#FFFFFF" stroke-width="4" />
                    <path
                        d="M84 37L92 40.5V47.5C92 52.3 88.6 56.6 84 58C79.4 56.6 76 52.3 76 47.5V40.5L84 37Z"
                        fill="#10B981"
                    />
                    <path
                        d="M80.5 47.5L83 50L87.8 45"
                        stroke="#FFFFFF"
                        stroke-width="2.2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>

            <div class="space-y-2.5">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold">
                    <Wrench class="h-3.5 w-3.5" />
                    <span>Sistem Sedang Dalam Perbaikan</span>
                </span>

                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                    Pemulihan &amp; Pemeliharaan Berlangsung
                </h1>

                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed max-w-md mx-auto">
                    {{ message }}
                </p>
            </div>

            <div class="space-y-3 pt-1">
                <div class="flex flex-wrap items-center justify-center gap-2.5">
                    <button
                        type="button"
                        @click="reloadPage"
                        class="inline-flex items-center justify-center gap-2 h-10 px-5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs sm:text-sm font-semibold shadow-2xs transition-colors cursor-pointer"
                    >
                        <RefreshCw class="h-4 w-4" :class="isChecking ? 'animate-spin' : ''" />
                        <span>Coba Muat Ulang</span>
                    </button>

                    <Link
                        v-if="isAuthenticated"
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 text-xs sm:text-sm font-semibold transition-colors cursor-pointer"
                    >
                        <LogOut class="h-4 w-4 text-slate-500" />
                        <span>Keluar</span>
                    </Link>
                </div>

                <p class="text-xs text-slate-500 tabular-nums">
                    <template v-if="isChecking">Memeriksa status sistem...</template>
                    <template v-else>Memeriksa otomatis dalam <strong class="text-slate-700">{{ countdown }} detik</strong></template>
                </p>
            </div>
        </div>
    </div>
</template>
