<script setup>
import { Head } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { FileText, Calendar, CalendarRange } from "lucide-vue-next";

const props = defineProps({
    scope: {
        type: String,
        default: "bulanan", // 'bulanan' | 'tahunan'
    },
});

const titleText = props.scope === "tahunan" ? "Proposal Tahunan" : "Proposal Bulanan";
</script>

<template>
    <AppLayout :title="titleText" subtitle="Penyusunan dokumen proposal unit SPPG">
        <Head :title="`${titleText} - SIPEGE`" />

        <div class="bg-white border border-slate-200 rounded-2xl p-6 sm:p-10 shadow-2xs flex flex-col items-center justify-center text-center min-h-[360px]">
            <div class="h-14 w-14 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mb-4">
                <CalendarRange v-if="scope === 'tahunan'" class="h-7 w-7" />
                <Calendar v-else class="h-7 w-7" />
            </div>
            <h2 class="text-base sm:text-lg font-extrabold text-slate-800">{{ titleText }}</h2>
            <p class="text-xs sm:text-sm text-slate-500 mt-1.5 max-w-md">
                Halaman {{ titleText }} saat ini belum memiliki isi dan akan dilengkapi pada pembaruan berikutnya.
            </p>
        </div>
    </AppLayout>
</template>
