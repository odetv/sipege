<script setup>
defineProps({
    activeTab: {
        type: String,
        default: "overview",
    },
    hideHeader: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div class="space-y-6 animate-pulse" aria-busy="true" aria-label="Memuat Dashboard">
        <!-- 1. HERO BANNER (4:3 foto + info SPPG) -->
        <template v-if="!hideHeader">
        <div
            class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-5"
        >
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4 sm:gap-5 flex-1">
                <div class="w-full sm:w-44 aspect-[4/3] rounded-2xl bg-slate-200/80 shrink-0"></div>
                <div class="space-y-2.5 flex-1 min-w-0 w-full">
                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="h-5 w-28 rounded-full bg-slate-200/80"></div>
                        <div class="h-5 w-24 rounded-full bg-slate-100"></div>
                    </div>
                    <div class="h-7 w-64 sm:w-80 max-w-full rounded-lg bg-slate-200/90"></div>
                    <div class="h-4 w-52 rounded bg-slate-100"></div>
                    <div class="flex items-center gap-2 pt-1">
                        <div class="h-4 w-36 rounded bg-slate-100"></div>
                        <div class="h-4 w-28 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-2.5 shrink-0">
                <div class="h-9 w-28 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                <div class="h-9 w-32 rounded-xl bg-slate-200/80"></div>
            </div>
        </div>

        <!-- 2. METRIC CARDS (4 KOLOM) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div
                v-for="i in 4"
                :key="i"
                class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3"
            >
                <div class="flex items-center justify-between">
                    <div class="h-3.5 w-24 rounded bg-slate-200/80"></div>
                    <div class="w-9 h-9 rounded-xl bg-slate-100"></div>
                </div>
                <div class="space-y-1.5">
                    <div class="h-6 w-32 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-40 rounded bg-slate-100"></div>
                </div>
            </div>
        </div>
        </template>

        <!-- 3. KEUANGAN SUMMARY BAR -->
        <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-slate-100"></div>
                    <div class="h-4 w-48 rounded bg-slate-200/80"></div>
                </div>
                <div class="h-7 w-28 rounded-lg bg-slate-100"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div
                    v-for="i in 4"
                    :key="i"
                    class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-2"
                >
                    <div class="h-3 w-28 rounded bg-slate-200/70"></div>
                    <div class="h-6 w-36 rounded bg-slate-200/90"></div>
                    <div class="h-2.5 w-24 rounded bg-slate-100"></div>
                </div>
            </div>
        </div>

        <!-- 4. NAV TABS (5 TABS) -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
            <div
                v-for="w in ['w-32', 'w-32', 'w-36', 'w-40', 'w-36']"
                :key="w"
                :class="['h-10 rounded-xl bg-white border border-slate-200/80 shrink-0', w]"
            ></div>
        </div>

        <!-- 5. ACTIVE TAB BODY -->
        <div
            v-if="activeTab === 'maps'"
            class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4"
        >
            <div class="flex items-center justify-between">
                <div class="h-5 w-52 rounded bg-slate-200/80"></div>
                <div class="h-8 w-28 rounded-xl bg-slate-100"></div>
            </div>
            <div class="h-[420px] w-full rounded-2xl bg-slate-100 border border-slate-200/70"></div>
        </div>

        <div
            v-else-if="activeTab === 'pengawas_gizi' || activeTab === 'pengawas_keuangan'"
            class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-4"
        >
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-2xl bg-slate-200/80 shrink-0"></div>
                <div class="space-y-2 flex-1">
                    <div class="h-5 w-48 rounded bg-slate-200/90"></div>
                    <div class="h-3.5 w-36 rounded bg-slate-100"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                <div v-for="i in 6" :key="i" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/60 space-y-1.5">
                    <div class="h-3 w-20 rounded bg-slate-200/70"></div>
                    <div class="h-4 w-36 rounded bg-slate-200/90"></div>
                </div>
            </div>
        </div>

        <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                    <div class="h-8 w-24 rounded-lg bg-slate-100"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div v-for="i in 8" :key="i" class="space-y-1.5">
                        <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                        <div class="h-9 w-full rounded-xl bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                <div class="h-5 w-40 rounded bg-slate-200/90"></div>
                <div class="h-64 w-full rounded-xl bg-slate-100 border border-slate-200/70"></div>
                <div class="space-y-1.5">
                    <div class="h-3.5 w-full rounded bg-slate-100"></div>
                    <div class="h-3.5 w-3/4 rounded bg-slate-100"></div>
                </div>
            </div>
        </div>
    </div>
</template>
