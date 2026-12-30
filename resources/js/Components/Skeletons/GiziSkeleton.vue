<script setup>
defineProps({
    activeTab: {
        type: String,
        default: "database-pangan",
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Modul Gizi">
        <!-- Gizi Kalender Menu -->
        <template v-if="activeTab === 'kalender-menu'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-44 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="h-8 w-44 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-full sm:w-56 max-w-full rounded-xl bg-slate-100"></div>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[640px] grid grid-cols-7 gap-2">
                        <div v-for="d in 7" :key="`h-${d}`" class="h-7 rounded-lg bg-slate-100"></div>
                        <div v-for="c in 35" :key="`c-${c}`" class="min-h-[104px] rounded-xl bg-slate-50 border border-slate-200/70 p-2 space-y-1.5">
                            <div class="h-3 w-6 rounded bg-slate-200/80"></div>
                            <div class="h-3 w-full rounded bg-slate-200/60"></div>
                            <div class="h-3 w-2/3 rounded bg-slate-100"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Gizi Bank Resep -->
        <template v-else-if="activeTab === 'resep' || activeTab === 'resep-makanan'">
            <div class="p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                        <div class="space-y-2 min-w-0 flex-1">
                            <div class="h-5 w-60 max-w-full rounded-md bg-slate-200/90"></div>
                            <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 shrink-0">
                        <div class="h-10 w-28 rounded-xl bg-slate-100 border border-slate-200/80"></div>
                        <div class="h-10 w-40 rounded-xl bg-slate-200/80"></div>
                    </div>
                </div>
                <div class="pt-6 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div v-for="i in 3" :key="i" class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="w-10 h-10 rounded-xl bg-slate-200/80 shrink-0"></div>
                        <div class="space-y-1.5 flex-1">
                            <div class="h-3 w-28 rounded bg-slate-200/80"></div>
                            <div class="h-6 w-16 rounded bg-slate-200"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
                <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                <div class="h-9 w-full sm:w-48 max-w-full rounded-xl bg-slate-100"></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div v-for="c in 6" :key="c" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3">
                    <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                    <div class="h-16 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                    <div class="space-y-1.5">
                        <div class="h-3 w-full rounded bg-slate-100"></div>
                        <div class="h-3 w-4/5 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Gizi Rancang Menu (Otomatis / Manual) -->
        <template v-else-if="['rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu'].includes(activeTab)">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-1.5">
                        <div class="h-6 w-56 rounded-lg bg-slate-200/90"></div>
                        <div class="h-3.5 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                    <div class="h-10 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <div class="h-9 w-full sm:w-72 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-full sm:w-48 max-w-full rounded-xl bg-slate-100"></div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 pt-2">
                    <div v-for="c in 6" :key="c" class="p-4 rounded-2xl border border-slate-200/80 space-y-3 bg-slate-50/40">
                        <div class="flex items-center justify-between">
                            <div class="h-4 w-28 rounded bg-slate-200/90"></div>
                            <div class="h-5 w-20 rounded-full bg-slate-100"></div>
                        </div>
                        <div class="h-14 rounded-xl bg-white border border-slate-200/70"></div>
                        <div class="h-8 w-full rounded-xl bg-slate-200/70"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Database Pangan / Analisa PM / Daftar Menu -->
        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div
                v-if="activeTab === 'database-pangan' || activeTab === 'tkpi'"
                class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center gap-2"
            >
                <div v-for="i in 4" :key="i" class="h-10 w-36 rounded-xl bg-slate-100"></div>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-20 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-28 rounded bg-slate-100"></div>
                </div>
            </div>

            <div v-if="activeTab === 'analisa-pm'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div v-for="i in 2" :key="i" class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3">
                    <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                    <div class="grid grid-cols-3 gap-2.5">
                        <div v-for="j in 3" :key="j" class="h-16 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                    </div>
                </div>
            </div>

            <div
                v-if="activeTab === 'daftar-menu'"
                class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200/80 flex flex-wrap items-center justify-between gap-3"
            >
                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <div class="h-8 w-20 rounded-xl bg-white border border-emerald-200/80"></div>
                    <div class="h-8 w-20 rounded-xl bg-emerald-200/70"></div>
                    <div class="h-8 w-20 rounded-xl bg-white border border-emerald-200/80"></div>
                    <div class="h-8 w-full sm:w-64 max-w-full rounded-xl bg-white border border-emerald-200/80"></div>
                </div>
                <div class="h-8 w-8 rounded-xl bg-white border border-emerald-200/80"></div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                        <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-24 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-32 rounded-xl bg-slate-200/90"></div>
                    </div>
                </div>
                <div class="p-4 space-y-2.5">
                    <div
                        v-for="row in 6"
                        :key="row"
                        class="p-3 rounded-xl bg-slate-50 border border-slate-200/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                    >
                        <div class="space-y-1.5 flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <div class="h-5 w-28 rounded-md bg-blue-100/80"></div>
                                <div class="h-4 w-40 max-w-full rounded bg-slate-200/90"></div>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <div v-for="b in 4" :key="b" class="h-4 w-16 rounded bg-slate-200/60"></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <div class="h-6 w-24 rounded-full bg-emerald-100/80"></div>
                            <div class="h-8 w-20 rounded-lg bg-slate-200/80"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
