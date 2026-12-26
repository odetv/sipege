<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import {
    ArrowDownLeft,
    ArrowUpRight,
    SlidersHorizontal,
    CreditCard,
    ChevronRight,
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
            kas_bank_saldo: 0,
            petty_cash_saldo: 0,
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
    <div class="bg-white border border-slate-200/90 rounded-2xl shadow-2xs mb-6 overflow-hidden">
        <div class="px-5 py-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 border-b border-slate-100">
            <div>
                <h2 class="text-sm sm:text-base font-bold text-slate-900 tracking-tight">
                    Ringkasan Keuangan SPPG
                </h2>
                <p class="text-xs text-slate-600 mt-0.5">
                    Posisi kas unit hari ini, {{ formatTanggalIndo(summary.tanggal_hari_ini) }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <Link
                    :href="route('keuangan.penyesuaian-kas')"
                    class="min-h-[38px] px-3 sm:px-3.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 inline-flex items-center justify-center gap-1.5 transition-colors whitespace-nowrap"
                    title="Buka menu Penyesuaian Kas & Saldo Awal"
                >
                    <SlidersHorizontal class="h-3.5 w-3.5 text-slate-600 shrink-0" aria-hidden="true" />
                    <span>Penyesuaian Kas</span>
                </Link>

                <Link
                    :href="route('keuangan.pencatatan-transaksi')"
                    class="min-h-[38px] px-3 sm:px-3.5 rounded-lg text-xs font-semibold bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/80 inline-flex items-center justify-center gap-1.5 transition-colors whitespace-nowrap"
                    title="Buka Pencatatan Transaksi"
                >
                    <CreditCard class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>Pencatatan Transaksi</span>
                    <span
                        v-if="summary.jumlah_tertunda > 0"
                        class="ml-0.5 px-1.5 py-0.5 rounded-md text-[11px] font-bold bg-amber-800 text-white"
                        title="Ada transaksi tertunda yang perlu dilengkapi"
                    >
                        {{ summary.jumlah_tertunda }}
                    </span>
                </Link>
            </div>
        </div>

        <div class="p-4 sm:p-5 bg-slate-50/50 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
            <Link
                :href="route('kas-bank.index')"
                class="group rounded-xl p-4 bg-gradient-to-br from-blue-50/80 via-white to-white border border-blue-200/75 hover:border-blue-300 hover:shadow-xs transition-all duration-150 flex flex-col justify-between cursor-pointer"
                title="Buka detail Rekening & Kas SPPG"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-semibold text-blue-950 truncate" title="Saldo Akhir (Kas & Bank)">
                            Saldo Akhir (Kas &amp; Bank)
                        </span>
                        <span class="h-7 w-7 rounded-lg bg-blue-100/80 text-blue-700 flex items-center justify-center shrink-0 transition-transform duration-150 group-hover:scale-105">
                            <Landmark class="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                    </div>

                    <div
                        class="font-bold text-slate-900 tracking-tight leading-tight min-w-0 font-mono tabular-nums"
                        :class="[
                            formatRupiah(summary.saldo_akhir).length > 15
                                ? 'text-lg sm:text-xl'
                                : 'text-xl sm:text-2xl'
                        ]"
                        :title="formatRupiah(summary.saldo_akhir)"
                    >
                        {{ formatRupiah(summary.saldo_akhir) }}
                    </div>

                    <div class="mt-2.5 grid grid-cols-2 gap-1.5 text-[11px]">
                        <div class="px-2 py-1 rounded-lg bg-blue-50/90 border border-blue-100 min-w-0">
                            <span class="text-[10px] font-semibold text-blue-800 block leading-tight">Kas Bank</span>
                            <span class="font-bold text-slate-900 font-mono tabular-nums truncate block">{{ formatRupiah(summary.kas_bank_saldo ?? summary.saldo_akhir) }}</span>
                        </div>
                        <div class="px-2 py-1 rounded-lg bg-emerald-50/90 border border-emerald-100 min-w-0">
                            <span class="text-[10px] font-semibold text-emerald-800 block leading-tight">Petty Cash</span>
                            <span class="font-bold text-slate-900 font-mono tabular-nums truncate block">{{ formatRupiah(summary.petty_cash_saldo ?? summary.kas_kecil_saldo ?? 0) }}</span>
                        </div>
                    </div>
                </div>

                <div class="mt-3.5 pt-2.5 border-t border-blue-100/80 flex items-center justify-between gap-1.5 text-xs">
                    <div class="min-w-0 flex-1 truncate">
                        <span v-if="summary.has_saldo_awal" class="text-slate-600 font-medium truncate block" :title="`Saldo awal: ${formatRupiah(summary.saldo_awal)}`">
                            Saldo awal: <strong class="text-slate-800">{{ formatRupiah(summary.saldo_awal) }}</strong>
                        </span>
                        <span
                            v-else
                            class="text-amber-800 font-semibold flex items-center gap-1 truncate"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span class="truncate">Tetapkan Saldo Awal</span>
                        </span>
                    </div>
                    <span class="font-semibold text-[11px] text-blue-700 bg-blue-100/70 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Posisi Kas
                    </span>
                </div>
            </Link>

            <Link
                :href="route('keuangan.transaksi')"
                class="group rounded-xl p-4 bg-gradient-to-br from-emerald-50/75 via-white to-white border border-emerald-200/75 hover:border-emerald-300 hover:shadow-xs transition-all duration-150 flex flex-col justify-between cursor-pointer"
                title="Lihat transaksi penerimaan masuk"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-semibold text-emerald-950 truncate" title="Uang Masuk Hari Ini">
                            Uang Masuk Hari Ini
                        </span>
                        <span class="h-7 w-7 rounded-lg bg-emerald-100/80 text-emerald-700 flex items-center justify-center shrink-0 transition-transform duration-150 group-hover:scale-105">
                            <ArrowDownLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                    </div>

                    <div
                        class="font-bold text-emerald-800 tracking-tight leading-tight min-w-0 font-mono tabular-nums"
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

                <div class="mt-3.5 pt-2.5 border-t border-emerald-100/80 flex items-center justify-between gap-1.5 text-xs">
                    <span class="text-slate-600 font-medium truncate" title="Penerimaan & penyesuaian masuk">
                        Penerimaan &amp; masuk
                    </span>
                    <span class="font-semibold text-[11px] text-emerald-800 bg-emerald-100/70 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Hari Ini
                    </span>
                </div>
            </Link>

            <Link
                :href="route('keuangan.transaksi')"
                class="group rounded-xl p-4 bg-gradient-to-br from-rose-50/75 via-white to-white border border-rose-200/75 hover:border-rose-300 hover:shadow-xs transition-all duration-150 flex flex-col justify-between cursor-pointer"
                title="Lihat transaksi belanja & pengeluaran operasional"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-semibold text-rose-950 truncate" title="Uang Keluar Hari Ini">
                            Uang Keluar Hari Ini
                        </span>
                        <span class="h-7 w-7 rounded-lg bg-rose-100/80 text-rose-700 flex items-center justify-center shrink-0 transition-transform duration-150 group-hover:scale-105">
                            <ArrowUpRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                    </div>

                    <div
                        class="font-bold text-rose-800 tracking-tight leading-tight min-w-0 font-mono tabular-nums"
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

                <div class="mt-3.5 pt-2.5 border-t border-rose-100/80 flex items-center justify-between gap-1.5 text-xs">
                    <span class="text-slate-600 font-medium truncate" title="Belanja & pengeluaran operasional">
                        Belanja operasional
                    </span>
                    <span class="font-semibold text-[11px] text-rose-800 bg-rose-100/70 px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap">
                        Hari Ini
                    </span>
                </div>
            </Link>

            <Link
                :href="route('keuangan.pencatatan-transaksi') + '?status=Tertunda'"
                class="group rounded-xl p-4 transition-all duration-150 flex flex-col justify-between cursor-pointer border hover:shadow-xs"
                :class="
                    summary.jumlah_tertunda > 0
                        ? 'bg-gradient-to-br from-amber-50/85 via-white to-white border-amber-300/80 hover:border-amber-400'
                        : 'bg-white border-slate-200/90 hover:border-slate-300'
                "
                title="Klik untuk membuka Transaksi Tertunda di Menu Keuangan"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span
                            class="text-xs font-semibold truncate"
                            :class="summary.jumlah_tertunda > 0 ? 'text-amber-950' : 'text-slate-700'"
                            title="Transaksi Tertunda"
                        >
                            Transaksi Tertunda
                        </span>
                        <span
                            class="h-7 w-7 rounded-lg flex items-center justify-center shrink-0 transition-transform duration-150 group-hover:scale-105"
                            :class="summary.jumlah_tertunda > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'"
                        >
                            <Clock class="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                    </div>

                    <div
                        class="font-bold tracking-tight leading-tight min-w-0 font-mono tabular-nums"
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
                    class="mt-3.5 pt-2.5 border-t flex items-center justify-between gap-1.5 text-xs"
                    :class="summary.jumlah_tertunda > 0 ? 'border-amber-200/70' : 'border-slate-100'"
                >
                    <span
                        class="font-medium truncate"
                        :class="summary.jumlah_tertunda > 0 ? 'text-amber-950 font-semibold' : 'text-slate-600'"
                    >
                        {{ summary.jumlah_tertunda > 0 ? `${summary.jumlah_tertunda} transaksi` : 'Tidak ada transaksi' }}
                    </span>
                    <span
                        class="font-semibold text-[11px] px-2 py-0.5 rounded-md shrink-0 whitespace-nowrap"
                        :class="summary.jumlah_tertunda > 0
                            ? 'text-amber-950 bg-amber-200/80'
                            : 'text-slate-700 bg-slate-100'"
                    >
                        {{ summary.jumlah_tertunda > 0 ? 'Perlu Verifikasi' : 'Nihil' }}
                    </span>
                </div>
            </Link>
        </div>

        <div class="px-5 py-3 border-t border-slate-100 bg-white flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2">
                <span class="text-slate-600 font-medium">Arus Kas Bersih Hari Ini:</span>
                <span
                    class="font-bold px-2 py-0.5 rounded-md text-xs font-mono tabular-nums"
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
                :href="route('keuangan.buku-bantu.neraca-besar')"
                class="text-xs font-semibold text-blue-700 hover:text-blue-800 flex items-center gap-1 transition-colors"
            >
                <span>Lihat Neraca Besar &amp; Transaksi Lengkap</span>
                <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
            </Link>
        </div>
    </div>
</template>

