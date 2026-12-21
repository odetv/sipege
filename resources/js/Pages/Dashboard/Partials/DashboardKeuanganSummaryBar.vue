<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import {
    Wallet,
    ArrowDownLeft,
    ArrowUpRight,
    TrendingUp,
    TrendingDown,
    SlidersHorizontal,
    CreditCard,
    Calendar,
    ChevronRight,
    CheckCircle2,
    AlertCircle,
    Landmark,
    Clock,
} from "lucide-vue-next";

const props = defineProps({
    summary: {
        type: Object,
        default: () => ({
            saldo_akhir: 0,
            saldo_awal: 0,
            has_saldo_awal: false,
            uang_masuk_hari_ini: 0,
            uang_keluar_hari_ini: 0,
            net_hari_ini: 0,
            tanggal_hari_ini: "",
            jumlah_tertunda: 0,
            nominal_tertunda: 0,
        }),
    },
});

const formatRupiah = (val) => {
    const num = Number(val) || 0;
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(num);
};

const formatTanggalIndo = (dateStr) => {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr);
        return new Intl.DateTimeFormat("id-ID", {
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric",
        }).format(d);
    } catch {
        return dateStr;
    }
};

const netToday = computed(() => {
    return Number(props.summary?.net_hari_ini) || 0;
});
</script>

<template>
    <div class="bg-white border border-slate-200 rounded-2xl p-5 mb-6">
        <!-- Header Bar -->
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="h-10 w-10 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center shrink-0">
                    <Wallet class="h-5 w-5" aria-hidden="true" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">
                            Ringkasan Keuangan SPPG
                        </h2>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                            Real-Time
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Posisi saldo akhir kas &amp; pergerakan arus kas unit hari ini &bull; {{ formatTanggalIndo(summary.tanggal_hari_ini) }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 self-end sm:self-auto">
                <Link
                    :href="route('keuangan.penyesuaian')"
                    class="h-10 px-3.5 rounded-lg text-xs font-bold bg-slate-50 hover:bg-slate-100 text-slate-800 border border-slate-300 flex items-center gap-1.5 transition-colors"
                    title="Buka menu Penyesuaian & Saldo Awal"
                >
                    <SlidersHorizontal class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                    <span>Penyesuaian</span>
                </Link>

                <Link
                    :href="route('keuangan.transaksi')"
                    class="h-10 px-3.5 rounded-lg text-xs font-bold bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 flex items-center gap-1.5 transition-colors"
                    title="Buka Riwayat Transaksi"
                >
                    <CreditCard class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Transaksi</span>
                    <span
                        v-if="summary.jumlah_tertunda > 0"
                        class="ml-0.5 px-1.5 py-0.5 rounded-md text-[10.5px] font-bold bg-amber-800 text-white"
                        title="Ada transaksi tertunda yang perlu diverifikasi"
                    >
                        {{ summary.jumlah_tertunda }}
                    </span>
                </Link>
            </div>
        </div>

        <!-- 4 Financial Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 pt-4">
            <!-- 1. Saldo Akhir (Kas & Bank) -->
            <div class="relative p-4 rounded-xl border border-slate-200 bg-slate-50/60 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold text-slate-700 truncate" title="Saldo Akhir (Kas & Bank)">
                            Saldo Akhir (Kas &amp; Bank)
                        </span>
                        <Landmark class="h-4 w-4 text-blue-700 shrink-0" aria-hidden="true" />
                    </div>

                    <div
                        class="font-black text-slate-900 tracking-tight leading-tight min-w-0 font-mono"
                        :class="[
                            formatRupiah(summary.saldo_akhir).length > 15
                                ? 'text-lg sm:text-xl'
                                : 'text-xl sm:text-2xl'
                        ]"
                        :title="formatRupiah(summary.saldo_akhir)"
                    >
                        {{ formatRupiah(summary.saldo_akhir) }}
                    </div>
                </div>

                <div class="mt-3 pt-2.5 border-t border-slate-200 flex items-center justify-between gap-1.5 text-xs">
                    <div class="min-w-0 flex-1 truncate">
                        <span v-if="summary.has_saldo_awal" class="text-slate-600 font-medium truncate block" :title="`Saldo awal: ${formatRupiah(summary.saldo_awal)}`">
                            Saldo awal: <strong class="text-slate-800">{{ formatRupiah(summary.saldo_awal) }}</strong>
                        </span>
                        <Link
                            v-else
                            :href="route('keuangan.penyesuaian')"
                            class="text-amber-800 hover:text-amber-900 font-semibold flex items-center gap-1 truncate"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span class="truncate">Tetapkan Saldo Awal</span>
                        </Link>
                    </div>
                    <span class="font-bold text-[11px] text-blue-800 bg-blue-100 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Posisi Kas
                    </span>
                </div>
            </div>

            <!-- 2. Uang Masuk Hari Ini -->
            <div class="relative p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold text-emerald-900 truncate" title="Uang Masuk Hari Ini">
                            Uang Masuk Hari Ini
                        </span>
                        <ArrowDownLeft class="h-4 w-4 text-emerald-700 shrink-0" aria-hidden="true" />
                    </div>

                    <div
                        class="font-black text-emerald-800 tracking-tight leading-tight min-w-0 font-mono"
                        :class="[
                            formatRupiah(summary.uang_masuk_hari_ini).length > 15
                                ? 'text-lg sm:text-xl'
                                : 'text-xl sm:text-2xl'
                        ]"
                        :title="`+ ${formatRupiah(summary.uang_masuk_hari_ini)}`"
                    >
                        + {{ formatRupiah(summary.uang_masuk_hari_ini) }}
                    </div>
                </div>

                <div class="mt-3 pt-2.5 border-t border-emerald-200 flex items-center justify-between gap-1.5 text-xs">
                    <span class="text-slate-700 font-medium truncate" title="Penerimaan & penyesuaian masuk">
                        Penerimaan &amp; masuk
                    </span>
                    <span class="font-bold text-[11px] text-emerald-900 bg-emerald-100 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Hari Ini
                    </span>
                </div>
            </div>

            <!-- 3. Uang Keluar Hari Ini -->
            <div class="relative p-4 rounded-xl border border-rose-200 bg-rose-50/40 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold text-rose-900 truncate" title="Uang Keluar Hari Ini">
                            Uang Keluar Hari Ini
                        </span>
                        <ArrowUpRight class="h-4 w-4 text-rose-700 shrink-0" aria-hidden="true" />
                    </div>

                    <div
                        class="font-black text-rose-800 tracking-tight leading-tight min-w-0 font-mono"
                        :class="[
                            formatRupiah(summary.uang_keluar_hari_ini).length > 15
                                ? 'text-lg sm:text-xl'
                                : 'text-xl sm:text-2xl'
                        ]"
                        :title="`- ${formatRupiah(summary.uang_keluar_hari_ini)}`"
                    >
                        - {{ formatRupiah(summary.uang_keluar_hari_ini) }}
                    </div>
                </div>

                <div class="mt-3 pt-2.5 border-t border-rose-200 flex items-center justify-between gap-1.5 text-xs">
                    <span class="text-slate-700 font-medium truncate" title="Belanja & pengeluaran operasional">
                        Belanja operasional
                    </span>
                    <span class="font-bold text-[11px] text-rose-900 bg-rose-100 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Hari Ini
                    </span>
                </div>
            </div>

            <!-- 4. Transaksi Tertunda (Perlu Verifikasi) -->
            <Link
                :href="route('keuangan.transaksi') + '?status=Ditunda'"
                class="relative p-4 rounded-xl border transition-colors flex flex-col justify-between cursor-pointer"
                :class="summary.jumlah_tertunda > 0
                    ? 'border-amber-300 bg-amber-50/50 hover:border-amber-400'
                    : 'border-slate-200 bg-slate-50/60 hover:border-slate-300'"
                title="Klik untuk membuka Transaksi Tertunda di Menu Keuangan"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span
                            class="text-xs font-bold truncate"
                            :class="summary.jumlah_tertunda > 0 ? 'text-amber-900' : 'text-slate-700'"
                            title="Transaksi Tertunda"
                        >
                            Transaksi Tertunda
                        </span>
                        <Clock
                            class="h-4 w-4 shrink-0"
                            :class="summary.jumlah_tertunda > 0 ? 'text-amber-800' : 'text-slate-600'"
                            aria-hidden="true"
                        />
                    </div>

                    <div
                        class="font-black tracking-tight leading-tight min-w-0 font-mono"
                        :class="[
                            summary.jumlah_tertunda > 0 ? 'text-amber-900' : 'text-slate-800',
                            formatRupiah(summary.nominal_tertunda).length > 15
                                ? 'text-lg sm:text-xl'
                                : 'text-xl sm:text-2xl'
                        ]"
                        :title="formatRupiah(summary.nominal_tertunda)"
                    >
                        {{ formatRupiah(summary.nominal_tertunda) }}
                    </div>
                </div>

                <div
                    class="mt-3 pt-2.5 border-t flex items-center justify-between gap-1.5 text-xs"
                    :class="summary.jumlah_tertunda > 0 ? 'border-amber-200' : 'border-slate-200'"
                >
                    <span
                        class="font-medium truncate"
                        :class="summary.jumlah_tertunda > 0 ? 'text-amber-950 font-semibold' : 'text-slate-600'"
                    >
                        {{ summary.jumlah_tertunda > 0 ? `${summary.jumlah_tertunda} transaksi` : 'Tidak ada transaksi' }}
                    </span>
                    <span
                        class="font-bold text-[11px] px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap"
                        :class="summary.jumlah_tertunda > 0
                            ? 'text-amber-950 bg-amber-200'
                            : 'text-slate-700 bg-slate-200/70'"
                    >
                        {{ summary.jumlah_tertunda > 0 ? 'Perlu Verifikasi' : 'Nihil' }}
                    </span>
                </div>
            </Link>
        </div>

        <!-- Sub-footer: Arus Kas Bersih Hari Ini -->
        <div class="mt-3.5 pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2">
                <span class="text-slate-600 font-medium">Arus Kas Bersih Hari Ini:</span>
                <span
                    class="font-extrabold px-2 py-0.5 rounded-md text-xs font-mono"
                    :class="[
                        netToday > 0
                            ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
                            : (netToday < 0
                                ? 'bg-rose-50 text-rose-800 border border-rose-200'
                                : 'bg-slate-100 text-slate-800')
                    ]"
                >
                    {{ netToday > 0 ? '+' : '' }}{{ formatRupiah(netToday) }}
                </span>
            </div>

            <Link
                :href="route('keuangan.transaksi')"
                class="text-xs font-semibold text-blue-700 hover:text-blue-800 flex items-center gap-1 transition-colors"
            >
                <span>Lihat Buku Kas Umum &amp; Transaksi Lengkap</span>
                <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
            </Link>
        </div>
    </div>
</template>

