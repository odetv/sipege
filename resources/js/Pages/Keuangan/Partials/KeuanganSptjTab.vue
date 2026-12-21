<script setup>
import { ref } from "vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import { ShieldCheck } from "lucide-vue-next";

defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    pejabatSppg: {
        type: Object,
        default: () => ({}),
    },
    formatTanggalIndo: {
        type: Function,
        required: true,
    },
});

const nomorSptj = ref("");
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
                        <ShieldCheck class="h-5 w-5 text-primary" aria-hidden="true" />
                        <span>Surat Pernyataan Tanggung Jawab (SPTJ) Belanja</span>
                    </CardTitle>
                    <CardDescription class="text-xs sm:text-sm">
                        Dokumen formal pertanggungjawaban atas penggunaan
                        dana operasional SPPG.
                    </CardDescription>
                </div>
                <div class="w-full md:w-64">
                    <label for="nomor-sptj-input" class="block text-xs font-bold text-slate-700 mb-1">Nomor Surat SPTJ</label>
                    <input
                        id="nomor-sptj-input"
                        v-model="nomorSptj"
                        type="text"
                        placeholder="[NOMOR SURAT SPTJ]"
                        class="w-full h-9 px-3 rounded-lg border border-slate-300 text-xs font-mono text-slate-900 placeholder:text-slate-600"
                    />
                </div>
            </CardHeader>
            <CardContent
                className="p-6 sm:p-8 space-y-6 max-w-4xl mx-auto border border-slate-200 rounded-2xl bg-white my-4"
            >
                <div class="text-center space-y-1 border-b border-slate-200 pb-4">
                    <h3 class="text-base font-black text-slate-900 uppercase">
                        SURAT PERNYATAAN TANGGUNG JAWAB BELANJA (SPTJ)
                    </h3>
                    <p class="text-xs text-slate-600 font-mono">
                        Nomor: {{ nomorSptj || '[NOMOR SURAT SPTJ]' }}
                    </p>
                </div>
                <div
                    class="text-xs sm:text-sm text-slate-800 leading-relaxed space-y-3"
                >
                    <p>Yang bertanda tangan di bawah ini:</p>
                    <div class="pl-4 space-y-1 font-semibold text-slate-900">
                        <p>
                            Nama:
                            <span class="font-normal text-slate-800">{{
                                pejabatSppg?.kepala_sppg || user.nama_lengkap || user.nama || user.name || "[Nama Kepala SPPG]"
                            }}</span>
                        </p>
                        <p>
                            Unit SPPG:
                            <span class="font-normal text-slate-800">{{
                                unitSppg?.nama || unitSppg?.nama_unit || "[Nama Unit SPPG]"
                            }}</span>
                        </p>
                        <p>
                            Alamat:
                            <span class="font-normal text-slate-800">{{
                                unitSppg?.alamat_lengkap || unitSppg?.alamat || "[Alamat Unit SPPG]"
                            }}</span>
                        </p>
                    </div>
                    <p class="pt-2">
                        Menyatakan dengan sesungguhnya bahwa seluruh belanja
                        bahan baku, biaya operasional dapur, dan fasilitas
                        penyediaan Makanan Bergizi Gratis (MBG) telah
                        dilaksanakan sesuai dengan petunjuk teknis Badan Gizi
                        Nasional (BGN) dan didukung dengan bukti
                        pertanggungjawaban yang lengkap dan sah.
                    </p>
                </div>
                <div class="flex justify-end pt-6">
                    <div
                        class="text-center space-y-8 text-xs font-bold text-slate-900"
                    >
                        <p>
                            {{ unitSppg?.kabupaten || "[Kabupaten/Kota]" }},
                            {{ formatTanggalIndo(new Date().toISOString()) }}
                        </p>
                        <div
                            class="w-32 h-14 border border-dashed border-slate-400 rounded flex items-center justify-center text-xs text-slate-600 mx-auto"
                        >
                            Materai Rp 10.000
                        </div>
                        <p class="underline">
                            {{ pejabatSppg?.kepala_sppg || user.nama_lengkap || user.nama || user.name || "[Nama Kepala SPPG]" }}
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
