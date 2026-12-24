<script setup>
import { ref, computed } from "vue";
import { BarChart3, Download } from "lucide-vue-next";
import { sanitizeCsvCell } from "@/Services/htmlSanitizer";

const props = defineProps({
    summary: {
        type: Object,
        default: () => ({}),
    },
    transaksiList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        default: (val) => "Rp " + Number(val || 0).toLocaleString("id-ID"),
    },
});

const selectedPeriode = ref("semua");

const periodeOptions = [
    { value: "semua", label: "Semua Periode Aktif" },
    { value: "minggu_ini", label: "7 Hari Terakhir" },
    { value: "bulan_ini", label: "Bulan Berjalan" },
];

const filteredTransaksi = computed(() => {
    const valid = (props.transaksiList || []).filter(
        (t) => t.status === "disetujui" && (t.jenis === "pengeluaran" || t.jenis === "pengembalian")
    );
    if (selectedPeriode.value === "semua") return valid;

    const now = new Date();
    return valid.filter((t) => {
        if (!t.tanggal) return false;
        const dt = new Date(t.tanggal);
        if (Number.isNaN(dt.getTime())) return false;
        if (selectedPeriode.value === "minggu_ini") {
            const diffDays = (now.getTime() - dt.getTime()) / (1000 * 60 * 60 * 24);
            return diffDays >= 0 && diffDays <= 7;
        }
        return dt.getMonth() === now.getMonth() && dt.getFullYear() === now.getFullYear();
    });
});

const laporanRows = computed(() => {
    const estimasiTotal = Number(props.summary?.estimasi_bulanan_total || 0);
    const categories = [
        {
            key: "bahan_baku",
            pos: "1. Belanja Bahan Baku Pangan (Bahan Pokok, Lauk, Sayur, Buah)",
            match: (k) => k.includes("bahan") || k.includes("pangan") || k.includes("sembako") || k.includes("menu") || k === "",
            alokasiRatio: 0.7,
        },
        {
            key: "operasional",
            pos: "2. Belanja Operasional & Distribusi (Gaji, BBM, Gas, Utilitas)",
            match: (k) => k.includes("operasional") || k.includes("gaji") || k.includes("transport") || k.includes("listrik"),
            alokasiRatio: 0.2,
        },
        {
            key: "fasilitas",
            pos: "3. Fasilitas, Sarpras & Pemeliharaan Alat Masak",
            match: (k) => k.includes("fasilitas") || k.includes("sarpras") || k.includes("sewa") || k.includes("alat"),
            alokasiRatio: 0.1,
        },
    ];

    return categories.map((cat) => {
        const items = filteredTransaksi.value.filter((t) => {
            const k = String(t.kategori || "").toLowerCase();
            if (cat.key === "operasional") return cat.match(k);
            if (cat.key === "fasilitas") return cat.match(k);
            return !k.includes("operasional") && !k.includes("gaji") && !k.includes("transport") && !k.includes("listrik") &&
                !k.includes("fasilitas") && !k.includes("sarpras") && !k.includes("sewa") && !k.includes("alat");
        });
        const realisasiIni = items.reduce((acc, it) => acc + (Number(it.nominal) || 0), 0);
        const pagu = Math.round(estimasiTotal * cat.alokasiRatio);
        const pct = pagu > 0 ? Math.min(999, (realisasiIni / pagu) * 100) : 0;
        return {
            pos: cat.pos,
            jumlahTransaksi: items.length,
            alokasi_pagu: pagu,
            total_realisasi: realisasiIni,
            sisa_pagu: Math.max(0, pagu - realisasiIni),
            persentase: pct,
        };
    });
});

const grandPagu = computed(() => laporanRows.value.reduce((acc, it) => acc + it.alokasi_pagu, 0));
const grandRealisasi = computed(() => laporanRows.value.reduce((acc, it) => acc + it.total_realisasi, 0));
const sisaPagu = computed(() => grandPagu.value - grandRealisasi.value);
const grandPersen = computed(() => (grandPagu.value > 0 ? (grandRealisasi.value / grandPagu.value) * 100 : 0));

const exportCsv = () => {
    const header = ["No", "Pos Anggaran Belanja", "Jumlah Transaksi", "Pagu Alokasi", "Realisasi", "Sisa Pagu", "Serapan (%)"];
    const lines = [
        header.join(","),
        ...laporanRows.value.map((r, idx) =>
            [
                idx + 1,
                `"${sanitizeCsvCell(r.pos).replace(/"/g, '""')}"`,
                r.jumlahTransaksi,
                r.alokasi_pagu,
                r.total_realisasi,
                r.sisa_pagu,
                r.persentase.toFixed(1),
            ].join(",")
        ),
    ];
    const blob = new Blob([lines.join("\n")], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `laporan-periodik-${selectedPeriode.value}.csv`;
    link.click();
    URL.revokeObjectURL(url);
};
</script>

<template>
    <div class="space-y-6">
        <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center font-bold border border-blue-200">
                        <BarChart3 class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Laporan Keuangan Periodik SPPG</h1>
                        <p class="text-xs text-slate-600 font-medium">Rekap serapan anggaran belanja berdasarkan transaksi berstatus disetujui</p>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                <label class="sr-only" for="periodik-filter">Filter periode</label>
                <select
                    id="periodik-filter"
                    v-model="selectedPeriode"
                    class="h-10 px-3 text-xs rounded-xl border border-slate-200 bg-white font-semibold text-slate-700 shadow-2xs"
                >
                    <option v-for="opt in periodeOptions" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
                    </option>
                </select>
                <button
                    type="button"
                    @click="exportCsv"
                    class="h-10 px-3.5 text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-xl cursor-pointer flex items-center gap-1.5 shadow-2xs"
                >
                    <Download class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Unduh CSV</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs">
                <span class="text-xs font-semibold text-slate-600 block">Total Pagu Anggaran</span>
                <span class="text-base font-mono font-bold text-slate-900 mt-1 block tabular-nums">{{ formatRupiah(grandPagu) }}</span>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs">
                <span class="text-xs font-semibold text-slate-600 block">Total Serapan Realisasi</span>
                <span class="text-base font-mono font-bold text-emerald-700 mt-1 block tabular-nums">{{ formatRupiah(grandRealisasi) }}</span>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs">
                <span class="text-xs font-semibold text-slate-600 block">Sisa Alokasi Pagu</span>
                <span class="text-base font-mono font-bold text-amber-800 mt-1 block tabular-nums">{{ formatRupiah(sisaPagu) }}</span>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs">
                <span class="text-xs font-semibold text-slate-600 block">Persentase Serapan</span>
                <span class="text-base font-mono font-bold text-blue-700 mt-1 block tabular-nums">{{ grandPersen.toFixed(1) }}%</span>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-slate-600 font-semibold">
                            <th class="p-3.5 text-center w-12">No</th>
                            <th class="py-3.5 px-4">Pos Anggaran Belanja</th>
                            <th class="py-3.5 px-4 text-right">Transaksi</th>
                            <th class="py-3.5 px-4 text-right">Pagu Alokasi</th>
                            <th class="py-3.5 px-4 text-right">Total Realisasi</th>
                            <th class="py-3.5 px-4 text-right">Sisa Alokasi</th>
                            <th class="py-3.5 px-4 text-right">% Serapan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(row, idx) in laporanRows" :key="row.key" class="hover:bg-slate-50 transition-colors">
                            <td class="p-3.5 text-center font-semibold text-slate-600">{{ idx + 1 }}</td>
                            <td class="p-3.5 font-semibold text-slate-900">{{ row.pos }}</td>
                            <td class="p-3.5 text-right font-mono text-slate-700 tabular-nums">{{ row.jumlahTransaksi }}</td>
                            <td class="p-3.5 text-right font-mono font-semibold text-slate-700 tabular-nums">{{ formatRupiah(row.alokasi_pagu) }}</td>
                            <td class="p-3.5 text-right font-mono font-bold text-emerald-700 tabular-nums">{{ formatRupiah(row.total_realisasi) }}</td>
                            <td class="p-3.5 text-right font-mono text-slate-700 tabular-nums">{{ formatRupiah(row.sisa_pagu) }}</td>
                            <td class="p-3.5 text-right font-mono font-semibold text-blue-700 tabular-nums">{{ row.persentase.toFixed(1) }}%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
