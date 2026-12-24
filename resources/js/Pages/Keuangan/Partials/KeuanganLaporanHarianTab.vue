<script setup>
import { ref, computed } from "vue";
import { Calendar, Printer } from "lucide-vue-next";

const props = defineProps({
    poList: {
        type: Array,
        default: () => [],
    },
    transaksiList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        default: (val) => "Rp " + Number(val || 0).toLocaleString("id-ID"),
    },
    formatTanggalIndo: {
        type: Function,
        default: (val) => val,
    },
});

const selectedDate = ref(new Date().toISOString().split("T")[0]);

const dailyRows = computed(() => {
    return (props.transaksiList || [])
        .filter((t) => t.status === "Disetujui" && String(t.tanggal || "").slice(0, 10) === selectedDate.value)
        .map((t) => {
            const isMasuk = t.arus === "Masuk";
            const nominal = Number(t.nominal || 0);
            return {
                kategori: t.kategori || "Umum",
                uraian: t.nama_transaksi || "-",
                debit: isMasuk ? nominal : 0,
                kredit: !isMasuk ? nominal : 0,
                status: t.status || "Disetujui",
                dokumen: t.nomor_transaksi || "-",
            };
        });
});

const totalMasuk = computed(() => dailyRows.value.reduce((acc, it) => acc + it.debit, 0));
const totalKeluar = computed(() => dailyRows.value.reduce((acc, it) => acc + it.kredit, 0));
const saldoHarian = computed(() => totalMasuk.value - totalKeluar.value);

function printReport() {
    if (typeof window !== "undefined") {
        window.print();
    }
}
</script>

<template>
    <div class="space-y-6">
        <!-- Header Banner -->
        <div class="p-6 rounded-2xl bg-white border border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center">
                        <Calendar class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">Laporan Keuangan Harian SPPG</h1>
                        <p class="text-xs text-slate-600 font-medium">Rekapitulasi arus kas masuk, pengeluaran belanja bahan, dan operasional harian</p>
                    </div>
                </div>
            </div>

            <!-- Filter Tanggal & Export -->
            <div class="flex items-center gap-2.5 flex-wrap">
                <label for="laporan-harian-tanggal" class="sr-only">Pilih tanggal laporan</label>
                <input
                    id="laporan-harian-tanggal"
                    v-model="selectedDate"
                    type="date"
                    class="h-10 px-3 text-xs rounded-xl border border-slate-300 bg-white font-bold text-slate-800"
                />
                <button
                    type="button"
                    @click="printReport"
                    class="h-10 px-3.5 text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 rounded-xl cursor-pointer flex items-center gap-1.5 transition-colors"
                >
                    <Printer class="h-4 w-4" aria-hidden="true" />
                    <span>Cetak</span>
                </button>
            </div>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-4 rounded-xl bg-white border border-slate-200">
                <span class="text-xs font-bold text-slate-600 block">Penerimaan Kas Harian</span>
                <span class="text-lg font-mono font-black text-emerald-800 mt-1 block">{{ formatRupiah(totalMasuk) }}</span>
            </div>
            <div class="p-4 rounded-xl bg-white border border-slate-200">
                <span class="text-xs font-bold text-slate-600 block">Pengeluaran / Realisasi Harian</span>
                <span class="text-lg font-mono font-black text-rose-800 mt-1 block">{{ formatRupiah(totalKeluar) }}</span>
            </div>
            <div class="p-4 rounded-xl bg-white border border-slate-200">
                <span class="text-xs font-bold text-slate-600 block">Surplus / Saldo Kas Harian</span>
                <span class="text-lg font-mono font-black text-blue-700 mt-1 block">{{ formatRupiah(saldoHarian) }}</span>
            </div>
        </div>

        <!-- Tabel Rekap Harian -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-slate-700 font-bold text-xs">
                            <th class="p-3.5 text-center w-12">No</th>
                            <th class="py-3.5 px-4">Kategori Transaksi</th>
                            <th class="py-3.5 px-4">Uraian / Deskripsi Belanja</th>
                            <th class="py-3.5 px-4">No. Referensi</th>
                            <th class="py-3.5 px-4 text-right">Penerimaan (Debit)</th>
                            <th class="py-3.5 px-4 text-right">Pengeluaran (Kredit)</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(row, idx) in dailyRows" :key="idx" class="hover:bg-slate-50 transition-colors">
                            <td class="p-3.5 text-center font-bold text-slate-600">{{ idx + 1 }}</td>
                            <td class="p-3.5 font-bold text-slate-900">{{ row.kategori }}</td>
                            <td class="p-3.5 text-slate-700 font-medium">{{ row.uraian }}</td>
                            <td class="p-3.5 font-mono text-slate-700">{{ row.dokumen }}</td>
                            <td class="p-3.5 text-right font-mono font-bold text-emerald-800">{{ row.debit > 0 ? formatRupiah(row.debit) : '-' }}</td>
                            <td class="p-3.5 text-right font-mono font-bold text-rose-800">{{ row.kredit > 0 ? formatRupiah(row.kredit) : '-' }}</td>
                            <td class="p-3.5 text-center">
                                <span class="px-2.5 py-0.5 rounded-md text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    {{ row.status }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="dailyRows.length === 0">
                            <td colspan="7" class="p-8 text-center text-slate-600">
                                Tidak ada transaksi berstatus Disetujui pada tanggal {{ formatTanggalIndo(selectedDate) }}. Pilih tanggal lain atau setujui transaksi di sub-menu Transaksi.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
