<script setup>
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import { BookOpen } from "lucide-vue-next";

defineProps({
    bkuList: {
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
                        <BookOpen class="h-5 w-5 text-primary" aria-hidden="true" />
                        <span>Buku Kas Umum (BKU) SPPG</span>
                    </CardTitle>
                    <CardDescription class="text-xs sm:text-sm">
                        Pembukuan kas induk mencatat seluruh mutasi debit,
                        kredit, dan saldo kumulatif dari transaksi disetujui.
                    </CardDescription>
                </div>
            </CardHeader>
            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-[800px] text-left text-xs border-collapse"
                >
                    <thead
                        class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-xs"
                    >
                        <tr>
                            <th class="py-3.5 px-4">No. Bukti</th>
                            <th class="py-3.5 px-4">Tanggal</th>
                            <th class="py-3.5 px-4">Uraian Transaksi</th>
                            <th class="py-3.5 px-4 text-right">Penerimaan (Debit)</th>
                            <th class="py-3.5 px-4 text-right">
                                Pengeluaran (Kredit)
                            </th>
                            <th class="py-3.5 px-4 text-right">Saldo Kas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(b, idx) in bkuList"
                            :key="b.no_bukti || idx"
                            class="hover:bg-slate-50 transition-colors"
                        >
                            <td class="p-3.5 font-mono font-bold text-primary">
                                {{ b.no_bukti }}
                            </td>
                            <td class="p-3.5 text-slate-700 whitespace-nowrap">
                                {{ formatTanggalIndo(b.tanggal) }}
                            </td>
                            <td class="p-3.5 font-semibold text-slate-900">
                                {{ b.uraian }}
                            </td>
                            <td
                                class="p-3.5 text-right font-bold font-mono text-emerald-800"
                            >
                                {{ b.debit ? formatRupiah(b.debit) : "-" }}
                            </td>
                            <td
                                class="p-3.5 text-right font-bold font-mono text-rose-800"
                            >
                                {{ b.kredit ? formatRupiah(b.kredit) : "-" }}
                            </td>
                            <td
                                class="p-3.5 text-right font-extrabold font-mono text-slate-900"
                            >
                                {{ formatRupiah(b.saldo) }}
                            </td>
                        </tr>
                        <tr v-if="bkuList.length === 0">
                            <td colspan="6" class="p-8 text-center text-slate-600">
                                Belum ada transaksi berstatus Disetujui untuk dicatat di Buku Kas Umum. Catat atau setujui transaksi pada sub-menu Transaksi terlebih dahulu.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </div>
</template>
