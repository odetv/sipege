<script setup>
import { ref, watch, onMounted, onUnmounted } from "vue";
import { X, ChefHat } from "lucide-vue-next";
import WorkOrderManualEditor from "./WorkOrderManualEditor.vue";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    workOrder: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(["close", "saved"]);

watch(
    () => props.show,
    (val) => {
        if (typeof document !== "undefined") {
            document.body.style.overflow = val ? "hidden" : "";
        }
    },
    { immediate: true }
);

function handleKeydown(e) {
    if (e.key === "Escape" && props.show) {
        handleClose();
    }
}

onMounted(() => window.addEventListener("keydown", handleKeydown));
onUnmounted(() => {
    window.removeEventListener("keydown", handleKeydown);
    if (typeof document !== "undefined") {
        document.body.style.overflow = "";
    }
});

const editorRef = ref(null);

function handleSaved() {
    emit("saved");
}

function handleClose() {
    if (editorRef.value?.isFormDirty) {
        editorRef.value.handleRequestClose();
        return;
    }
    emit("close");
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && workOrder"
            role="dialog"
            aria-modal="true"
            aria-labelledby="wo-manual-edit-modal-title"
            class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/60 flex items-center justify-center p-3 sm:p-5" style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
        >
            <div
                class="bg-white rounded-3xl shadow-lg border border-slate-200 w-full max-w-5xl max-h-[92vh] flex flex-col overflow-hidden"
            >
                <div class="px-6 py-4 bg-slate-900 text-white flex items-start sm:items-center justify-between gap-3 shrink-0 border-b border-slate-800">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="h-10 w-10 rounded-2xl bg-amber-900/50 border border-amber-400/30 flex items-center justify-center text-amber-300 shrink-0">
                            <ChefHat class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 id="wo-manual-edit-modal-title" class="text-sm sm:text-base font-bold text-white leading-tight">
                                    Editor Work Order Manual
                                </h3>
                                <span class="px-2 py-0.5 rounded-lg bg-amber-900/50 border border-amber-400/30 text-xs font-semibold text-amber-200 shrink-0">
                                    Mode Manual
                                </span>
                            </div>
                            <p class="text-xs text-slate-300 mt-0.5 font-medium truncate">
                                {{ workOrder.nomor_wo }} &bull; {{ workOrder.nama_menu || 'Belum ada nama menu' }}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="handleClose"
                        aria-label="Tutup modal editor work order manual"
                        class="h-10 w-10 flex items-center justify-center rounded-xl text-slate-300 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                        title="Tutup Modal"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto flex-1 bg-slate-50">
                    <WorkOrderManualEditor
                        ref="editorRef"
                        :work-order="workOrder"
                        :kelompok-list="kelompokList"
                        :is-embedded="false"
                        @saved="handleSaved"
                        @back="emit('close')"
                    />
                </div>
            </div>
        </div>
    </Teleport>
</template>
