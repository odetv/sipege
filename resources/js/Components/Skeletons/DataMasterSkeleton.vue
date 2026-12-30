<script setup>
defineProps({
    variant: {
        type: String,
        default: "table-standard",
        // 'penerima-manfaat' | 'daftar-bnba' | 'penerima-manfaat-form' | 'rekap-matrix' | 'pembayaran-gaji'
        // | 'kategori-kpm' | 'supplier' | 'petugas' | 'kas-bank' | 'periode'
        // | 'admin-pengguna' | 'backup-restore'
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Halaman Data">
        <!-- VARIANT: CREATE / EDIT PENERIMA MANFAAT FORM -->
        <template v-if="variant === 'penerima-manfaat-form'">
            <div class="flex items-center justify-between gap-3 bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-slate-100"></div>
                    <div class="space-y-1.5">
                        <div class="h-5 w-56 rounded bg-slate-200/90"></div>
                        <div class="h-3 w-72 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>

            <div
                v-for="sec in 5"
                :key="sec"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4"
            >
                <div class="flex items-center gap-2.5 pb-3 border-b border-slate-100">
                    <div class="w-8 h-8 rounded-xl bg-slate-100"></div>
                    <div class="h-4 w-44 rounded bg-slate-200/90"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div v-for="f in (sec === 3 ? 6 : 4)" :key="f" class="space-y-1.5">
                        <div class="h-3 w-28 rounded bg-slate-200/70"></div>
                        <div class="h-10 w-full rounded-xl bg-slate-100"></div>
                    </div>
                </div>
                <div v-if="sec === 3" class="h-56 w-full rounded-xl bg-slate-100 border border-slate-200/70"></div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <div class="h-10 w-24 rounded-xl bg-slate-100"></div>
                <div class="h-10 w-36 rounded-xl bg-slate-200/90"></div>
            </div>
        </template>

        <!-- VARIANT: KAS & BANK (2 Tabs + Active Card Showcase) -->
        <template v-else-if="variant === 'kas-bank'">
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-2">
                    <div class="h-6 w-48 rounded bg-slate-200/90"></div>
                    <div class="h-3.5 w-80 max-w-full rounded bg-slate-100"></div>
                </div>
                <div class="h-10 w-36 rounded-xl bg-slate-200/80 shrink-0"></div>
            </div>

            <div class="flex items-center gap-2">
                <div class="h-10 w-40 rounded-xl bg-slate-200/80"></div>
                <div class="h-10 w-36 rounded-xl bg-white border border-slate-200/80"></div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="lg:col-span-2 p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between">
                        <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                        <div class="h-6 w-20 rounded-full bg-slate-100"></div>
                    </div>
                    <div class="h-28 rounded-2xl bg-slate-100/90 border border-slate-200/70"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="h-14 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                        <div class="h-14 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                    </div>
                </div>
                <div class="space-y-4">
                    <div v-for="i in 2" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2.5">
                        <div class="h-4 w-36 rounded bg-slate-200/80"></div>
                        <div class="h-3 w-full rounded bg-slate-100"></div>
                        <div class="h-3 w-4/5 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- VARIANT: DAFTAR BNBA -->
        <template v-else-if="variant === 'daftar-bnba'">
            <!-- Header Card -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-60 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <div class="h-9 w-32 rounded-xl bg-slate-200/80"></div>
                    <div class="h-9 w-32 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                    <div class="h-9 w-36 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                    <div class="h-9 w-28 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                </div>
            </div>

            <!-- AsOfDate Bar -->
            <div class="p-3.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="h-8 w-28 rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-48 rounded-xl bg-slate-100"></div>
                </div>
                <div class="h-8 w-24 rounded-xl bg-slate-100"></div>
            </div>

            <!-- 3 Stats Cards -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div v-for="i in 3" :key="i" class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="h-3 w-28 rounded bg-slate-200/80"></div>
                        <div class="h-3 w-24 rounded bg-slate-100"></div>
                    </div>
                    <div class="h-7 w-20 rounded bg-slate-200/90"></div>
                    <div class="flex flex-wrap gap-1.5">
                        <div class="h-5 w-24 rounded-md bg-slate-100"></div>
                        <div class="h-5 w-24 rounded-md bg-slate-100"></div>
                        <div class="h-5 w-20 rounded-md bg-slate-100"></div>
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="h-9 w-64 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-40 rounded-xl bg-slate-100"></div>
                </div>
                <div class="flex items-center gap-1.5">
                    <div class="h-8 w-24 rounded-xl bg-slate-200/80"></div>
                    <div class="h-8 w-32 rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-28 rounded-xl bg-slate-100"></div>
                </div>
            </div>

            <!-- 12-Col Responsive KPM Card Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                <div
                    v-for="c in 8"
                    :key="c"
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="h-5 w-16 rounded-full bg-slate-100"></div>
                        <div class="flex items-center gap-1.5">
                            <div class="h-5 w-10 rounded-full bg-slate-100"></div>
                            <div class="h-5 w-16 rounded-full bg-slate-100"></div>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="h-4 w-44 max-w-full rounded bg-slate-200/90"></div>
                        <div class="h-3 w-36 rounded bg-slate-100"></div>
                    </div>
                    <div class="h-1.5 w-full rounded-full bg-slate-100"></div>
                    <div class="flex flex-wrap gap-1.5">
                        <div v-for="p in 4" :key="p" class="h-5 w-20 rounded-md bg-slate-100"></div>
                    </div>
                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                        <div class="h-8 w-8 rounded-lg bg-slate-100"></div>
                        <div class="flex items-center gap-1.5">
                            <div class="h-8 w-16 rounded-lg bg-slate-100"></div>
                            <div class="h-8 w-14 rounded-lg bg-slate-100"></div>
                            <div class="h-8 w-14 rounded-lg bg-slate-100"></div>
                            <div class="h-8 w-14 rounded-lg bg-slate-200/80"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- ALL OTHER MASTER / MATRIX / LIST VARIANTS -->
        <template v-else>
            <!-- Hero / Page Header -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                            <div class="h-5 w-20 rounded-full bg-slate-100"></div>
                        </div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <div class="h-9 w-28 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                    <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
            </div>

            <!-- Optional AsOfDate / PeriodDateFilterBar -->
            <div
                v-if="['penerima-manfaat', 'supplier', 'petugas', 'rekap-matrix', 'pembayaran-gaji'].includes(variant)"
                class="p-3.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3"
            >
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="h-8 w-24 rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-28 rounded-xl bg-slate-200/80"></div>
                    <div class="h-8 w-24 rounded-xl bg-slate-100"></div>
                    <div class="h-8 w-52 rounded-xl bg-slate-100"></div>
                </div>
                <div class="h-8 w-32 rounded-xl bg-slate-100"></div>
            </div>

            <!-- Bank Tabs (PembayaranGaji) -->
            <div v-if="variant === 'pembayaran-gaji'" class="flex items-center gap-2 overflow-x-auto">
                <div v-for="i in 5" :key="i" class="h-10 w-28 rounded-xl bg-white border border-slate-200/80 shrink-0"></div>
            </div>

            <!-- KPI Cards Grid -->
            <div
                :class="[
                    'grid gap-3 sm:gap-4',
                    variant === 'petugas' || variant === 'rekap-matrix'
                        ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-6'
                        : variant === 'admin-pengguna'
                            ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5'
                            : 'grid-cols-2 lg:grid-cols-4',
                ]"
            >
                <div
                    v-for="i in (variant === 'petugas' || variant === 'rekap-matrix' ? 6 : variant === 'admin-pengguna' ? 5 : 4)"
                    :key="i"
                    class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2.5"
                >
                    <div class="flex items-center justify-between">
                        <div class="h-3 w-20 rounded bg-slate-200/70"></div>
                        <div class="w-8 h-8 rounded-xl bg-slate-100"></div>
                    </div>
                    <div class="h-7 w-24 rounded bg-slate-200/90"></div>
                    <div class="h-3 w-28 rounded bg-slate-100"></div>
                </div>
            </div>

            <!-- 10 KPM Classification Grid (Khusus PenerimaManfaat/Index) -->
            <div v-if="variant === 'penerima-manfaat'" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                <div
                    v-for="i in 10"
                    :key="i"
                    class="p-3.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2"
                >
                    <div class="flex items-center justify-between">
                        <div class="h-3 w-24 rounded bg-slate-200/80"></div>
                        <div class="w-6 h-6 rounded-lg bg-slate-100"></div>
                    </div>
                    <div class="h-5 w-16 rounded bg-slate-200/90"></div>
                </div>
            </div>

            <!-- Main Table Card -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <!-- Filter / Search Toolbar -->
                <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
                        <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-32 rounded-xl bg-slate-100"></div>
                    </div>
                    <div class="h-8 w-28 rounded-xl bg-slate-100"></div>
                </div>

                <!-- Table Skeleton -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200/80">
                                <th v-for="col in 6" :key="col" class="py-3 px-4">
                                    <div class="h-3 w-20 rounded bg-slate-200/90"></div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in 7" :key="row">
                                <td class="py-3.5 px-4">
                                    <div class="space-y-1.5">
                                        <div class="h-3.5 w-40 rounded bg-slate-200/80"></div>
                                        <div class="h-2.5 w-24 rounded bg-slate-100"></div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4"><div class="h-5 w-20 rounded-full bg-slate-100"></div></td>
                                <td class="py-3.5 px-4"><div class="h-3.5 w-28 rounded bg-slate-100"></div></td>
                                <td class="py-3.5 px-4"><div class="h-3.5 w-24 rounded bg-slate-100"></div></td>
                                <td class="py-3.5 px-4"><div class="h-5 w-16 rounded-full bg-slate-100"></div></td>
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                                        <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>
</template>
