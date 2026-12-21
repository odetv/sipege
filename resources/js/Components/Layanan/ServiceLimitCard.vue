<script setup>
import { computed } from "vue";
import { Gauge } from "lucide-vue-next";

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    badge: {
        type: String,
        default: "",
    },
    metrics: {
        type: Array,
        default: () => [],
    },
});

const gridClass = computed(() => {
    if (props.metrics.length <= 1) return "grid-cols-1";
    if (props.metrics.length === 2) return "grid-cols-1 sm:grid-cols-2";
    return "grid-cols-1 sm:grid-cols-2 lg:grid-cols-3";
});

function formatPercent(val) {
    const num = Number(val ?? 0);
    if (!Number.isFinite(num)) return "0%";
    return (Number.isInteger(num) ? num : Number(num.toFixed(2))) + "%";
}

function getToneClasses(metric) {
    if (metric.unlimited) {
        return {
            badge: "bg-sky-50 text-sky-700 border-sky-200",
            bar: "bg-sky-400",
        };
    }
    const pct = Number(metric.percent ?? 0);
    if (pct >= 90) {
        return {
            badge: "bg-rose-50 text-rose-700 border-rose-200",
            bar: "bg-rose-500",
        };
    }
    if (pct >= 70) {
        return {
            badge: "bg-amber-50 text-amber-700 border-amber-200",
            bar: "bg-amber-500",
        };
    }
    return {
        badge: "bg-emerald-50 text-emerald-700 border-emerald-200",
        bar: "bg-emerald-500",
    };
}

function getBarWidth(metric) {
    if (metric.unlimited) return "100%";
    const pct = Number(metric.percent ?? 0);
    if (pct <= 0) return "0%";
    return `${Math.max(2, Math.min(100, pct))}%`;
}
</script>

<template>
    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-2.5 w-full min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
            <div class="flex items-center gap-2 min-w-0 flex-1">
                <div class="p-1.5 rounded-lg bg-slate-50 border border-slate-200 text-slate-700 shrink-0">
                    <Gauge class="h-3.5 w-3.5" />
                </div>
                <span class="text-xs font-bold text-slate-800 break-words leading-snug">{{ title }}</span>
            </div>
            <span
                v-if="badge"
                class="text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 font-semibold max-w-full break-words leading-snug"
            >
                {{ badge }}
            </span>
        </div>

        <div :class="['grid gap-2.5 w-full min-w-0', gridClass]">
            <div
                v-for="(metric, idx) in metrics"
                :key="idx"
                class="p-2.5 rounded-lg bg-slate-50/70 border border-slate-200/80 space-y-1.5 min-w-0 overflow-hidden"
            >
                <div class="flex flex-wrap items-center justify-between gap-1.5 min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0 flex-1">
                        <span class="text-[11px] font-bold text-slate-700 break-words leading-tight">
                            {{ metric.label }}
                        </span>
                        <span
                            v-if="metric.periodBadge"
                            class="text-[9px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/80 font-semibold max-w-full"
                        >
                            {{ metric.periodBadge }}
                        </span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded border font-mono font-bold shrink-0',
                            getToneClasses(metric).badge,
                        ]"
                    >
                        {{ metric.unlimited ? "Tanpa Batas" : `${formatPercent(metric.percent)} Terpakai` }}
                    </span>
                </div>

                <div class="h-2 w-full rounded-md bg-slate-200/80 overflow-hidden">
                    <div
                        :class="['h-full rounded-md transition-all duration-300', getToneClasses(metric).bar]"
                        :style="{ width: getBarWidth(metric) }"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-[10.5px] font-medium text-slate-600 min-w-0">
                    <span class="break-words min-w-0">
                        Terpakai: <strong class="text-slate-900 font-mono">{{ metric.usedLabel }}</strong>
                        <span class="mx-1 text-slate-500">&bull;</span>
                        Limit: <strong class="text-slate-900 font-mono">{{ metric.limitLabel }}</strong>
                    </span>
                    <span v-if="metric.remainingLabel" class="text-slate-600 font-mono shrink-0">
                        {{ metric.remainingLabel }}
                    </span>
                </div>

                <p v-if="metric.subtext" class="text-[10.5px] text-slate-600 break-words leading-snug">
                    {{ metric.subtext }}
                </p>
            </div>
        </div>
    </div>
</template>
