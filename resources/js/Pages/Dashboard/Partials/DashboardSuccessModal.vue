<script setup>
import { onMounted, onUnmounted } from "vue";
import { CheckCircle2 } from "lucide-vue-next";
import Button from "@/Components/ui/Button.vue";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    user: {
        type: Object,
        default: () => ({}),
    },
    message: {
        type: String,
        default: "Selamat! Data telah berhasil diinisialisasi dan siap untuk digunakan.",
    },
});

const emit = defineEmits(["close"]);

function handleKeydown(e) {
    if (props.show && e.key === "Escape") {
        e.preventDefault();
        emit("close");
    }
}

onMounted(() => document.addEventListener("keydown", handleKeydown));
onUnmounted(() => document.removeEventListener("keydown", handleKeydown));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 flex items-center justify-center p-4 sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-labelledby="dash-success-title"
            @click.self="emit('close')"
        >
            <div
                class="relative bg-white rounded-2xl shadow-lg border border-slate-200 w-full max-w-lg p-6 sm:p-8 text-center"
            >
                <div class="mx-auto w-14 h-14 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-700 mb-4">
                    <CheckCircle2 class="w-8 h-8" aria-hidden="true" />
                </div>

                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold mb-3">
                    <span>Inisialisasi Selesai</span>
                </div>

                <h2 id="dash-success-title" class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight mb-2">
                    Inisialisasi Berhasil
                </h2>

                <p class="text-sm font-medium text-slate-700 leading-relaxed mb-6">
                    {{ message }}
                </p>

                <div v-if="unitSppg || user" class="bg-slate-50 rounded-xl p-4 border border-slate-200 text-left space-y-2.5 mb-6">
                    <div v-if="unitSppg?.id_sppg" class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="text-slate-600 font-medium">ID SPPG:</span>
                        <span class="font-mono font-bold text-slate-900 bg-white px-2 py-0.5 rounded border border-slate-200">{{ unitSppg.id_sppg }}</span>
                    </div>
                    <div v-if="unitSppg?.nama" class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="text-slate-600 font-medium">Unit SPPG:</span>
                        <span class="font-bold text-slate-900 truncate max-w-[220px]">{{ unitSppg.nama }}</span>
                    </div>
                    <div v-if="user?.nama || user?.name" class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="text-slate-600 font-medium">Kepala SPPG:</span>
                        <span class="font-semibold text-slate-800 truncate max-w-[220px]">{{ user.nama || user.name }}</span>
                    </div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-600 font-medium">Status Operasional:</span>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            {{ unitSppg?.status || 'Operasional' }}
                        </span>
                    </div>
                </div>

                <Button
                    type="button"
                    class="w-full h-11 text-sm font-bold bg-primary hover:bg-blue-700 text-white rounded-xl cursor-pointer flex items-center justify-center"
                    @click="emit('close')"
                >
                    <span>Masuk ke Ringkasan Unit</span>
                </Button>
            </div>
        </div>
    </Teleport>
</template>

