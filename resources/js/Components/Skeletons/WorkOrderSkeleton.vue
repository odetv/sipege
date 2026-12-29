<script setup>
defineProps({
    variant: {
        type: String,
        default: "daftar", // 'daftar' | 'perencanaan'
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Work Order">
        <template v-if="variant === 'perencanaan'">
            <!-- Header + Method Switcher -->
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-2">
                    <div class="h-6 w-56 rounded-lg bg-slate-200/90"></div>
                    <div class="h-3.5 w-80 max-w-full rounded bg-slate-100"></div>
                </div>
                <div class="flex items-center gap-2">
                    <div class="h-10 w-36 rounded-xl bg-slate-200/80"></div>
                    <div class="h-10 w-36 rounded-xl bg-slate-100"></div>
                </div>
            </div>

            <!-- Nomor WO & Calendar Picker -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                    <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                    <div class="h-10 w-full rounded-xl bg-slate-100"></div>
                    <div class="h-64 w-full rounded-xl bg-slate-100/90 border border-slate-200/60"></div>
                </div>
                <div class="lg:col-span-7 space-y-4">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div v-for="i in 4" :key="i" class="p-3.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                            <div class="h-3 w-20 rounded bg-slate-200/70"></div>
                            <div class="h-6 w-16 rounded bg-slate-200/90"></div>
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="h-5 w-48 rounded bg-slate-200/80"></div>
                            <div class="h-8 w-44 rounded-xl bg-slate-100"></div>
                        </div>
                        <div v-for="row in 6" :key="row" class="h-12 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                    </div>
                </div>
            </div>
        </template>

        <template v-else>
            <!-- Daftar WO Header -->
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-2 min-w-0">
                    <div class="h-6 w-52 max-w-full rounded-lg bg-slate-200/90"></div>
                    <div class="h-3.5 w-full sm:w-72 max-w-full rounded bg-slate-100"></div>
                </div>
                <div class="h-10 w-36 rounded-xl bg-slate-200/80"></div>
            </div>

            <!-- Main Card: 3 KPI + PeriodFilter + Grid -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div v-for="i in 3" :key="i" class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/70 space-y-2">
                        <div class="h-3 w-28 rounded bg-slate-200/80"></div>
                        <div class="h-7 w-16 rounded bg-slate-200/90"></div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="h-9 w-56 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-36 rounded-xl bg-slate-100"></div>
                    </div>
                    <div class="h-9 w-44 rounded-xl bg-slate-100"></div>
                </div>

                <!-- 3-Col WO Card Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div
                        v-for="card in 6"
                        :key="card"
                        class="rounded-2xl border border-slate-200/80 p-4 space-y-3 bg-white"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="space-y-1.5">
                                <div class="h-4 w-32 rounded bg-slate-200/90"></div>
                                <div class="h-3 w-24 rounded bg-slate-100"></div>
                            </div>
                            <div class="h-5 w-20 rounded-full bg-slate-100"></div>
                        </div>
                        <div class="h-14 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                            <div class="h-4 w-24 rounded bg-slate-100"></div>
                            <div class="flex items-center gap-1.5">
                                <div class="w-8 h-8 rounded-lg bg-slate-100"></div>
                                <div class="h-8 w-20 rounded-lg bg-slate-200/80"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
