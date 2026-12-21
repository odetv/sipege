<script setup>
import { Calendar, History, PencilLine } from "lucide-vue-next";

defineProps({
    isEditing: { type: Boolean, default: false },
    historyMode: { type: String, default: "versioned" },
    berlakuMulai: { type: String, default: "" },
    alasanPerubahan: { type: String, default: "" },
    entityLabel: { type: String, default: "data ini" },
});

const emit = defineEmits([
    "update:historyMode",
    "update:berlakuMulai",
    "update:alasanPerubahan",
]);
</script>

<template>
    <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/40 p-3.5 space-y-2.5 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 text-indigo-900 font-extrabold text-[11.5px]">
                <History class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                <span>{{ isEditing ? "Efektivitas & Jejak Riwayat Perubahan" : "Tanggal Mulai Berlaku Data Awal" }}</span>
            </div>
            <span class="text-[10.5px] font-semibold text-indigo-800 bg-white px-2 py-0.5 rounded-md border border-indigo-200/80">
                Riwayat Per Tanggal Terjaga
            </span>
        </div>

        <div v-if="isEditing" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <button
                type="button"
                @click="emit('update:historyMode', 'versioned')"
                :class="[
                    'flex items-start gap-2 p-2.5 rounded-xl border text-left transition-all cursor-pointer',
                    historyMode === 'versioned'
                        ? 'bg-white border-indigo-500 ring-2 ring-indigo-500/15 shadow-2xs'
                        : 'bg-white/60 border-slate-200 hover:bg-white',
                ]"
            >
                <Calendar class="h-4 w-4 text-indigo-600 shrink-0 mt-0.5" />
                <div class="min-w-0">
                    <p class="font-bold text-slate-900 text-[11px]">Perubahan per Tanggal</p>
                    <p class="text-[10.5px] text-slate-600 leading-snug mt-0.5">
                        Arsip tanggal sebelumnya tetap utuh. Versi baru berlaku mulai tanggal dipilih.
                    </p>
                </div>
            </button>

            <button
                type="button"
                @click="emit('update:historyMode', 'typo')"
                :class="[
                    'flex items-start gap-2 p-2.5 rounded-xl border text-left transition-all cursor-pointer',
                    historyMode === 'typo'
                        ? 'bg-white border-amber-500 ring-2 ring-amber-500/15 shadow-2xs'
                        : 'bg-white/60 border-slate-200 hover:bg-white',
                ]"
            >
                <PencilLine class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                <div class="min-w-0">
                    <p class="font-bold text-slate-900 text-[11px]">Koreksi Typo / Salah Input</p>
                    <p class="text-[10.5px] text-slate-600 leading-snug mt-0.5">
                        Perbaiki versi terakhir tanpa memecah rentang tanggal riwayat.
                    </p>
                </div>
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div v-if="!isEditing || historyMode === 'versioned'" class="space-y-1">
                <label for="master-eff-berlaku-mulai" class="block text-[11px] font-bold text-slate-700">
                    Berlaku Mulai Tanggal <span class="text-slate-600 font-normal">(Default hari ini)</span>
                </label>
                <input
                    id="master-eff-berlaku-mulai"
                    :value="berlakuMulai"
                    @input="emit('update:berlakuMulai', $event.target.value)"
                    type="date"
                    class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus-visible:outline-none"
                />
            </div>

            <div :class="[!isEditing || historyMode === 'versioned' ? '' : 'sm:col-span-2', 'space-y-1']">
                <label for="master-eff-alasan" class="block text-[11px] font-bold text-slate-700">
                    Alasan / Catatan Perubahan <span class="text-slate-600 font-normal">(Opsional)</span>
                </label>
                <input
                    id="master-eff-alasan"
                    :value="alasanPerubahan"
                    @input="emit('update:alasanPerubahan', $event.target.value)"
                    type="text"
                    maxlength="255"
                    :placeholder="
                        historyMode === 'typo'
                            ? 'Contoh: Perbaikan ejaan nama / nomor rekening'
                            : `Contoh: Perubahan ${entityLabel} per tanggal berjalan`
                    "
                    class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus-visible:outline-none"
                />
            </div>
        </div>
    </div>
</template>
