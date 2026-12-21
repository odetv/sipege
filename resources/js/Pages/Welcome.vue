<script setup>
import { Head, Link } from "@inertiajs/vue3";
import Button from "@/Components/ui/Button.vue";
import WebLinksCarousel from "@/Components/WebLinksCarousel.vue";
import { LogIn, LogOut } from "lucide-vue-next";

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
});
</script>

<template>
    <Head title="Sistem Pengelolaan SPPG - Badan Gizi Nasional" />

    <div
        class="min-h-screen bg-slate-50 flex flex-col justify-between text-slate-900"
    >
        <!-- Welcome Hero Banner -->
        <div class="border-b border-slate-200/80 bg-white">
            <!-- Navbar -->
            <header
                class="sticky top-0 z-50 border-b border-slate-200 bg-white"
            >
                <div
                    class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-5 min-h-[4.5rem] flex items-center justify-between gap-4"
                >
                    <!-- Logo BGN di Header -->
                    <Link :href="'/'" class="flex items-center gap-3 sm:gap-4 group shrink-0 min-w-0">
                        <img
                            src="/images/logo/BGN_LOGO_MAIN.png"
                            alt="Logo Badan Gizi Nasional"
                            width="44"
                            height="44"
                            class="h-10 w-10 sm:h-11 sm:w-11 object-contain shrink-0"
                        />
                        <div class="min-w-0">
                            <span
                                class="block font-extrabold text-lg sm:text-xl leading-tight tracking-tight text-slate-900 group-hover:text-primary transition-colors"
                            >
                                SIPEGE
                            </span>
                            <p
                                class="text-xs sm:text-sm text-slate-600 font-medium leading-none truncate max-w-[170px] sm:max-w-none mt-1"
                            >
                                Sistem Pengelolaan SPPG
                            </p>
                        </div>
                    </Link>

                    <!-- Auth Navigation -->
                    <nav aria-label="Navigasi utama" class="flex items-center gap-2 sm:gap-3 shrink-0">
                        <template v-if="$page.props.auth?.user">
                            <Link :href="route('dashboard')">
                                <Button
                                    variant="default"
                                    size="default"
                                    className="flex items-center gap-2 text-xs sm:text-sm h-11 px-5 sm:px-6 rounded-xl font-bold"
                                >
                                    <span>Buka Dashboard</span>
                                </Button>
                            </Link>

                            <Link
                                :href="route('logout')"
                                method="post"
                                as="button"
                                class="h-11 w-11 flex items-center justify-center rounded-xl bg-white border border-slate-300 hover:border-rose-300 hover:bg-rose-50 text-slate-700 hover:text-rose-700 transition-colors cursor-pointer shrink-0"
                                title="Keluar dari akun"
                                aria-label="Keluar dari akun"
                            >
                                <LogOut class="w-4 h-4 sm:w-5 sm:h-5" aria-hidden="true" />
                            </Link>
                        </template>
                        <template v-else>
                            <Link :href="route('login')">
                                <Button
                                    variant="default"
                                    size="default"
                                    className="flex items-center gap-2 text-xs sm:text-sm h-11 px-5 sm:px-6 rounded-xl font-bold"
                                >
                                    <LogIn class="h-4 w-4" aria-hidden="true" />
                                    <span>Masuk ke Akun</span>
                                </Button>
                            </Link>
                        </template>
                    </nav>
                </div>
            </header>
        </div>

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
            </div>
        </main>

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
