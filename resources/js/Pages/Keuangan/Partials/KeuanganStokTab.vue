<script setup>
import { ref, computed } from "vue";
import { Boxes, Search, CheckCircle2 } from "lucide-vue-next";

const props = defineProps({
    poList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        default: (val) => "Rp " + Number(val || 0).toLocaleString("id-ID"),
    },
});

const searchQuery = ref("");

const stokItems = computed(() => {
    const map = {};
    for (const po of props.poList || []) {
        if (!["Disetujui", "Lunas", "Selesai", "Terverifikasi"].includes(po.status_po)) continue;
        for (const it of po.items || []) {
            const name = (it.nama || "").trim();
            if (!name) continue;
            const key = name.toLowerCase();
            if (!map[key]) {
                map[key] = {
                    id: key,
                    nama: name,
                    kategori: it.kategori || "Bahan Pangan",
                    stok_masuk: 0,
                    satuan: it.satuan || "kg",
                    nilai_aset: 0,
                    terakhir_update: po.tanggal || "-",
                };
            }
            map[key].stok_masuk += Number(it.qty || it.jumlah || 0);
            map[key].nilai_aset += Number(it.subtotal || it.total || 0);
            if (po.tanggal && String(po.tanggal) > String(map[key].terakhir_update)) {
                map[key].terakhir_update = po.tanggal;
            }
        }
    }
    return Object.values(map);
});

const filteredStok = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();
    if (!q) return stokItems.value;
    return stokItems.value.filter(
        (item) =>
            item.nama.toLowerCase().includes(q) ||
            item.kategori.toLowerCase().includes(q),
    );
});

const totalAsetStok = computed(() => {
    return stokItems.value.reduce((acc, it) => acc + it.nilai_aset, 0);
});
</script>

<template>
    <div class="space-y-6">
        <div class="p-6 rounded-2xl bg-white border border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center">
                        <Boxes class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">Rekap Pengadaan &amp; Persediaan Pangan</h1>
                        <p class="text-xs text-slate-600 font-medium">Agregasi bahan baku pangan dari Purchase Order yang telah disetujui</p>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                <div class="px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-left">
                    <span class="text-xs font-bold text-slate-600 block">Total Nilai PO Bahan</span>
                    <span class="text-sm font-mono font-black text-slate-900">{{ formatRupiah(totalAsetStok) }}</span>
                </div>
                <div class="px-4 py-2.5 rounded-xl bg-blue-50 border border-blue-200 text-left">
                    <span class="text-xs font-bold text-blue-800 block">Jumlah Item Pangan</span>
                    <span class="text-sm font-mono font-black text-blue-900">{{ stokItems.length }} Bahan</span>
                </div>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="relative w-full sm:w-80">
                <Search class="h-4 w-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-600" aria-hidden="true" />
                <label for="stok-search" class="sr-only">Cari bahan pangan</label>
                <input
                    id="stok-search"
                    v-model="searchQuery"
                    type="text"
                    placeholder="Cari nama bahan pangan..."
                    class="w-full h-10 pl-9 pr-3 text-xs rounded-xl border border-slate-300 bg-white focus:ring-2 focus:ring-blue-600/20 font-medium text-slate-900 placeholder:text-slate-600"
                />
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-slate-700 font-bold text-xs">
                            <th class="p-3.5 text-center w-12">No</th>
                            <th class="py-3.5 px-4">Nama Bahan Pangan</th>
                            <th class="py-3.5 px-4">Kategori</th>
                            <th class="py-3.5 px-4 text-right">Volume PO Disetujui</th>
                            <th class="py-3.5 px-4 text-right">Total Nilai</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(item, idx) in filteredStok" :key="item.id" class="hover:bg-slate-50 transition-colors">
                            <td class="p-3.5 text-center font-bold text-slate-600">{{ idx + 1 }}</td>
                            <td class="p-3.5 font-bold text-slate-900">
                                {{ item.nama }}
                                <span class="block text-[11px] text-slate-600 font-medium mt-0.5">Pembaruan PO: {{ item.terakhir_update }}</span>
                            </td>
                            <td class="p-3.5 text-slate-700 font-medium">{{ item.kategori }}</td>
                            <td class="p-3.5 text-right font-mono font-bold text-slate-800">{{ item.stok_masuk.toLocaleString('id-ID') }} {{ item.satuan }}</td>
                            <td class="p-3.5 text-right font-mono font-bold text-emerald-800">{{ formatRupiah(item.nilai_aset) }}</td>
                            <td class="p-3.5 text-center">
                                <span class="px-2.5 py-1 rounded-md text-xs font-bold inline-flex items-center gap-1 bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    <CheckCircle2 class="h-3 w-3" aria-hidden="true" />
                                    <span>Tercatat PO</span>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="filteredStok.length === 0">
                            <td colspan="6" class="p-8 text-center text-slate-600 font-medium">
                                Belum ada bahan pangan dari PO berstatus Disetujui atau sesuai pencarian.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
