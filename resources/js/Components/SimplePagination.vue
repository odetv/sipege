<script setup>
import { computed } from 'vue';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

const props = defineProps({
    currentPage: {
        type: Number,
        required: true,
    },
    totalItems: {
        type: Number,
        required: true,
    },
    perPage: {
        type: Number,
        default: 10,
    },
    itemLabel: {
        type: String,
        default: 'data',
    },
});

const emit = defineEmits(['update:currentPage']);

const totalPages = computed(() => Math.max(1, Math.ceil((props.totalItems || 0) / props.perPage)));
const safeCurrent = computed(() => Math.min(Math.max(1, props.currentPage || 1), totalPages.value));

const startItem = computed(() => {
    if (!props.totalItems) return 0;
    return (safeCurrent.value - 1) * props.perPage + 1;
});

const endItem = computed(() => {
    if (!props.totalItems) return 0;
    return Math.min(safeCurrent.value * props.perPage, props.totalItems);
});

const visiblePages = computed(() => {
    const total = totalPages.value;
    const current = safeCurrent.value;
    if (total <= 5) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }
    const pages = [1];
    const start = Math.max(2, current - 1);
    const end = Math.min(total - 1, current + 1);
    if (start > 2) pages.push('...');
    for (let p = start; p <= end; p++) pages.push(p);
    if (end < total - 1) pages.push('...');
    pages.push(total);
    return pages;
});

function goToPage(page) {
    if (typeof page !== 'number') return;
    if (page < 1 || page > totalPages.value || page === safeCurrent.value) return;
    emit('update:currentPage', page);
}
</script>

<template>
    <div
        v-if="totalItems > 0"
        class="px-4 py-3 bg-slate-50/80 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-2.5 text-xs text-slate-600"
    >
        <div class="text-[11px] text-slate-500">
            Menampilkan
            <span class="font-bold text-slate-800">{{ startItem }}-{{ endItem }}</span>
            dari
            <span class="font-bold text-slate-800">{{ totalItems }}</span>
            {{ itemLabel }}
        </div>

        <div v-if="totalPages > 1" class="flex items-center gap-1">
            <button
                type="button"
                @click="goToPage(safeCurrent - 1)"
                :disabled="safeCurrent <= 1"
                class="inline-flex items-center justify-center h-7 px-2 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                title="Halaman Sebelumnya"
            >
                <ChevronLeft class="h-3.5 w-3.5" />
            </button>

            <template v-for="(p, idx) in visiblePages" :key="'pg-' + idx + '-' + p">
                <span v-if="p === '...'" class="px-1.5 text-[11px] text-slate-400 select-none">...</span>
                <button
                    v-else
                    type="button"
                    @click="goToPage(p)"
                    :class="[
                        'inline-flex items-center justify-center min-w-[28px] h-7 px-2 rounded-lg text-[11px] font-bold transition-colors cursor-pointer border',
                        p === safeCurrent
                            ? 'bg-sky-600 text-white border-sky-600 shadow-2xs'
                            : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    {{ p }}
                </button>
            </template>

            <button
                type="button"
                @click="goToPage(safeCurrent + 1)"
                :disabled="safeCurrent >= totalPages"
                class="inline-flex items-center justify-center h-7 px-2 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                title="Halaman Berikutnya"
            >
                <ChevronRight class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>
</template>
