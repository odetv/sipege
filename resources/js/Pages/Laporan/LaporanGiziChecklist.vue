<script setup>
import { ref, computed } from "vue";
import { Head, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { Calendar, CheckSquare, ClipboardCheck, Printer, UtensilsCrossed, FileCheck2 } from "lucide-vue-next";

const props = defineProps({
    reportType: { type: String, required: true }, // 'pemeriksaan-bahan-pangan' | 'sample-makanan' | 'uji-organoleptik' | 'bast-distribusi'
    tanggal: { type: String, required: true },
    unitMeta: { type: Object, default: () => ({}) },
    kopConfig: { type: Object, default: null },
    penerimaanRows: { type: Array, default: () => [] },
    menuRows: { type: Array, default: () => [] },
    kpmRows: { type: Array, default: () => [] },
});

const selectedTanggal = ref(props.tanggal);

const REPORT_META = {
    "pemeriksaan-bahan-pangan": {
        title: "Checklist Pemeriksaan Bahan Pangan",
        subtitle: "Verifikasi mutu, kesegaran, kemasan, dan kelayakan bahan pangan yang diterima SPPG",
        routeName: "laporan-gizi.pemeriksaan-bahan-pangan",
        icon: ClipboardCheck,
    },
    "sample-makanan": {
        title: "Checklist Sample Makanan",
        subtitle: "Pencatatan pengambilan dan penyimpanan food sample (bank sampel 2x24 jam)",
        routeName: "laporan-gizi.sample-makanan",
        icon: UtensilsCrossed,
    },
    "uji-organoleptik": {
        title: "Checklist Uji Organoleptik",
        subtitle: "Penilaian sensori rasa, aroma, warna, tekstur, dan suhu sajian sebelum distribusi",
        routeName: "laporan-gizi.uji-organoleptik",
        icon: CheckSquare,
    },
    "bast-distribusi": {
        title: "BAST Distribusi",
        subtitle: "Berita Acara Serah Terima (BAST) penyaluran paket makanan bergizi gratis ke KPM",
        routeName: "laporan-gizi.bast-distribusi",
        icon: FileCheck2,
    },
};

const meta = computed(() => REPORT_META[props.reportType] || REPORT_META["pemeriksaan-bahan-pangan"]);

const localChecked = ref({});

function toggleCheck(key) {
    localChecked.value[key] = !localChecked.value[key];
}

function reloadTanggal() {
    router.get(
        route(meta.value.routeName),
        { tanggal: selectedTanggal.value },
        { preserveState: false, preserveScroll: true },
    );
}

function formatTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    const parts = String(dateStr).substring(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    const months = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
    return `${Number(parts[2])} ${months[Number(parts[1]) - 1] || parts[1]} ${parts[0]}`;
}

function handlePrint() {
    window.print();
}
</script>

<template>
    <AppLayout :title="meta.title" :subtitle="meta.subtitle">
        <Head :title="`${meta.title} - SIPEGE`" />

        <div class="space-y-4">
            <!-- Toolbar Filter & Cetak -->
            <div class="print:hidden bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0">
                        <component :is="meta.icon" class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-sm sm:text-base font-extrabold text-slate-900">{{ meta.title }}</h1>
                        <p class="text-xs text-slate-500">{{ meta.subtitle }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <div class="relative">
                        <Calendar class="h-3.5 w-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="selectedTanggal"
                            type="date"
                            @change="reloadTanggal"
                            class="h-10 pl-8 pr-3 text-xs font-bold rounded-xl border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                    </div>
                    <button
                        type="button"
                        @click="handlePrint"
                        class="h-10 px-4 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold flex items-center gap-1.5 cursor-pointer shadow-xs transition-colors"
                    >
                        <Printer class="h-4 w-4" />
                        <span>Cetak / PDF</span>
                    </button>
                </div>
            </div>

            <!-- Lembar Dokumen -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-8 shadow-2xs space-y-5 print:border-none print:shadow-none print:p-0">
                <div class="text-center border-b-2 border-slate-800 pb-3">
                    <div class="text-sm sm:text-base font-black uppercase text-slate-900">{{ unitMeta.nama }}</div>
                    <div class="text-[11px] text-slate-600">{{ unitMeta.alamat }}</div>
                </div>

                <div class="text-center">
                    <h2 class="text-sm sm:text-base font-extrabold uppercase text-slate-900">{{ meta.title }}</h2>
                    <p class="text-xs text-slate-600 mt-0.5">Tanggal: {{ formatTanggalIndo(tanggal) }}</p>
                </div>

                <!-- 1. Pemeriksaan Bahan Pangan -->
                <div v-if="reportType === 'pemeriksaan-bahan-pangan'" class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse border border-slate-300">
                        <thead class="bg-slate-100 text-slate-800 font-extrabold">
                            <tr>
                                <th class="border border-slate-300 p-2 text-center w-10">No</th>
                                <th class="border border-slate-300 p-2 text-left">Nama Bahan Pangan</th>
                                <th class="border border-slate-300 p-2 text-left">Supplier</th>
                                <th class="border border-slate-300 p-2 text-center">Jumlah</th>
                                <th class="border border-slate-300 p-2 text-center">Fisik &amp; Kemasan</th>
                                <th class="border border-slate-300 p-2 text-center">Layak</th>
                                <th class="border border-slate-300 p-2 text-left">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in penerimaanRows" :key="row.id" class="hover:bg-slate-50">
                                <td class="border border-slate-300 p-2 text-center font-bold">{{ idx + 1 }}</td>
                                <td class="border border-slate-300 p-2 font-semibold">{{ row.nama_bahan }}</td>
                                <td class="border border-slate-300 p-2">{{ row.supplier }}</td>
                                <td class="border border-slate-300 p-2 text-center">{{ row.qty }} {{ row.satuan }}</td>
                                <td class="border border-slate-300 p-2 text-center">{{ row.kondisi }}</td>
                                <td class="border border-slate-300 p-2 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="localChecked[`bp-${row.id}`] ?? true"
                                        @change="toggleCheck(`bp-${row.id}`)"
                                        class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer"
                                    />
                                </td>
                                <td class="border border-slate-300 p-2">{{ row.catatan }}</td>
                            </tr>
                            <tr v-if="penerimaanRows.length === 0">
                                <td colspan="7" class="border border-slate-300 p-6 text-center text-slate-400">
                                    Belum ada data penerimaan bahan pangan pada tanggal {{ formatTanggalIndo(tanggal) }}.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 2. Checklist Sample Makanan -->
                <div v-else-if="reportType === 'sample-makanan'" class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse border border-slate-300">
                        <thead class="bg-slate-100 text-slate-800 font-extrabold">
                            <tr>
                                <th class="border border-slate-300 p-2 text-center w-10">No</th>
                                <th class="border border-slate-300 p-2 text-left">No. WO</th>
                                <th class="border border-slate-300 p-2 text-left">Nama Menu</th>
                                <th class="border border-slate-300 p-2 text-center">Jml Sample</th>
                                <th class="border border-slate-300 p-2 text-center">Wadah Tertutup &amp; Label</th>
                                <th class="border border-slate-300 p-2 text-center">Simpan 2x24 Jam (Chiller)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in menuRows" :key="row.id" class="hover:bg-slate-50">
                                <td class="border border-slate-300 p-2 text-center font-bold">{{ idx + 1 }}</td>
                                <td class="border border-slate-300 p-2 font-mono font-semibold">{{ row.nomor_wo }}</td>
                                <td class="border border-slate-300 p-2 font-semibold">{{ row.nama_menu }}</td>
                                <td class="border border-slate-300 p-2 text-center">{{ row.sampel_porsi }} Porsi</td>
                                <td class="border border-slate-300 p-2 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="localChecked[`sm-wadah-${row.id}`] ?? true"
                                        @change="toggleCheck(`sm-wadah-${row.id}`)"
                                        class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer"
                                    />
                                </td>
                                <td class="border border-slate-300 p-2 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="localChecked[`sm-simpan-${row.id}`] ?? true"
                                        @change="toggleCheck(`sm-simpan-${row.id}`)"
                                        class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer"
                                    />
                                </td>
                            </tr>
                            <tr v-if="menuRows.length === 0">
                                <td colspan="6" class="border border-slate-300 p-6 text-center text-slate-400">
                                    Belum ada Work Order / menu terjadwal pada tanggal {{ formatTanggalIndo(tanggal) }}.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 3. Checklist Uji Organoleptik -->
                <div v-else-if="reportType === 'uji-organoleptik'" class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse border border-slate-300">
                        <thead class="bg-slate-100 text-slate-800 font-extrabold">
                            <tr>
                                <th class="border border-slate-300 p-2 text-center w-10">No</th>
                                <th class="border border-slate-300 p-2 text-left">No. WO</th>
                                <th class="border border-slate-300 p-2 text-left">Nama Menu</th>
                                <th class="border border-slate-300 p-2 text-center">Warna</th>
                                <th class="border border-slate-300 p-2 text-center">Aroma</th>
                                <th class="border border-slate-300 p-2 text-center">Rasa</th>
                                <th class="border border-slate-300 p-2 text-center">Tekstur</th>
                                <th class="border border-slate-300 p-2 text-center">Layak Distribusi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in menuRows" :key="row.id" class="hover:bg-slate-50">
                                <td class="border border-slate-300 p-2 text-center font-bold">{{ idx + 1 }}</td>
                                <td class="border border-slate-300 p-2 font-mono font-semibold">{{ row.nomor_wo }}</td>
                                <td class="border border-slate-300 p-2 font-semibold">{{ row.nama_menu }}</td>
                                <td class="border border-slate-300 p-2 text-center"><input type="checkbox" :checked="localChecked[`uo-w-${row.id}`] ?? true" @change="toggleCheck(`uo-w-${row.id}`)" class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer" /></td>
                                <td class="border border-slate-300 p-2 text-center"><input type="checkbox" :checked="localChecked[`uo-a-${row.id}`] ?? true" @change="toggleCheck(`uo-a-${row.id}`)" class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer" /></td>
                                <td class="border border-slate-300 p-2 text-center"><input type="checkbox" :checked="localChecked[`uo-r-${row.id}`] ?? true" @change="toggleCheck(`uo-r-${row.id}`)" class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer" /></td>
                                <td class="border border-slate-300 p-2 text-center"><input type="checkbox" :checked="localChecked[`uo-t-${row.id}`] ?? true" @change="toggleCheck(`uo-t-${row.id}`)" class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer" /></td>
                                <td class="border border-slate-300 p-2 text-center"><input type="checkbox" :checked="localChecked[`uo-l-${row.id}`] ?? true" @change="toggleCheck(`uo-l-${row.id}`)" class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer" /></td>
                            </tr>
                            <tr v-if="menuRows.length === 0">
                                <td colspan="8" class="border border-slate-300 p-6 text-center text-slate-400">
                                    Belum ada Work Order / menu terjadwal pada tanggal {{ formatTanggalIndo(tanggal) }}.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 4. BAST Distribusi -->
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse border border-slate-300">
                        <thead class="bg-slate-100 text-slate-800 font-extrabold">
                            <tr>
                                <th class="border border-slate-300 p-2 text-center w-10">No</th>
                                <th class="border border-slate-300 p-2 text-left">Nama Satuan / KPM</th>
                                <th class="border border-slate-300 p-2 text-left">Kategori</th>
                                <th class="border border-slate-300 p-2 text-center">Porsi Kecil</th>
                                <th class="border border-slate-300 p-2 text-center">Porsi Besar</th>
                                <th class="border border-slate-300 p-2 text-center">Total Porsi</th>
                                <th class="border border-slate-300 p-2 text-left">Penerima / PIC</th>
                                <th class="border border-slate-300 p-2 text-center">Diterima</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in kpmRows" :key="row.id" class="hover:bg-slate-50">
                                <td class="border border-slate-300 p-2 text-center font-bold">{{ idx + 1 }}</td>
                                <td class="border border-slate-300 p-2 font-semibold">{{ row.nama_kelompok }}</td>
                                <td class="border border-slate-300 p-2">{{ row.kategori }}</td>
                                <td class="border border-slate-300 p-2 text-center">{{ row.porsi_kecil }}</td>
                                <td class="border border-slate-300 p-2 text-center">{{ row.porsi_besar }}</td>
                                <td class="border border-slate-300 p-2 text-center font-bold">{{ row.total_porsi }}</td>
                                <td class="border border-slate-300 p-2">{{ row.pic_nama }}</td>
                                <td class="border border-slate-300 p-2 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="localChecked[`bast-${row.id}`] ?? true"
                                        @change="toggleCheck(`bast-${row.id}`)"
                                        class="h-4 w-4 rounded border-slate-400 text-emerald-600 cursor-pointer"
                                    />
                                </td>
                            </tr>
                            <tr v-if="kpmRows.length === 0">
                                <td colspan="8" class="border border-slate-300 p-6 text-center text-slate-400">
                                    Belum ada Kelompok Penerima Manfaat (KPM) aktif.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tanda Tangan -->
                <div class="grid grid-cols-2 gap-8 pt-6 text-xs text-center">
                    <div>
                        <p class="text-slate-600">Mengetahui,</p>
                        <p class="font-bold text-slate-800">Kepala SPPG</p>
                        <div class="h-16"></div>
                        <p class="font-bold underline text-slate-900">{{ unitMeta.kepala_sppg || '........................' }}</p>
                    </div>
                    <div>
                        <p class="text-slate-600">{{ formatTanggalIndo(tanggal) }}</p>
                        <p class="font-bold text-slate-800">Pengawas Gizi</p>
                        <div class="h-16"></div>
                        <p class="font-bold underline text-slate-900">{{ unitMeta.pengawas_gizi || '........................' }}</p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
