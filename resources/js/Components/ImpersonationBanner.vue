<script setup>
import { computed } from "vue";
import { ArrowLeft, Eye, ShieldAlert } from "lucide-vue-next";
import {
    activeImpersonation,
    formatImpersonationRole,
    isLeavingImpersonation,
    leaveImpersonation,
} from "@/Services/impersonationState";

const props = defineProps({
    variant: {
        type: String,
        default: "bar", // 'bar' | 'floating'
    },
});

const info = computed(() => activeImpersonation.value);
const roleLabel = computed(() => formatImpersonationRole(info.value?.target_role));
</script>

<template>
    <div
        v-if="info && info.active && variant === 'bar'"
        role="region"
        aria-label="Banner mode tinjau akun pengguna"
        class="bg-slate-900 text-white border-b border-slate-700 px-4 sm:px-6 lg:px-8 py-2 shrink-0 print:hidden"
    >
        <div class="flex flex-wrap items-center justify-between gap-2.5 text-xs">
            <div class="flex items-center gap-2 min-w-0 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-amber-400/15 text-amber-300 border border-amber-400/30 font-bold shrink-0">
                    <Eye class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>Mode Tinjau Akun</span>
                </span>
                <span class="text-slate-200 truncate">
                    Melihat sebagai
                    <strong class="text-white">{{ info.target_nama }}</strong>
                    <span class="text-slate-400 ml-1">({{ info.target_email }})</span>
                </span>
                <span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-700 text-[10.5px] font-semibold text-slate-200 shrink-0">
                    {{ roleLabel }}<template v-if="info.target_jabatan"> &bull; {{ info.target_jabatan }}</template>
                </span>
            </div>

            <button
                type="button"
                @click="leaveImpersonation"
                :disabled="isLeavingImpersonation"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold text-xs transition-colors cursor-pointer disabled:opacity-60 shrink-0"
            >
                <ArrowLeft class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>{{ isLeavingImpersonation ? "Kembali..." : "Kembali ke Superadmin" }}</span>
            </button>
        </div>
    </div>

    <div
        v-else-if="info && info.active && variant === 'floating'"
        role="region"
        aria-label="Banner mode tinjau akun pengguna"
        class="fixed bottom-4 left-4 right-4 sm:left-1/2 sm:right-auto sm:-translate-x-1/2 sm:w-auto sm:max-w-2xl z-[99960] print:hidden"
    >
        <div class="rounded-xl bg-slate-900 text-white border border-slate-700 shadow-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-lg bg-amber-400/15 border border-amber-400/30 text-amber-300 flex items-center justify-center shrink-0">
                    <ShieldAlert class="w-4 h-4" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="font-bold text-white truncate">
                        Meninjau: {{ info.target_nama }}
                        <span class="font-normal text-slate-300">({{ roleLabel }})</span>
                    </p>
                    <p class="text-[11px] text-slate-400 truncate">
                        {{ info.target_email }} &bull; Superadmin: {{ info.impersonator_nama }}
                    </p>
                </div>
            </div>

            <button
                type="button"
                @click="leaveImpersonation"
                :disabled="isLeavingImpersonation"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold text-xs transition-colors cursor-pointer disabled:opacity-60 shrink-0 ml-auto"
            >
                <ArrowLeft class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>{{ isLeavingImpersonation ? "Kembali..." : "Kembali ke Superadmin" }}</span>
            </button>
        </div>
    </div>
</template>
