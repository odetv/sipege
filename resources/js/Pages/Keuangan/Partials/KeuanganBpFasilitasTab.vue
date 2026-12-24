<script setup>
import { ref, computed } from "vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import Badge from "@/Components/ui/Badge.vue";
import { Building2, Search, CheckCircle2, Receipt, Layers } from "lucide-vue-next";

const props = defineProps({
    bpFasilitasList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        required: true,
    },
    formatTanggalIndo: {
        type: Function,
        default: (tgl) => tgl || "-",
    },
});

const searchQuery = ref("");

const filteredList = computed(() => {
    if (!searchQuery.value || !searchQuery.value.trim()) {
        return props.bpFasilitasList;
    }
    const q = searchQuery.value.toLowerCase().trim();
    return props.bpFasilitasList.filter((item) => {
        const no = String(item.nomor_transaksi || "").toLowerCase();
        const nama = String(item.nama_transaksi || "").toLowerCase();
        const vendor = String(item.vendor || "").toLowerCase();
        const ket = String(item.keterangan || "").toLowerCase();
        return no.includes(q) || nama.includes(q) || vendor.includes(q) || ket.includes(q);
    });
});

const totalRealisasi = computed(() => {
    return props.bpFasilitasList.reduce((acc, it) => acc + (Number(it.nominal) || 0), 0);
});
</script>

<template>
    <div class="space-y-6">
        <!-- KPI SUMMARY CARDS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0 border border-indigo-100">
                    <Building2 class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-600">Total Realisasi Fasilitas</div>
                    <div class="text-xl font-bold text-slate-900 mt-0.5 tabular-nums">
                        {{ formatRupiah(totalRealisasi) }}
                    </div>
                    <div class="text-xs text-emerald-700 font-medium mt-0.5 flex items-center gap-1">
                        <CheckCircle2 class="w-3.5 h-3.5" aria-hidden="true" /> Transaksi Sah Disetujui
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center shrink-0 border border-blue-200">
                    <Receipt class="w-6 h-6" aria-hidden="true" />
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-600">Jumlah Transaksi Riil</div>
                    <div class="text-xl font-bold text-slate-900 mt-0.5 tabular-nums">
                        {{ bpFasilitasList.length }} <span class="text-sm font-semibold text-slate-600">Item</span>
                    </div>
                    <div class="text-xs text-slate-600 font-medium mt-0.5">
                        Dari Buku Transaksi Keuangan
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs flex items-center gap-4 sm:col-span-2 lg:col-span-1">
                <div class="w-12 h-12 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 border border-slate-200">
                    <Layers class="w-6 h-6" aria-hidden="true" />
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-600">Alokasi Anggaran</div>
                    <div class="text-xl font-bold text-slate-900 mt-0.5">
                        Pos 10%
                    </div>
                    <div class="text-xs text-slate-600 font-medium mt-0.5">
                        Sewa Dapur, Peralatan Stainless & Sarpras
                    </div>
                </div>
            </div>
        </div>

        <!-- MAIN TABLE CARD -->
        <Card className="bg-white border-slate-200 shadow-xs overflow-hidden">
            <CardHeader className="p-4 sm:p-5 border-b border-slate-200 bg-slate-50 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <CardTitle className="text-base sm:text-lg font-bold text-slate-900 flex items-start sm:items-center gap-2">
                        <Building2 class="h-5 w-5 text-blue-700 shrink-0 mt-0.5 sm:mt-0" aria-hidden="true" />
                        <span>Buku Pembantu (BP) Pembelanjaan Insentif Fasilitas</span>
                    </CardTitle>
                    <CardDescription class="text-xs sm:text-sm text-slate-600 mt-0.5">
                        Daftar riil pengeluaran sewa tempat, perlengkapan dapur, dan sarpras pendukung yang telah berstatus <strong>Disetujui</strong> di Buku Transaksi.
                    </CardDescription>
                </div>

                <div class="w-full md:w-72 relative">
                    <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" />
                    <label class="sr-only" for="search-bp-fasilitas">Cari transaksi fasilitas</label>
                    <input
                        id="search-bp-fasilitas"
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari transaksi fasilitas, vendor..."
                        class="w-full h-10 pl-9 pr-3 text-xs rounded-lg border border-slate-300 transition-colors bg-white text-slate-800 placeholder:text-slate-500"
                    />
                </div>
            </CardHeader>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 font-semibold border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4 w-12 text-center">No</th>
                            <th class="py-3.5 px-4">No. Transaksi</th>
                            <th class="py-3.5 px-4">Tanggal</th>
                            <th class="py-3.5 px-4">Rincian Fasilitas / Sarpras</th>
                            <th class="py-3.5 px-4">Penyedia / Vendor</th>
                            <th class="py-3.5 px-4 text-center">Volume / Satuan</th>
                            <th class="py-3.5 px-4 text-right">Nominal Pengeluaran</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(item, idx) in filteredList"
                            :key="item.id || idx"
                            class="hover:bg-slate-50 transition-colors"
                        >
                            <td class="p-3.5 text-center text-slate-600 font-mono text-xs tabular-nums">
                                {{ idx + 1 }}
                            </td>
                            <td class="p-3.5 font-mono font-bold text-blue-700 whitespace-nowrap">
                                {{ item.nomor_transaksi || "-" }}
                            </td>
                            <td class="p-3.5 whitespace-nowrap text-slate-600">
                                {{ formatTanggalIndo(item.tanggal) }}
                            </td>
                            <td class="p-3.5 font-medium text-slate-900">
                                <div>{{ item.nama_transaksi }}</div>
                                <div v-if="item.keterangan && item.keterangan !== '-'" class="text-xs text-slate-600 mt-0.5 line-clamp-1">
                                    {{ item.keterangan }}
                                </div>
                            </td>
                            <td class="p-3.5 text-slate-700 whitespace-nowrap">
                                <span class="font-medium text-slate-800">{{ item.vendor || "-" }}</span>
                            </td>
                            <td class="p-3.5 text-center whitespace-nowrap">
                                <span class="font-bold text-slate-800 tabular-nums">{{ item.volume !== null && item.volume !== undefined ? item.volume : (item.qty || 1) }}</span>
                                <span class="text-slate-600 ml-1 font-normal">{{ item.satuan || "Unit" }}</span>
                            </td>
                            <td class="p-3.5 text-right font-bold text-blue-800 whitespace-nowrap font-mono tabular-nums">
                                {{ formatRupiah(item.nominal) }}
                            </td>
                            <td class="p-3.5 text-center whitespace-nowrap">
                                <Badge
                                    variant="outline"
                                    className="bg-emerald-50 text-emerald-800 border-emerald-200 font-semibold text-xs"
                                >
                                    {{ item.status || "Disetujui" }}
                                </Badge>
                            </td>
                        </tr>

                        <tr v-if="filteredList.length === 0">
                            <td colspan="8" class="p-8 text-center text-slate-600">
                                <div class="max-w-xs mx-auto space-y-2">
                                    <Building2 class="w-10 h-10 mx-auto text-slate-400 stroke-[1.5]" aria-hidden="true" />
                                    <div class="text-sm font-bold text-slate-800">
                                        {{ searchQuery ? 'Tidak ada data yang cocok' : 'Belum Ada Transaksi Insentif Fasilitas' }}
                                    </div>
                                    <div class="text-xs text-slate-600 leading-relaxed">
                                        {{ searchQuery ? 'Coba ubah kata kunci pencarian Anda.' : 'Data belanja sarpras riil akan tercantum di sini setelah transaksi kategori Insentif Fasilitas disetujui di Buku Transaksi.' }}
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="filteredList.length > 0" class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between text-xs text-slate-700 gap-2">
                <div>
                    Menampilkan <strong>{{ filteredList.length }}</strong> dari <strong>{{ bpFasilitasList.length }}</strong> transaksi fasilitas riil
                </div>
                <div class="font-bold text-slate-900 text-sm">
                    Total: <span class="text-blue-800 font-mono tabular-nums">{{ formatRupiah(filteredList.reduce((acc, it) => acc + (Number(it.nominal) || 0), 0)) }}</span>
                </div>
            </div>
        </Card>
    </div>
</template>
