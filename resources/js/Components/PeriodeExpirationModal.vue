<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { usePage, router } from "@inertiajs/vue3";
import {
    CalendarX,
    CalendarPlus,
    Clock,
    AlertTriangle,
    X,
    CalendarDays,
} from "lucide-vue-next";

const page = usePage();
const alertData = computed(() => page.props.periodeAlert || null);

const showModal = ref(false);

function handleKeydown(e) {
    if (showModal.value && e.key === "Escape") {
        e.preventDefault();
        closeModal();
    }
}

onMounted(() => {
    document.addEventListener("keydown", handleKeydown);
    if (!alertData.value || !alertData.value.should_show) return;

    // Jangan munculkan pop up jika pengguna sedang aktif membuka halaman manajemen periode
    if (
        typeof window !== "undefined" &&
        window.location.pathname.includes("/pengaturan/periode")
    ) {
        return;
    }

    // Identifikasi sesi untuk H-1, H-0, atau expired periode
    const sessionKey = `sipege_periode_alert_seen_p${alertData.value.periode_id}_d${alertData.value.days_remaining}`;
    
    // Saat pertama kali web dibuka dalam sesi browser (sessionStorage belum ada flag)
    const isDismissed = sessionStorage.getItem(sessionKey);
    if (!isDismissed) {
        // Beri jeda 400ms agar halaman awal tampil stabil terlebih dahulu
        setTimeout(() => {
            showModal.value = true;
        }, 400);
    }
});

onUnmounted(() => {
    document.removeEventListener("keydown", handleKeydown);
});

function closeModal() {
    showModal.value = false;
    if (alertData.value) {
        const sessionKey = `sipege_periode_alert_seen_p${alertData.value.periode_id}_d${alertData.value.days_remaining}`;
        sessionStorage.setItem(sessionKey, "1");
    }
}

function handleBuatPeriode() {
    closeModal();
    router.visit(route("periode.index", { action: "tambah" }));
}
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showModal && alertData"
                role="dialog"
                aria-modal="true"
                aria-labelledby="periode-exp-title"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-3 sm:p-5 bg-slate-950/60 overflow-y-auto overscroll-contain"
                @click.self="closeModal"
            >
                <Transition
                    enter-active-class="transition duration-200 ease-out transform"
                    enter-from-class="opacity-0 scale-95 translate-y-2 sm:translate-y-3"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                    leave-active-class="transition duration-150 ease-in transform"
                    leave-from-class="opacity-100 scale-100 translate-y-0"
                    leave-to-class="opacity-0 scale-95 translate-y-2 sm:translate-y-3"
                >
                    <div
                        v-if="showModal"
                        class="relative w-full max-w-lg bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden text-slate-800 flex flex-col max-h-[calc(100dvh-1.5rem)] sm:max-h-[88dvh] my-auto"
                    >
                        <div
                            :class="[
                                'relative p-4 sm:p-6 text-white overflow-hidden shrink-0',
                                alertData.is_expired
                                    ? 'bg-rose-700'
                                    : alertData.is_last_day
                                    ? 'bg-amber-800'
                                    : 'bg-slate-900',
                            ]"
                        >
                            <button
                                type="button"
                                @click="closeModal"
                                aria-label="Tutup peringatan periode"
                                class="absolute top-3 right-3 sm:top-4 sm:right-4 h-9 w-9 rounded-lg bg-black/20 hover:bg-black/35 text-white transition-colors cursor-pointer z-20 flex items-center justify-center"
                                title="Tutup"
                            >
                                <X class="h-4 w-4 sm:h-5 sm:w-5" aria-hidden="true" />
                            </button>

                            <div class="flex items-start gap-3 sm:gap-4 relative z-10 pr-8 sm:pr-10">
                                <div
                                    class="h-11 w-11 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center shrink-0 text-white mt-0.5"
                                >
                                    <CalendarX v-if="alertData.is_expired" class="h-5 w-5" aria-hidden="true" />
                                    <Clock v-else-if="alertData.is_last_day" class="h-5 w-5" aria-hidden="true" />
                                    <AlertTriangle v-else class="h-5 w-5" aria-hidden="true" />
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-white/20 border border-white/30 text-white mb-1.5">
                                        <span v-if="alertData.is_expired">Telah Berakhir</span>
                                        <span v-else-if="alertData.is_last_day">Hari Terakhir (H-0)</span>
                                        <span v-else>Segera Berakhir (H-1)</span>
                                    </div>

                                    <h3 id="periode-exp-title" class="text-base sm:text-lg font-extrabold text-white leading-tight">
                                        {{ alertData.is_expired ? 'Masa Periode Telah Berakhir!' : 'Masa Periode Segera Berakhir!' }}
                                    </h3>
                                    <p class="text-[11px] sm:text-xs text-white/95 font-medium mt-1 leading-snug">
                                        Periode berikutnya belum dibuat. Harap persiapkan periode baru agar alur operasional MBG tetap berjalan lancar.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6 space-y-3.5 sm:space-y-4">
                            <div class="p-3 sm:p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                                <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
                                    <div class="flex items-center gap-2">
                                        <CalendarDays class="h-4 w-4 text-blue-700 shrink-0" aria-hidden="true" />
                                        <div>
                                            <span class="text-[10.5px] font-bold text-slate-600 block">Periode Saat Ini</span>
                                            <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 leading-tight">
                                                Periode {{ alertData.nomor_periode }}
                                            </h4>
                                        </div>
                                    </div>
                                    
                                    <div
                                        :class="[
                                            'px-2.5 py-1 rounded-md text-[10.5px] sm:text-xs font-bold border text-center shrink-0',
                                            alertData.is_expired
                                                ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                : alertData.is_last_day
                                                ? 'bg-amber-100 text-amber-900 border-amber-300'
                                                : 'bg-amber-50 text-amber-900 border-amber-200',
                                        ]"
                                    >
                                        <span v-if="alertData.is_expired">
                                            Lewat {{ Math.abs(alertData.days_remaining) }} Hari
                                        </span>
                                        <span v-else-if="alertData.is_last_day">
                                            Hari Ini Hari Terakhir
                                        </span>
                                        <span v-else>
                                            Tinggal 1 Hari Lagi
                                        </span>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div class="bg-white p-2 sm:p-2.5 rounded-lg border border-slate-200">
                                        <span class="text-[10px] font-bold text-slate-600 block mb-0.5">Tanggal Mulai</span>
                                        <span class="text-[11px] sm:text-xs font-bold text-slate-800 leading-tight block">{{ alertData.tanggal_mulai_indo }}</span>
                                    </div>
                                    <div class="bg-white p-2 sm:p-2.5 rounded-lg border border-slate-200">
                                        <span class="text-[10px] font-bold text-slate-600 block mb-0.5">Tanggal Selesai</span>
                                        <span class="text-[11px] sm:text-xs font-extrabold text-slate-900 leading-tight block">{{ alertData.tanggal_selesai_indo }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 sm:p-4 rounded-xl bg-amber-50 border border-amber-200 flex items-start gap-2.5 sm:gap-3 text-amber-950">
                                <CalendarPlus class="h-4 w-4 text-amber-800 shrink-0 mt-0.5" aria-hidden="true" />
                                <div class="text-[11px] sm:text-xs space-y-1 min-w-0">
                                    <h5 class="font-extrabold text-amber-950 flex items-center gap-1.5 flex-wrap">
                                        <span>Periode {{ alertData.next_nomor_periode }} Belum Dibuat</span>
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-md bg-amber-200 text-amber-950 font-bold">Wajib</span>
                                    </h5>
                                    <p class="text-amber-900 leading-relaxed font-normal">
                                        Sistem mendeteksi belum ada periode yang akan datang. Pembuatan Work Order (WO), rancang menu, dan distribusi makanan bergizi gratis memerlukan periode baru.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="shrink-0 p-3.5 sm:p-5 border-t border-slate-100 bg-slate-50 flex flex-col sm:flex-row items-center gap-2">
                            <button
                                type="button"
                                @click="handleBuatPeriode"
                                class="w-full sm:flex-1 py-2.5 sm:py-3 px-4 rounded-xl bg-primary hover:bg-blue-700 text-white font-bold text-xs sm:text-sm flex items-center justify-center gap-2 transition-colors cursor-pointer"
                            >
                                <CalendarPlus class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Buat Periode Baru Sekarang</span>
                            </button>
                            <button
                                type="button"
                                @click="closeModal"
                                class="w-full sm:w-auto py-2.5 sm:py-3 px-4 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs sm:text-sm border border-slate-300 transition-colors cursor-pointer"
                            >
                                Ingatkan Nanti
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>
