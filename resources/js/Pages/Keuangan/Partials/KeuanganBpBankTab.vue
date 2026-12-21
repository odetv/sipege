<script setup>
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import { Landmark } from "lucide-vue-next";

defineProps({
    bpBankList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        required: true,
    },
    formatTanggalIndo: {
        type: Function,
        required: true,
    },
});
</script>

<template>
    <div class="space-y-6">
        <Card className="bg-white border-slate-200 shadow-xs overflow-hidden">
            <CardHeader
                className="p-4 sm:p-5 border-b border-slate-100 bg-slate-50/50 flex flex-col md:flex-row md:items-center md:justify-between gap-4"
            >
                <div>
                    <CardTitle
                        className="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2"
                    >
                        <Landmark class="h-5 w-5 text-primary" aria-hidden="true" />
                        <span>Buku Pembantu (BP) Bank Unit SPPG</span>
                    </CardTitle>
                    <CardDescription class="text-xs sm:text-sm">
                        Pencatatan mutasi rekening bank/transfer unit SPPG BGN dari transaksi disetujui.
                    </CardDescription>
                </div>
            </CardHeader>
            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-[750px] text-left text-xs border-collapse"
                >
                    <thead
                        class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-xs"
                    >
                        <tr>
                            <th class="py-3.5 px-4">No. Referensi</th>
                            <th class="py-3.5 px-4">Tanggal</th>
                            <th class="py-3.5 px-4">Keterangan Mutasi</th>
                            <th class="py-3.5 px-4 text-right">Penerimaan</th>
                            <th class="py-3.5 px-4 text-right">Pengeluaran</th>
                            <th class="py-3.5 px-4 text-right">Saldo Bank</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(bk, idx) in bpBankList"
                            :key="bk.no_ref || idx"
                            class="hover:bg-slate-50 transition-colors"
                        >
                            <td class="p-3.5 font-mono font-bold text-primary">
                                {{ bk.no_ref }}
                            </td>
                            <td class="p-3.5 text-slate-700 whitespace-nowrap">
                                {{ formatTanggalIndo(bk.tanggal) }}
                            </td>
                            <td class="p-3.5 font-semibold text-slate-900">
                                {{ bk.uraian }}
                            </td>
                            <td
                                class="p-3.5 text-right font-bold font-mono text-emerald-800"
                            >
                                {{
                                    bk.penerimaan
                                        ? formatRupiah(bk.penerimaan)
                                        : "-"
                                }}
                            </td>
                            <td
                                class="p-3.5 text-right font-bold font-mono text-rose-800"
                            >
                                {{
                                    bk.pengeluaran
                                        ? formatRupiah(bk.pengeluaran)
                                        : "-"
                                }}
                            </td>
                            <td
                                class="p-3.5 text-right font-extrabold font-mono text-slate-900"
                            >
                                {{ formatRupiah(bk.saldo) }}
                            </td>
                        </tr>
                        <tr v-if="bpBankList.length === 0">
                            <td colspan="6" class="p-8 text-center text-slate-600">
                                Belum ada mutasi bank berstatus Disetujui. Catat atau setujui transaksi non-tunai pada sub-menu Transaksi untuk menampilkannya di sini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </div>
</template>
