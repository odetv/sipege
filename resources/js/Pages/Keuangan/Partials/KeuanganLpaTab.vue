<script setup>
import { computed } from "vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import { FileCheck2 } from "lucide-vue-next";

const props = defineProps({
    summary: {
        type: Object,
        required: true,
    },
    transaksiList: {
        type: Array,
        default: () => [],
    },
    formatRupiah: {
        type: Function,
        required: true,
    },
});

const paguTotal = computed(() => Number(props.summary?.estimasi_bulanan_total || 0));

const totalRealisasi = computed(() => {
    return (props.transaksiList || [])
        .filter((t) => t.status === "Disetujui" && (t.arus === "Keluar" || !t.arus))
        .reduce((acc, t) => acc + Number(t.nominal || 0), 0);
});

const persenSerapan = computed(() => {
    if (paguTotal.value <= 0) return 0;
    return ((totalRealisasi.value / paguTotal.value) * 100).toFixed(1);
});
</script>

<template>
    <div class="space-y-6">
        <Card className="bg-white border-slate-200">
            <CardHeader
                className="p-4 sm:p-5 border-b border-slate-100 bg-slate-50 flex flex-col md:flex-row md:items-center md:justify-between gap-4"
            >
                <div>
                    <CardTitle
                        className="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2"
                    >
                        <FileCheck2 class="h-5 w-5 text-primary" aria-hidden="true" />
                        <span
                            >Laporan Pertanggungjawaban Anggaran (LPA) SPPG</span
                        >
                    </CardTitle>
                    <CardDescription class="text-xs sm:text-sm">
                        Rekapitulasi serapan anggaran berdasarkan transaksi belanja berstatus Disetujui.
                    </CardDescription>
                </div>
            </CardHeader>
            <CardContent className="p-4 sm:p-6 space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div
                        class="p-4 rounded-xl border border-slate-200 bg-slate-50"
                    >
                        <p
                            class="text-xs font-semibold text-slate-600"
                        >
                            Estimasi Pagu Bulanan BGN
                        </p>
                        <h3 class="text-xl font-extrabold font-mono text-slate-900 mt-1">
                            {{ formatRupiah(paguTotal) }}
                        </h3>
                    </div>
                    <div
                        class="p-4 rounded-xl border border-emerald-200 bg-emerald-50"
                    >
                        <p
                            class="text-xs font-semibold text-emerald-800"
                        >
                            Total Realisasi Belanja Disetujui
                        </p>
                        <h3 class="text-xl font-extrabold font-mono text-emerald-900 mt-1">
                            {{ formatRupiah(totalRealisasi) }}
                        </h3>
                    </div>
                    <div
                        class="p-4 rounded-xl border border-blue-200 bg-blue-50"
                    >
                        <p
                            class="text-xs font-semibold text-blue-800"
                        >
                            Persentase Serapan Riil
                        </p>
                        <h3 class="text-xl font-extrabold font-mono text-blue-900 mt-1">
                            {{ persenSerapan }}%
                        </h3>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
