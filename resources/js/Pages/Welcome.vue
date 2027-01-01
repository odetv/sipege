<script setup>
import { ref, onMounted } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import WebLinksCarousel from "@/Components/WebLinksCarousel.vue";
import AccountMenuDropdown from "@/Components/AccountMenuDropdown.vue";
import LandingBeritaModal from "@/Components/LandingBeritaModal.vue";
import { LogIn, Megaphone } from "lucide-vue-next";

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    beritaInformasiModal: {
        type: Object,
        default: () => ({ enabled: false, modal_title: "", show_once_per_session: false, items: [] }),
    },
});

const showBeritaModal = ref(false);
const SESSION_DISMISS_KEY = "sipege_landing_berita_dismissed_v1";

onMounted(() => {
    const cfg = props.beritaInformasiModal;
    if (!cfg?.enabled || !Array.isArray(cfg.items) || cfg.items.length === 0) {
        return;
    }
    if (cfg.show_once_per_session) {
        try {
            if (window.sessionStorage.getItem(SESSION_DISMISS_KEY) === "1") {
                return;
            }
        } catch {}
    }
    showBeritaModal.value = true;
});

function closeBeritaModal() {
    showBeritaModal.value = false;
    if (props.beritaInformasiModal?.show_once_per_session) {
        try {
            window.sessionStorage.setItem(SESSION_DISMISS_KEY, "1");
        } catch {}
    }
}
</script>

<template>
    <Head title="Sistem Pengelolaan SPPG - Badan Gizi Nasional" />

    <div
        class="min-h-screen w-full overflow-x-clip bg-slate-50 flex flex-col justify-between text-slate-900"
    >
        <!-- Navbar -->
        <header
            class="sticky top-0 z-50 border-b border-slate-200 bg-white"
        >
            <div
                class="max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 py-3 sm:py-4 min-h-[4rem] sm:min-h-[4.5rem] flex items-center justify-between gap-2.5 sm:gap-4"
            >
                <!-- Logo BGN di Header -->
                <Link :href="'/'" class="flex items-center gap-2.5 sm:gap-4 group min-w-0 flex-1">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo Badan Gizi Nasional"
                        width="44"
                        height="44"
                        class="h-9 w-9 sm:h-11 sm:w-11 object-contain shrink-0"
                    />
                    <div class="min-w-0 flex-1">
                        <span
                            class="block font-extrabold text-base sm:text-xl leading-tight tracking-tight text-slate-900 group-hover:text-primary transition-colors truncate"
                        >
                            SIPEGE
                        </span>
                        <p
                            class="text-[11px] sm:text-sm text-slate-600 font-medium leading-tight truncate mt-0.5"
                        >
                            Sistem Pengelolaan SPPG
                        </p>
                    </div>
                </Link>

                <!-- Auth Navigation -->
                <nav aria-label="Navigasi utama" class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <template v-if="$page.props.auth?.user">
                        <AccountMenuDropdown :show-home-link="false" />
                    </template>
                    <template v-else>
                        <Link
                            :href="route('login', undefined, false)"
                            class="inline-flex items-center justify-center gap-1.5 sm:gap-2 whitespace-nowrap bg-primary text-primary-foreground shadow-xs hover:bg-primary/90 text-xs sm:text-sm h-10 sm:h-11 px-3.5 sm:px-6 rounded-xl font-bold transition-colors select-none cursor-pointer"
                        >
                            <LogIn class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Masuk</span>
                        </Link>
                    </template>
                </nav>
            </div>
        </header>

        <!-- Main Content -->
        <main class="w-full flex-1 flex flex-col justify-center my-auto py-8 sm:py-12">
            <div
                class="max-w-7xl mx-auto px-4 sm:px-6 text-center flex flex-col items-center justify-center w-full"
            >
                <h1
                    class="text-2xl sm:text-4xl md:text-5xl font-extrabold text-slate-900 tracking-tight leading-tight mb-3 sm:mb-4"
                >
                    Sistem Pengelolaan SPPG
                </h1>

                <p
                    class="text-sm sm:text-base md:text-lg text-slate-700 max-w-2xl mx-auto mb-6 sm:mb-10 leading-relaxed"
                >
                    Portal terpadu Satuan Pelayanan Pemenuhan Gizi (SPPG) untuk pencatatan unit, formulasi gizi harian, dan pelaporan keuangan.
                </p>

                <div class="w-full">
                    <WebLinksCarousel />
                </div>

                <div
                    v-if="beritaInformasiModal?.enabled && beritaInformasiModal?.items?.length > 0"
                    class="mt-6"
                >
                    <button
                        type="button"
                        @click="showBeritaModal = true"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-blue-200 text-blue-700 hover:bg-blue-50 text-xs font-bold shadow-2xs transition-colors cursor-pointer"
                    >
                        <Megaphone class="h-3.5 w-3.5" />
                        <span>{{ beritaInformasiModal.modal_title || "Informasi & Berita Terkini" }}</span>
                    </button>
                </div>
            </div>
        </main>

        <LandingBeritaModal
            v-if="beritaInformasiModal?.enabled && beritaInformasiModal?.items?.length > 0"
            :show="showBeritaModal"
            :modal-title="beritaInformasiModal.modal_title"
            :items="beritaInformasiModal.items"
            @close="closeBeritaModal"
        />

        <!-- Footer -->
        <footer
            class="border-t border-slate-200 bg-white py-4 sm:py-6 text-center text-xs text-slate-600"
        >
            <div
                class="max-w-7xl mx-auto px-4 flex flex-col sm:flex-row items-center justify-between gap-2"
            >
                <p>
                    &copy; {{ new Date().getFullYear() }} SIPEGE - Sistem
                    Pengelolaan SPPG.
                </p>
                <div class="flex items-center gap-2">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        width="16"
                        height="16"
                        class="h-4 w-4 object-contain"
                    />
                    <p class="text-slate-600">
                        Badan Gizi Nasional - Satuan Pelayanan Pemenuhan Gizi
                    </p>
                </div>
            </div>
        </footer>
    </div>
</template>
