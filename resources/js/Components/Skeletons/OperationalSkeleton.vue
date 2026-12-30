<script setup>
defineProps({
    variant: {
        type: String,
        default: "penerimaan",
        // 'label' | 'residu' | 'penerimaan' | 'keamanan' | 'laporan-harian' | 'laporan-mingguan' | 'petunjuk' | 'layanan'
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Halaman Operasional">
        <!-- LABEL SPPG -->
        <template v-if="variant === 'label'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-44 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <div class="h-9 w-32 rounded-xl bg-slate-200/80"></div>
                    <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                </div>
                <div class="flex items-center gap-2">
                    <div class="h-9 w-40 rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <div class="lg:col-span-6 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                    <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                    <div v-for="i in 6" :key="i" class="space-y-1.5">
                        <div class="h-3 w-28 rounded bg-slate-200/70"></div>
                        <div class="h-10 w-full rounded-xl bg-slate-100"></div>
                    </div>
                </div>
                <div class="lg:col-span-6 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                    <div class="h-5 w-40 rounded bg-slate-200/90"></div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-for="c in 4" :key="c" class="h-44 rounded-xl bg-slate-100 border border-slate-200/70 p-3 space-y-2">
                            <div class="h-4 w-28 rounded bg-slate-200/80"></div>
                            <div class="h-3 w-full rounded bg-slate-200/60"></div>
                            <div class="h-3 w-3/4 rounded bg-slate-200/60"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- LAPORAN HARIAN & MINGGUAN (Standard White Header Card) -->
        <template v-else-if="variant === 'laporan-harian' || variant === 'laporan-mingguan'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <div class="h-5 w-56 max-w-full rounded-md bg-slate-200/90"></div>
                            <div class="h-5 w-28 rounded-full bg-slate-100"></div>
                        </div>
                        <div class="h-3 w-96 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <div class="h-9 w-28 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                    <div class="h-9 w-32 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <div class="h-8 w-24 rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-32 rounded-xl bg-slate-200/80"></div>
                    <div class="h-8 w-44 rounded-xl bg-slate-100"></div>
                </div>
                <div class="h-8 w-28 rounded-xl bg-slate-100"></div>
            </div>

            <div v-if="variant === 'laporan-mingguan'" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-28 rounded bg-slate-200/90"></div>
                </div>
            </div>

            <div class="flex items-center gap-2 overflow-x-auto">
                <div v-for="i in (variant === 'laporan-mingguan' ? 4 : 3)" :key="i" class="h-10 w-40 rounded-xl bg-white border border-slate-200/80 shrink-0"></div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                <div class="h-5 w-52 rounded bg-slate-200/90"></div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div v-for="c in 3" :key="c" class="rounded-2xl bg-slate-50 border border-slate-200/70 p-4 space-y-3">
                        <div class="h-36 rounded-xl bg-slate-200/70"></div>
                        <div class="h-4 w-32 rounded bg-slate-200/80"></div>
                        <div class="h-3 w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- PETUNJUK / SOP -->
        <template v-else-if="variant === 'petunjuk'">
            <div class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-2 flex-1">
                    <div class="h-5 w-40 rounded-full bg-slate-100"></div>
                    <div class="h-7 w-64 rounded-lg bg-slate-200/90"></div>
                    <div class="h-3.5 w-96 max-w-full rounded bg-slate-100"></div>
                </div>
                <div class="h-10 w-28 rounded-xl bg-slate-100"></div>
            </div>
            <div class="flex items-center gap-2 overflow-x-auto">
                <div v-for="i in 5" :key="i" class="h-10 w-28 rounded-xl bg-white border border-slate-200/80 shrink-0"></div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                <div v-for="i in 5" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-20 rounded bg-slate-200/70"></div>
                    <div class="h-6 w-12 rounded bg-slate-200/90"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4">
                <div v-for="c in 8" :key="c" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3">
                    <div class="w-12 h-12 rounded-xl bg-slate-100"></div>
                    <div class="h-4 w-3/4 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-full rounded bg-slate-100"></div>
                    <div class="h-8 w-full rounded-xl bg-slate-100"></div>
                </div>
            </div>
        </template>

        <!-- LAYANAN TERPADU ADMIN -->
        <template v-else-if="variant === 'layanan'">
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                <div class="h-6 w-52 rounded-lg bg-slate-200/90"></div>
                <div class="h-3.5 w-80 max-w-full rounded bg-slate-100"></div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div v-for="i in 4" :key="i" class="h-14 rounded-2xl bg-white border border-slate-200/80 shadow-2xs"></div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-20 rounded bg-slate-200/70"></div>
                    <div class="h-6 w-24 rounded bg-slate-200/90"></div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="f in 6" :key="f" class="h-10 rounded-xl bg-slate-100"></div>
                </div>
                <div class="flex justify-end gap-2">
                    <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-32 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>
        </template>

        <!-- PERSURATAN -->
        <template v-else-if="variant === 'persuratan'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>
            <div class="flex items-center gap-2 overflow-x-auto pb-1">
                <div v-for="i in 5" :key="i" class="h-10 w-32 rounded-xl bg-white border border-slate-200/80 shrink-0"></div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-16 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-28 rounded bg-slate-100"></div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-2 border-b border-slate-100">
                    <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="flex items-center gap-2">
                        <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                    </div>
                </div>
                <div v-for="row in 6" :key="row" class="h-16 rounded-xl bg-slate-50 border border-slate-200/60"></div>
            </div>
        </template>

        <!-- RESIDU / PENERIMAAN / KEAMANAN -->
        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <div class="h-9 w-28 rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>

            <!-- Public Form Link Cards (Penerimaan / Keamanan) -->
            <div v-if="variant === 'penerimaan' || variant === 'keamanan'" :class="['grid gap-3', variant === 'keamanan' ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1']">
                <div v-for="i in (variant === 'keamanan' ? 2 : 1)" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex items-center justify-between gap-3">
                    <div class="space-y-1.5 flex-1">
                        <div class="h-4 w-44 rounded bg-slate-200/80"></div>
                        <div class="h-8 w-full max-w-md rounded-xl bg-slate-100"></div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <div class="w-9 h-9 rounded-xl bg-slate-100"></div>
                        <div class="w-9 h-9 rounded-xl bg-slate-100"></div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-24 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-28 rounded bg-slate-100"></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-2 border-b border-slate-100">
                    <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-40 rounded-xl bg-slate-100"></div>
                </div>
                <div v-for="row in 7" :key="row" class="h-14 rounded-xl bg-slate-50 border border-slate-200/60"></div>
            </div>
        </template>
    </div>
</template>
