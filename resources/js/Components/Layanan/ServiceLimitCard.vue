<script setup>
import { computed } from "vue";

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
    if (props.metrics.length === 2) return "grid-cols-1 md:grid-cols-2 md:divide-x md:divide-slate-200";
    return "grid-cols-1 md:grid-cols-3 md:divide-x md:divide-slate-200";
});

function formatPercent(val) {
    const num = Number(val ?? 0);
    if (!Number.isFinite(num)) return "0%";
    return (Number.isInteger(num) ? num : Number(num.toFixed(2))) + "%";
}

function getToneClasses(metric) {
    if (metric.unlimited) {
        return {
            text: "text-blue-700",
            bar: "bg-blue-600",
        };
    }
    const pct = Number(metric.percent ?? 0);
    if (pct >= 90) {
        return {
            text: "text-rose-700",
            bar: "bg-rose-600",
        };
    }
    if (pct >= 70) {
        return {
            text: "text-amber-800",
            bar: "bg-amber-600",
        };
    }
    return {
        text: "text-emerald-700",
        bar: "bg-emerald-600",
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
    <section class="rounded-xl bg-white border border-slate-200 overflow-hidden w-full min-w-0">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 min-w-0">
            <h3 class="text-xs font-semibold text-slate-800 break-words">
                {{ title }}
            </h3>
            <span
                v-if="badge"
                class="text-[11px] px-2 py-0.5 rounded-md bg-white text-slate-700 border border-slate-200 font-medium max-w-full break-words"
            >
                {{ badge }}
            </span>
        </div>

        <div :class="['grid divide-y md:divide-y-0 divide-slate-200 w-full min-w-0', gridClass]">
            <div
                v-for="(metric, idx) in metrics"
                :key="idx"
                class="p-4 space-y-2 min-w-0"
            >
                <div class="flex flex-wrap items-baseline justify-between gap-2 min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <span class="text-xs font-semibold text-slate-800 break-words">
                            {{ metric.label }}
                        </span>
                        <span
                            v-if="metric.periodBadge"
                            class="text-[11px] text-slate-600"
                        >
                            ({{ metric.periodBadge }})
                        </span>
                    </div>
                    <span
                        :class="[
                            'text-xs font-mono font-semibold shrink-0',
                            getToneClasses(metric).text,
                        ]"
                    >
                        {{ metric.unlimited ? "Tanpa Batas" : `${formatPercent(metric.percent)}` }}
                    </span>
                </div>

                <div class="h-1.5 w-full rounded-sm bg-slate-200 overflow-hidden">
                    <div
                        :class="['h-full rounded-sm transition-all duration-300', getToneClasses(metric).bar]"
                        :style="{ width: getBarWidth(metric) }"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-slate-600 min-w-0">
                    <span>
                        Terpakai: <strong class="text-slate-900 font-mono">{{ metric.usedLabel }}</strong>
                    </span>
                    <span>
                        Batas: <strong class="text-slate-800 font-mono">{{ metric.limitLabel }}</strong>
                    </span>
                    <span v-if="metric.remainingLabel" class="font-mono text-slate-700">
                        {{ metric.remainingLabel }}
                    </span>
                </div>

                <p v-if="metric.subtext" class="text-[11px] text-slate-600 leading-snug break-words">
                    {{ metric.subtext }}
                </p>
            </div>
        </div>
    </section>
</template>
