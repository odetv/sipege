<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import {
    Download,
    ChevronDown,
    FileSpreadsheet,
    FileText,
    Loader2,
} from "lucide-vue-next";

defineProps({
    excelUrl: {
        type: String,
        required: true,
    },
    isExportingPdf: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["export-pdf"]);

const isOpen = ref(false);
const containerRef = ref(null);

function toggleMenu() {
    isOpen.value = !isOpen.value;
}

function handlePdfClick() {
    isOpen.value = false;
    emit("export-pdf");
}

function handleClickOutside(e) {
    if (containerRef.value && !containerRef.value.contains(e.target)) {
        isOpen.value = false;
    }
}

function handleKeydown(e) {
    if (e.key === "Escape") {
        isOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener("click", handleClickOutside);
    document.addEventListener("keydown", handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener("click", handleClickOutside);
    document.removeEventListener("keydown", handleKeydown);
});
</script>

<template>
    <div ref="containerRef" class="relative inline-block">
        <button
            type="button"
            @click="toggleMenu"
            :disabled="disabled || isExportingPdf"
            class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer whitespace-nowrap disabled:opacity-60"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
        >
            <Loader2
                v-if="isExportingPdf"
                class="h-3.5 w-3.5 text-emerald-600 animate-spin shrink-0"
            />
            <Download
                v-else
                class="h-3.5 w-3.5 text-emerald-600 shrink-0"
            />
            <span>Export</span>
            <ChevronDown class="h-3.5 w-3.5 text-slate-400 shrink-0" />
        </button>

        <div
            v-if="isOpen"
            role="menu"
            class="absolute right-0 mt-1.5 w-48 rounded-xl bg-white border border-slate-200 shadow-lg py-1.5 z-50"
        >
            <a
                :href="excelUrl"
                role="menuitem"
                @click="isOpen = false"
                class="w-full px-3.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-2.5 transition-colors"
            >
                <FileSpreadsheet class="w-4 h-4 text-emerald-600 shrink-0" />
                <span>Export Excel</span>
            </a>
            <button
                type="button"
                role="menuitem"
                @click="handlePdfClick"
                class="w-full px-3.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-rose-50 hover:text-rose-800 flex items-center gap-2.5 transition-colors cursor-pointer"
            >
                <FileText class="w-4 h-4 text-rose-600 shrink-0" />
                <span>Export PDF</span>
            </button>
        </div>
    </div>
</template>
