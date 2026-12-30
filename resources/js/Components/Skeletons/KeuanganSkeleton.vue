<script setup>
defineProps({
    activeTab: {
        type: String,
        default: "transaksi",
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Modul Keuangan">
        <!-- RAB Mode -->
        <template v-if="activeTab === 'rab'">
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                        <div class="space-y-2 min-w-0 flex-1">
                            <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                            <div class="h-3 w-72 max-w-full rounded bg-slate-100"></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <div class="h-9 w-28 rounded-xl bg-slate-100"></div>
                        <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                    </div>
                </div>
                <div class="grid grid-cols-3 sm:grid-cols-6 lg:grid-cols-12 gap-2">
                    <div v-for="m in 12" :key="m" class="h-8 rounded-xl bg-slate-100"></div>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-28 rounded bg-slate-200/90"></div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-2.5">
                <div v-for="row in 8" :key="row" class="h-11 rounded-xl bg-slate-50 border border-slate-200/60"></div>
            </div>
        </template>

        <!-- Anggaran Mode -->
        <template v-else-if="activeTab === 'anggaran'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-52 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div v-for="i in 4" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="h-3 w-24 rounded bg-slate-200/70"></div>
                    <div class="h-7 w-28 rounded bg-slate-200/90"></div>
                </div>
            </div>
            <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="i in 2" :key="i" class="h-24 rounded-2xl bg-slate-50 border border-slate-200/60"></div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div v-for="i in 3" :key="i" class="h-20 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-2.5">
                <div v-for="row in 6" :key="row" class="h-11 rounded-xl bg-slate-50 border border-slate-200/60"></div>
            </div>
        </template>

        <!-- LPA / SPTJ Dokumen Mode -->
        <template v-else-if="activeTab === 'lpa' || activeTab === 'sptj'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-56 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                    <div class="space-y-1.5">
                        <div class="h-6 w-56 rounded-lg bg-slate-200/90"></div>
                        <div class="h-3.5 w-72 rounded bg-slate-100"></div>
                    </div>
                    <div class="h-9 w-36 rounded-xl bg-slate-200/80"></div>
                </div>
                <div v-if="activeTab === 'lpa'" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div v-for="i in 3" :key="i" class="h-24 rounded-2xl bg-slate-50 border border-slate-200/60"></div>
                </div>
                <div v-else class="max-w-3xl mx-auto space-y-3 py-4">
                    <div class="h-20 rounded-xl bg-slate-50 border border-slate-200/70"></div>
                    <div v-for="line in 8" :key="line" class="h-4 rounded bg-slate-100" :class="line % 3 === 0 ? 'w-3/4' : 'w-full'"></div>
                    <div class="grid grid-cols-2 gap-6 pt-6">
                        <div class="h-24 rounded-xl bg-slate-50"></div>
                        <div class="h-24 rounded-xl bg-slate-50"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Survei Harga Pasar -->
        <template v-else-if="activeTab === 'survei-harga-pasar' || activeTab === 'survei-harga' || activeTab === 'survei_harga'">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-48 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                <div class="h-9 w-full sm:w-64 max-w-full rounded-xl bg-slate-100"></div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                    <div v-for="c in 6" :key="c" class="p-4 rounded-2xl border border-slate-200/80 bg-slate-50/50 space-y-2.5">
                        <div class="h-4 w-32 rounded bg-slate-200/90"></div>
                        <div class="h-3 w-48 rounded bg-slate-100"></div>
                        <div class="h-8 w-full rounded-xl bg-white border border-slate-200/70"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- BKU / BP Bank / BP Petty Cash / BAPSD / Stok / Pembelanjaan / Verifikasi / Transaksi / Penyesuaian / Laporan -->
        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div class="h-11 w-11 shrink-0 rounded-xl bg-primary/10"></div>
                    <div class="space-y-2 min-w-0 flex-1">
                        <div class="h-5 w-56 max-w-full rounded-md bg-slate-200/90"></div>
                        <div class="h-3 w-80 max-w-full rounded bg-slate-100"></div>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <div class="h-9 w-28 rounded-xl bg-slate-100"></div>
                </div>
            </div>
            <div
                v-if="['verifikasi', 'verifikasi-po', 'verifikasi_po', 'transaksi', 'penyesuaian', 'persetujuan', 'laporan-harian', 'laporan_harian', 'laporan-periodik', 'laporan_periodik', 'bp-bahan-baku', 'bp_bahan_baku', 'bp-operasional', 'bp_operasional', 'bp-fasilitas', 'bp_fasilitas'].includes(activeTab)"
                :class="[
                    'grid gap-3 sm:gap-4',
                    ['bp-bahan-baku', 'bp_bahan_baku', 'bp-operasional', 'bp_operasional', 'bp-fasilitas', 'bp_fasilitas', 'laporan-harian', 'laporan_harian'].includes(activeTab)
                        ? 'grid-cols-1 sm:grid-cols-3'
                        : 'grid-cols-2 lg:grid-cols-4',
                ]"
            >
                <div
                    v-for="i in (['bp-bahan-baku', 'bp_bahan_baku', 'bp-operasional', 'bp_operasional', 'bp-fasilitas', 'bp_fasilitas', 'laporan-harian', 'laporan_harian'].includes(activeTab) ? 3 : 4)"
                    :key="i"
                    class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2 overflow-hidden"
                >
                    <div class="h-3 w-24 max-w-full rounded bg-slate-200/70"></div>
                    <div class="h-7 w-28 max-w-full rounded bg-slate-200/90"></div>
                    <div class="h-3 w-20 max-w-full rounded bg-slate-100"></div>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
                    <div class="h-9 w-full sm:w-56 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-36 max-w-full rounded-xl bg-slate-100"></div>
                    <div class="h-9 w-28 max-w-full rounded-xl bg-slate-100"></div>
                </div>
                <div class="h-9 w-32 max-w-full rounded-xl bg-slate-200/80"></div>
            </div>

            <div
                v-if="activeTab === 'transaksi'"
                class="space-y-4"
            >
                <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200/80 space-y-2.5">
                    <div class="h-5 w-52 max-w-full rounded bg-amber-200/70"></div>
                    <div v-for="r in 2" :key="`po-${r}`" class="h-12 rounded-xl bg-white border border-amber-200/60"></div>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-1">
                        <div class="h-5 w-44 max-w-full rounded bg-slate-200/90"></div>
                        <div class="h-6 w-28 rounded bg-slate-100"></div>
                    </div>
                    <div v-for="row in 4" :key="`pend-${row}`" class="h-12 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-1">
                        <div class="h-5 w-44 max-w-full rounded bg-slate-200/90"></div>
                        <div class="h-6 w-28 rounded bg-emerald-50"></div>
                    </div>
                    <div v-for="row in 4" :key="`ok-${row}`" class="h-12 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                </div>
            </div>
            <div v-else class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden p-4 space-y-2.5">
                <div class="h-10 rounded-xl bg-slate-100/90"></div>
                <div v-for="row in 7" :key="row" class="h-12 rounded-xl bg-slate-50 border border-slate-200/60"></div>
            </div>
        </template>
    </div>
</template>
