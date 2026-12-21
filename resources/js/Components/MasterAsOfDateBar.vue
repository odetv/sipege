<script setup>
import { Calendar, RotateCcw, History } from "lucide-vue-next";

const props = defineProps({
    asOfDate: { type: String, default: "" },
    entityLabel: { type: String, default: "Data" },
});

const emit = defineEmits(["change", "reset"]);

function formatTanggalIndo(tgl) {
    if (!tgl) return "";
    const d = new Date(String(tgl).slice(0, 10) + "T00:00:00");
    if (isNaN(d.getTime())) return tgl;
    return d.toLocaleDateString("id-ID", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}
</script>

<template>
    <div class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs text-xs">
            <div class="flex items-center gap-2 min-w-0">
                <History class="h-4 w-4 text-indigo-600 shrink-0" />
                <div class="min-w-0">
                    <span class="font-bold text-slate-800">Tinjau Kondisi Riil Per Tanggal</span>
                    <span class="hidden sm:inline text-slate-600 ml-1">
                        - lihat komposisi {{ entityLabel }} yang berlaku pada tanggal tertentu di masa lalu
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-1.5 w-full sm:w-auto">
                <div class="relative flex-1 sm:flex-initial">
                    <Calendar class="h-3.5 w-3.5 text-slate-600 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        :value="asOfDate || ''"
                        aria-label="Pilih tanggal peninjauan historis"
                        @change="emit('change', $event.target.value)"
                        type="date"
                        class="w-full sm:w-40 h-8 pl-8 pr-2.5 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-800 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus-visible:outline-none"
                    />
                </div>
                <button
                    v-if="asOfDate"
                    type="button"
                    @click="emit('reset')"
                    class="inline-flex items-center gap-1 h-8 px-2.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-700 cursor-pointer shrink-0"
                    title="Kembali ke data aktif saat ini"
                >
                    <RotateCcw class="h-3 w-3" />
                    <span>Saat Ini</span>
                </button>
            </div>
        </div>

        <div
            v-if="asOfDate"
            class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-950 text-xs"
        >
            <div class="flex items-center gap-2 min-w-0">
                <Calendar class="h-4 w-4 text-indigo-600 shrink-0" />
                <span class="font-semibold">
                    Menampilkan potret riil {{ entityLabel }} per <strong>{{ formatTanggalIndo(asOfDate) }}</strong> (Mode Arsip / Pratinjau Historis).
                </span>
            </div>
            <button
                type="button"
                @click="emit('reset')"
                class="text-[11px] font-bold text-indigo-700 hover:underline cursor-pointer shrink-0"
            >
                Kembali ke Data Terkini
            </button>
        </div>
    </div>
</template>
