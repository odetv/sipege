<script setup>
import { ref, computed, watch } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/Layouts/AppLayout.vue";
import { generateKopHtml } from "@/Services/kopDokumenHelper";
import { downloadLaporanPenggunaanDanaPdf } from "@/Services/exportLaporanPenggunaanDanaPdfHelper";
import {
    FileText,
    Download,
    RefreshCw,
    Calendar,
    CalendarRange,
    CalendarDays,
    Table2,
    Plus,
    Trash2,
    Edit3,
    Eye,
    Loader2,
} from "lucide-vue-next";

const props = defineProps({
    unitMeta: { type: Object, required: true },
    kopConfig: { type: Object, default: null },
    filters: { type: Object, required: true },
    periodes: { type: Array, default: () => [] },
    harian: { type: Object, required: true },
    mingguan: { type: Object, required: true },
    bulanan: { type: Object, required: true },
    rekapPorsi: { type: Object, required: true },
    initialTab: { type: String, default: "harian" },
    singleSection: { type: Boolean, default: false },
    pageTitle: { type: String, default: "Laporan Keuangan" },
});

const kopHtml = computed(() =>
    generateKopHtml(props.kopConfig || unitInfo.value, { mode: "preview", compact: true }),
);

const page = usePage();
const canPrint = computed(() => {
    if (page.props.auth?.isSuperAdmin) return true;
    return page.props.auth?.permissions?.laporan_penggunaan_dana?.actions?.print ?? true;
});

const activeTab = ref(props.initialTab || "harian"); // 'harian' | 'mingguan' | 'bulanan' | 'rekap_porsi'
watch(
    () => props.initialTab,
    (val) => {
        if (val) activeTab.value = val;
    },
);
const isEditMode = ref(true);
const isLoading = ref(false);

// Filter Controls
const filterTanggal = ref(props.filters.tanggal || "");
const filterPeriodeId = ref(props.filters.periode_id || "");
const filterStartDate = ref(props.filters.start_date || "");
const filterEndDate = ref(props.filters.end_date || "");
const filterBulan = ref(props.filters.bulan || "");

// Editable Local Copies
const unitInfo = ref(JSON.parse(JSON.stringify(props.unitMeta)));
const harianForm = ref(JSON.parse(JSON.stringify(props.harian)));
const mingguanForm = ref(JSON.parse(JSON.stringify(props.mingguan)));
const bulananForm = ref(JSON.parse(JSON.stringify(props.bulanan)));
const rekapPorsiForm = ref(JSON.parse(JSON.stringify(props.rekapPorsi)));

// Bulanan Sub-View Filter (semua | summary | anggaran | pm)
const bulananSection = ref("semua");

watch(filterPeriodeId, (newId) => {
    if (!newId) return;
    const found = props.periodes.find((p) => String(p.id) === String(newId));
    if (found) {
        if (found.tanggal_mulai) filterStartDate.value = found.tanggal_mulai;
        if (found.tanggal_selesai) filterEndDate.value = found.tanggal_selesai;
    }
});

async function reloadFromSystem() {
    isLoading.value = true;
    try {
        const res = await axios.get(route("laporan-penggunaan-dana.data"), {
            params: {
                tanggal: filterTanggal.value,
                periode_id: filterPeriodeId.value,
                start_date: filterStartDate.value,
                end_date: filterEndDate.value,
                bulan: filterBulan.value,
            },
        });
        const d = res.data;
        if (d.unitMeta) unitInfo.value = JSON.parse(JSON.stringify(d.unitMeta));
        if (d.harian) harianForm.value = JSON.parse(JSON.stringify(d.harian));
        if (d.mingguan) mingguanForm.value = JSON.parse(JSON.stringify(d.mingguan));
        if (d.bulanan) bulananForm.value = JSON.parse(JSON.stringify(d.bulanan));
        if (d.rekapPorsi) rekapPorsiForm.value = JSON.parse(JSON.stringify(d.rekapPorsi));
    } finally {
        isLoading.value = false;
    }
}

const isDownloadingPdf = ref(false);

async function handleDownloadPdf() {
    if (isDownloadingPdf.value) return;
    isDownloadingPdf.value = true;
    try {
        await downloadLaporanPenggunaanDanaPdf({
            activeTab: activeTab.value,
            kopConfig: props.kopConfig,
            unitInfo: unitInfo.value,
            harianForm: harianForm.value,
            mingguanForm: mingguanForm.value,
            bulananForm: bulananForm.value,
            bulananSection: bulananSection.value,
            rekapPorsiForm: rekapPorsiForm.value,
        });
    } finally {
        isDownloadingPdf.value = false;
    }
}

// ─── Computed Totals: Lampiran IX.a (Harian) ────────────────────────────────
const pesertaTotals = computed(() => {
    let laki = 0;
    let perempuan = 0;
    let jumlah = 0;
    for (const r of harianForm.value.peserta_didik || []) {
        laki += Number(r.jml_laki) || 0;
        perempuan += Number(r.jml_perempuan) || 0;
        jumlah += Number(r.jumlah) || 0;
    }
    return { laki, perempuan, jumlah };
});

const nonPesertaTotals = computed(() => {
    let laki = 0;
    let perempuan = 0;
    let jumlah = 0;
    for (const r of harianForm.value.non_peserta_didik || []) {
        laki += Number(r.jml_laki) || 0;
        perempuan += Number(r.jml_perempuan) || 0;
        jumlah += Number(r.jumlah) || 0;
    }
    return { laki, perempuan, jumlah };
});

const totalBahanBakuHarian = computed(() => {
    return (harianForm.value.bahan_baku || []).reduce((acc, r) => acc + (Number(r.total) || 0), 0);
});

const totalOperasionalHarian = computed(() => {
    return (harianForm.value.biaya_operasional || []).reduce((acc, r) => acc + (Number(r.biaya_per_hari) || 0), 0);
});

function syncBahanRowTotal(row) {
    const q = Number(row.jumlah) || 0;
    const h = Number(row.harga_satuan) || 0;
    row.total = Math.round(q * h);
}

function addBahanRow() {
    harianForm.value.bahan_baku.push({
        nama_bahan: "",
        jumlah: 0,
        satuan: "kg",
        harga_satuan: 0,
        total: 0,
    });
}

function removeBahanRow(idx) {
    if (harianForm.value.bahan_baku.length > 1) {
        harianForm.value.bahan_baku.splice(idx, 1);
    }
}

// ─── Computed Totals: Lampiran IX.b (2 Mingguan) & IX.c (Bulanan) ───────────
const mingguanTotalRealisasi = computed(() => {
    return (Number(mingguanForm.value.bahan_baku) || 0) + (Number(mingguanForm.value.operasional) || 0);
});

const mingguanSisaAnggaran = computed(() => {
    return (Number(mingguanForm.value.dana_pemasukan) || 0) - mingguanTotalRealisasi.value;
});

const bulananTotalRealisasi = computed(() => {
    return (Number(bulananForm.value.bahan_baku) || 0) + (Number(bulananForm.value.operasional) || 0);
});

const bulananSisaAnggaran = computed(() => {
    return (Number(bulananForm.value.dana_pemasukan) || 0) - bulananTotalRealisasi.value;
});

function addAnggaranRow() {
    const list = bulananForm.value.anggaran_rows || [];
    list.push({
        no: list.length + 1,
        tanggal: "",
        perihal: "",
        dana_masuk: 0,
        dana_keluar: 0,
        saldo: 0,
        keterangan: "",
    });
}

function removeAnggaranRow(idx) {
    if ((bulananForm.value.anggaran_rows || []).length > 1) {
        bulananForm.value.anggaran_rows.splice(idx, 1);
    }
}

const pmCategoryKeys = [
    "paud_tk",
    "sd_1_3",
    "sd_4_6",
    "smp_mts",
    "sma_ma",
    "ats_lt_9",
    "ats_9_18",
    "pendidik",
    "tendik",
    "ibu_hamil",
    "ibu_menyusui",
    "balita",
];

function computePmRowTotal(row) {
    return pmCategoryKeys.reduce((acc, k) => acc + (Number(row[k]) || 0), 0);
}

const bulananPmGrandTotal = computed(() => {
    const totals = { total: 0 };
    for (const k of pmCategoryKeys) totals[k] = 0;
    for (const row of bulananForm.value.pm_rows || []) {
        for (const k of pmCategoryKeys) {
            totals[k] += Number(row[k]) || 0;
        }
        totals.total += computePmRowTotal(row);
    }
    return totals;
});

function addPmRow() {
    const list = bulananForm.value.pm_rows || [];
    const empty = { no: list.length + 1, hari: "", tanggal: "", ket: "", total: 0 };
    for (const k of pmCategoryKeys) empty[k] = 0;
    list.push(empty);
}

function removePmRow(idx) {
    if ((bulananForm.value.pm_rows || []).length > 1) {
        bulananForm.value.pm_rows.splice(idx, 1);
    }
}

// ─── Lampiran X.a: Chunk Days into 5-Day Blocks ─────────────────────────────
const rekapPorsiBlocks = computed(() => {
    const days = rekapPorsiForm.value.days || [];
    const blocks = [];
    for (let i = 0; i < days.length; i += 5) {
        blocks.push(days.slice(i, i + 5));
    }
    if (blocks.length === 0) blocks.push([]);
    return blocks;
});

function getBlockRowTotal(row, blockDays) {
    return blockDays.reduce((acc, d) => {
        return acc + (Number(row.per_date?.[d.date]?.biaya) || 0);
    }, 0);
}

// ─── Formatting Helpers ─────────────────────────────────────────────────────
function formatRupiah(val) {
    const num = Number(val) || 0;
    return "Rp " + num.toLocaleString("id-ID");
}

function formatNumber(val) {
    const num = Number(val) || 0;
    return num === 0 ? "" : num.toLocaleString("id-ID");
}

function formatTanggalIndo(dateStr) {
    if (!dateStr) return "";
    const parts = String(dateStr).substring(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    const months = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
    const m = months[Number(parts[1]) - 1] || parts[1];
    return `${Number(parts[2])} ${m} ${parts[0]}`;
}

function formatDdMmYyyy(dateStr) {
    if (!dateStr) return "";
    const parts = String(dateStr).substring(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    return `${parts[2]}-${parts[1]}-${parts[0]}`;
}
</script>

<template>
    <AppLayout :title="pageTitle" subtitle="Template Resmi BGN TA 2026">
        <Head :title="`${pageTitle} - SIPEGE`" />

        <div class="space-y-4 print:space-y-0">
            <!-- ─── HEADER & KONTROL UTAMA (NON-PRINT) ─── -->
            <div class="print:hidden bg-white border border-slate-200 rounded-2xl p-4 sm:p-5 shadow-2xs space-y-4">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="flex items-start sm:items-center gap-3 min-w-0">
                        <div class="h-10 w-10 rounded-xl bg-sky-50 border border-sky-200 text-sky-700 flex items-center justify-center shrink-0">
                            <FileText class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <h1 class="text-base sm:text-lg font-extrabold text-slate-900 leading-tight">
                                {{ pageTitle }}
                            </h1>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Terisi otomatis dari data SPPG, Work Order, KPM, &amp; Transaksi Keuangan. Seluruh kolom dapat disesuaikan sebelum cetak.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 shrink-0 w-full lg:w-auto">
                        <button
                            type="button"
                            @click="isEditMode = !isEditMode"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border text-xs font-bold transition-colors cursor-pointer whitespace-nowrap"
                            :class="
                                isEditMode
                                    ? 'bg-amber-50 border-amber-300 text-amber-800 hover:bg-amber-100'
                                    : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100'
                            "
                        >
                            <Eye v-if="isEditMode" class="h-3.5 w-3.5 shrink-0" />
                            <Edit3 v-else class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ isEditMode ? "Mode Pratinjau" : "Mode Edit Data" }}</span>
                        </button>

                        <button
                            type="button"
                            @click="reloadFromSystem"
                            :disabled="isLoading"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap disabled:opacity-50"
                        >
                            <Loader2 v-if="isLoading" class="h-3.5 w-3.5 animate-spin shrink-0" />
                            <RefreshCw v-else class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>Muat Ulang</span>
                        </button>

                        <button
                            v-if="canPrint"
                            type="button"
                            @click="handleDownloadPdf"
                            :disabled="isDownloadingPdf"
                            class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer whitespace-nowrap disabled:opacity-50"
                        >
                            <Loader2 v-if="isDownloadingPdf" class="h-3.5 w-3.5 animate-spin shrink-0" />
                            <Download v-else class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ isDownloadingPdf ? "Menyusun PDF..." : "Download PDF" }}</span>
                        </button>
                    </div>
                </div>

                <!-- Tab Pilihan Template Resmi -->
                <div v-if="!singleSection" class="grid grid-cols-2 lg:grid-cols-4 gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="activeTab = 'harian'"
                        :class="[
                            'px-3 py-2.5 rounded-xl text-xs font-bold border transition-all flex items-center justify-center gap-2 cursor-pointer text-center',
                            activeTab === 'harian'
                                ? 'bg-sky-600 text-white border-sky-700 shadow-xs'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100',
                        ]"
                    >
                        <Calendar class="h-4 w-4 shrink-0" />
                        <span>Harian (IX.a)</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'mingguan'"
                        :class="[
                            'px-3 py-2.5 rounded-xl text-xs font-bold border transition-all flex items-center justify-center gap-2 cursor-pointer text-center',
                            activeTab === 'mingguan'
                                ? 'bg-sky-600 text-white border-sky-700 shadow-xs'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100',
                        ]"
                    >
                        <CalendarRange class="h-4 w-4 shrink-0" />
                        <span>2 Mingguan (IX.b)</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'bulanan'"
                        :class="[
                            'px-3 py-2.5 rounded-xl text-xs font-bold border transition-all flex items-center justify-center gap-2 cursor-pointer text-center',
                            activeTab === 'bulanan'
                                ? 'bg-sky-600 text-white border-sky-700 shadow-xs'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100',
                        ]"
                    >
                        <CalendarDays class="h-4 w-4 shrink-0" />
                        <span>Bulanan (IX.c)</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'rekap_porsi'"
                        :class="[
                            'px-3 py-2.5 rounded-xl text-xs font-bold border transition-all flex items-center justify-center gap-2 cursor-pointer text-center',
                            activeTab === 'rekap_porsi'
                                ? 'bg-sky-600 text-white border-sky-700 shadow-xs'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100',
                        ]"
                    >
                        <Table2 class="h-4 w-4 shrink-0" />
                        <span>Rekap Porsi (X.a)</span>
                    </button>
                </div>

                <!-- Bar Filter Sumber Data per Tab -->
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                    <div v-if="activeTab === 'harian'" class="flex flex-col sm:flex-row sm:items-center gap-2.5 w-full sm:w-auto">
                        <label class="font-bold text-slate-700 whitespace-nowrap">Tanggal Laporan:</label>
                        <input
                            type="date"
                            v-model="filterTanggal"
                            @change="reloadFromSystem"
                            class="h-9 px-3 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                        />
                    </div>

                    <div v-else-if="activeTab === 'mingguan' || activeTab === 'rekap_porsi'" class="flex flex-col sm:flex-row sm:items-center gap-2.5 flex-wrap w-full">
                        <div class="flex flex-col sm:flex-row sm:items-center gap-1.5">
                            <label class="font-bold text-slate-700 whitespace-nowrap">Periode:</label>
                            <select
                                v-model="filterPeriodeId"
                                @change="reloadFromSystem"
                                class="h-9 pl-3 pr-7 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            >
                                <option value="">Rentang Manual</option>
                                <option v-for="p in periodes" :key="p.id" :value="String(p.id)">
                                    Periode {{ p.nomor_periode }} ({{ formatDdMmYyyy(p.tanggal_mulai) }} s/d {{ formatDdMmYyyy(p.tanggal_selesai) }})
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <input
                                type="date"
                                v-model="filterStartDate"
                                @change="filterPeriodeId = ''; reloadFromSystem()"
                                class="h-9 px-2.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            />
                            <span class="text-slate-500 font-bold">s/d</span>
                            <input
                                type="date"
                                v-model="filterEndDate"
                                @change="filterPeriodeId = ''; reloadFromSystem()"
                                class="h-9 px-2.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            />
                        </div>
                    </div>

                    <div v-else-if="activeTab === 'bulanan'" class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 w-full">
                        <div class="flex items-center gap-2">
                            <label class="font-bold text-slate-700 whitespace-nowrap">Bulan Laporan:</label>
                            <input
                                type="month"
                                v-model="filterBulan"
                                @change="reloadFromSystem"
                                class="h-9 px-3 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            />
                        </div>

                        <div class="grid grid-cols-2 sm:inline-flex rounded-lg bg-white border border-slate-200 p-0.5 gap-0.5">
                            <button
                                v-for="sec in [
                                    { id: 'semua', label: 'Semua (A, B, C)' },
                                    { id: 'summary', label: 'A. Summary' },
                                    { id: 'anggaran', label: 'B. Anggaran' },
                                    { id: 'pm', label: 'C. Penerima Manfaat' },
                                ]"
                                :key="sec.id"
                                type="button"
                                @click="bulananSection = sec.id"
                                :class="[
                                    'px-2.5 py-1 rounded-md text-[11px] font-bold cursor-pointer transition-colors whitespace-nowrap',
                                    bulananSection === sec.id ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100',
                                ]"
                            >
                                {{ sec.label }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ════════════════════════════════════════════════════════════════ -->
            <!-- KERTAS DOKUMEN RESMI (SCROLL HORIZONTAL DI HP AGAR PRESISI A4)   -->
            <!-- ════════════════════════════════════════════════════════════════ -->
            <div class="overflow-x-auto pb-4 print:overflow-visible print:pb-0">
                <!-- ============================================================ -->
                <!-- TAB 1: LAMPIRAN IX.a LAPORAN HARIAN                          -->
                <!-- ============================================================ -->
                <div
                    v-if="activeTab === 'harian'"
                    class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-8 sm:p-10 min-w-[780px] max-w-[840px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:max-w-none print:min-w-0"
                >
                    <div v-html="kopHtml" class="mb-4"></div>
                    <h2 class="text-center text-[13px] font-bold uppercase tracking-wide mb-4">
                        Laporan Harian Penggunaan Dana Program MBG TA 2026
                    </h2>

                    <table class="w-full text-[12px] mb-4 border-collapse">
                        <tbody>
                            <tr>
                                <td class="w-28 py-0.5">Nomor</td>
                                <td class="w-4 py-0.5">:</td>
                                <td class="py-0.5">
                                    <input v-if="isEditMode" v-model="harianForm.nomor" type="text" placeholder="Contoh: 01/LPH/XII/2026" class="bgn-input w-64" />
                                    <span v-else>{{ harianForm.nomor || "-" }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-0.5">Nama SPPG</td>
                                <td class="py-0.5">:</td>
                                <td class="py-0.5">
                                    <input v-if="isEditMode" v-model="unitInfo.nama_sppg" type="text" class="bgn-input w-full max-w-md" />
                                    <span v-else>{{ unitInfo.nama_sppg }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-0.5">Kecamatan</td>
                                <td class="py-0.5">:</td>
                                <td class="py-0.5">
                                    <input v-if="isEditMode" v-model="unitInfo.kecamatan" type="text" class="bgn-input w-full max-w-md" />
                                    <span v-else>{{ unitInfo.kecamatan }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-0.5">Kab/Kota</td>
                                <td class="py-0.5">:</td>
                                <td class="py-0.5">
                                    <input v-if="isEditMode" v-model="unitInfo.kabupaten" type="text" class="bgn-input w-full max-w-md" />
                                    <span v-else>{{ unitInfo.kabupaten }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-0.5">Provinsi</td>
                                <td class="py-0.5">:</td>
                                <td class="py-0.5">
                                    <input v-if="isEditMode" v-model="unitInfo.provinsi" type="text" class="bgn-input w-full max-w-md" />
                                    <span v-else>{{ unitInfo.provinsi }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-0.5">Tanggal</td>
                                <td class="py-0.5">:</td>
                                <td class="py-0.5">{{ formatTanggalIndo(harianForm.tanggal) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-[12px] mt-3">Sasaran Penerima Manfaat</p>
                    <p class="text-[12px] mb-1">A. Peserta Didik</p>

                    <table class="bgn-table w-full text-[11px] mb-4">
                        <thead>
                            <tr>
                                <th rowspan="2" class="w-40">Kelompok Penerima Manfaat</th>
                                <th rowspan="2">Nama Sekolah</th>
                                <th colspan="2">Jenis Kelamin</th>
                                <th rowspan="2" class="w-16">Jumlah</th>
                            </tr>
                            <tr>
                                <th class="w-24">Jml Laki-laki</th>
                                <th class="w-24">Jml Perempuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in harianForm.peserta_didik" :key="row.key">
                                <td class="align-top">{{ row.kelompok }}</td>
                                <td class="align-top">
                                    <input v-if="isEditMode" v-model="row.nama_sekolah" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ row.nama_sekolah }}</span>
                                </td>
                                <td class="text-center align-top">
                                    <input v-if="isEditMode" v-model.number="row.jml_laki" type="number" min="0" class="bgn-input w-full text-center" />
                                    <span v-else>{{ formatNumber(row.jml_laki) }}</span>
                                </td>
                                <td class="text-center align-top">
                                    <input v-if="isEditMode" v-model.number="row.jml_perempuan" type="number" min="0" class="bgn-input w-full text-center" />
                                    <span v-else>{{ formatNumber(row.jml_perempuan) }}</span>
                                </td>
                                <td class="text-center align-top font-semibold">
                                    <input v-if="isEditMode" v-model.number="row.jumlah" type="number" min="0" class="bgn-input w-full text-center font-semibold" />
                                    <span v-else>{{ formatNumber(row.jumlah) }}</span>
                                </td>
                            </tr>
                            <tr class="font-bold">
                                <td colspan="2" class="text-center">Total</td>
                                <td class="text-center">{{ formatNumber(pesertaTotals.laki) }}</td>
                                <td class="text-center">{{ formatNumber(pesertaTotals.perempuan) }}</td>
                                <td class="text-center">{{ formatNumber(pesertaTotals.jumlah) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-[12px] mb-1">B. Non-Peserta Didik</p>
                    <table class="bgn-table w-full text-[11px] mb-5">
                        <thead>
                            <tr>
                                <th rowspan="2" class="w-40">Kelompok Penerima Manfaat</th>
                                <th rowspan="2">Nama Posyandu</th>
                                <th colspan="2">Jenis Kelamin</th>
                                <th rowspan="2" class="w-16">Jumlah</th>
                            </tr>
                            <tr>
                                <th class="w-24">Jml Laki-laki</th>
                                <th class="w-24">Jml Perempuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in harianForm.non_peserta_didik" :key="row.key">
                                <td class="align-top">{{ row.kelompok }}</td>
                                <td class="align-top">
                                    <input v-if="isEditMode" v-model="row.nama_posyandu" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ row.nama_posyandu }}</span>
                                </td>
                                <td class="text-center align-top">
                                    <input v-if="isEditMode" v-model.number="row.jml_laki" type="number" min="0" class="bgn-input w-full text-center" />
                                    <span v-else>{{ formatNumber(row.jml_laki) }}</span>
                                </td>
                                <td class="text-center align-top">
                                    <input v-if="isEditMode" v-model.number="row.jml_perempuan" type="number" min="0" class="bgn-input w-full text-center" />
                                    <span v-else>{{ formatNumber(row.jml_perempuan) }}</span>
                                </td>
                                <td class="text-center align-top font-semibold">
                                    <input v-if="isEditMode" v-model.number="row.jumlah" type="number" min="0" class="bgn-input w-full text-center font-semibold" />
                                    <span v-else>{{ formatNumber(row.jumlah) }}</span>
                                </td>
                            </tr>
                            <tr class="font-bold">
                                <td colspan="2" class="text-center">Total</td>
                                <td class="text-center">{{ formatNumber(nonPesertaTotals.laki) }}</td>
                                <td class="text-center">{{ formatNumber(nonPesertaTotals.perempuan) }}</td>
                                <td class="text-center">{{ formatNumber(nonPesertaTotals.jumlah) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-[12px]">Rincian Pembelanjaan</p>
                    <div class="flex items-center justify-between mb-1">
                        <p class="text-[12px]">A. Bahan Baku Pangan</p>
                        <button
                            v-if="isEditMode"
                            type="button"
                            @click="addBahanRow"
                            class="print:hidden inline-flex items-center gap-1 px-2 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-bold hover:bg-sky-100 cursor-pointer"
                        >
                            <Plus class="h-3 w-3" /> Tambah Bahan
                        </button>
                    </div>

                    <table class="bgn-table w-full text-[11px] mb-5">
                        <thead>
                            <tr>
                                <th>Nama Bahan Baku</th>
                                <th class="w-20">Jumlah</th>
                                <th class="w-24">Unit Satuan</th>
                                <th class="w-28">Harga Satuan</th>
                                <th class="w-28">Total</th>
                                <th v-if="isEditMode" class="w-8 print:hidden"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in harianForm.bahan_baku" :key="idx">
                                <td>
                                    <input v-if="isEditMode" v-model="row.nama_bahan" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ row.nama_bahan }}</span>
                                </td>
                                <td class="text-center">
                                    <input v-if="isEditMode" v-model.number="row.jumlah" @input="syncBahanRowTotal(row)" type="number" step="any" min="0" class="bgn-input w-full text-center" />
                                    <span v-else>{{ row.jumlah ? row.jumlah : "" }}</span>
                                </td>
                                <td class="text-center">
                                    <input v-if="isEditMode" v-model="row.satuan" type="text" class="bgn-input w-full text-center" />
                                    <span v-else>{{ row.satuan }}</span>
                                </td>
                                <td class="text-right">
                                    <input v-if="isEditMode" v-model.number="row.harga_satuan" @input="syncBahanRowTotal(row)" type="number" min="0" class="bgn-input w-full text-right" />
                                    <span v-else>{{ row.harga_satuan ? formatRupiah(row.harga_satuan) : "" }}</span>
                                </td>
                                <td class="text-right font-semibold">
                                    <input v-if="isEditMode" v-model.number="row.total" type="number" min="0" class="bgn-input w-full text-right font-semibold" />
                                    <span v-else>{{ row.total ? formatRupiah(row.total) : "" }}</span>
                                </td>
                                <td v-if="isEditMode" class="text-center print:hidden">
                                    <button type="button" @click="removeBahanRow(idx)" class="text-rose-600 hover:text-rose-800 cursor-pointer" title="Hapus baris">
                                        <Trash2 class="h-3 w-3 inline" />
                                    </button>
                                </td>
                            </tr>
                            <tr class="font-bold">
                                <td colspan="4" class="text-center">Total Belanja Bahan Baku Pangan</td>
                                <td class="text-right">{{ formatRupiah(totalBahanBakuHarian) }}</td>
                                <td v-if="isEditMode" class="print:hidden"></td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-[12px] mb-1">B. Biaya Operasional</p>
                    <table class="bgn-table w-full text-[11px] mb-6">
                        <thead>
                            <tr>
                                <th class="w-72">Kebutuhan</th>
                                <th class="w-40">Biaya per Hari (Rp)</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in harianForm.biaya_operasional" :key="idx">
                                <td>{{ row.kebutuhan }}</td>
                                <td class="text-right">
                                    <input v-if="isEditMode" v-model.number="row.biaya_per_hari" type="number" min="0" class="bgn-input w-full text-right" />
                                    <span v-else>{{ row.biaya_per_hari ? formatRupiah(row.biaya_per_hari) : "" }}</span>
                                </td>
                                <td>
                                    <input v-if="isEditMode" v-model="row.keterangan" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ row.keterangan }}</span>
                                </td>
                            </tr>
                            <tr class="font-bold">
                                <td class="text-center">Total Biaya Operasional</td>
                                <td class="text-right">{{ formatRupiah(totalOperasionalHarian) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Blok Tanda Tangan Resmi IX.a -->
                    <div class="mt-8 text-[11.5px] break-inside-avoid">
                        <div class="grid grid-cols-2 gap-8 text-center">
                            <div>
                                <p class="invisible">Tanggal</p>
                                <p>Pihak Pertama</p>
                                <p>({{ unitInfo.nama_yayasan || "Nama pihak penerima Bantuan Pemerintah" }})</p>
                                <div class="h-16"></div>
                                <p class="font-semibold">({{ unitInfo.nama_yayasan ? "Ketua / Mewakili" : "Nama Lengkap" }})</p>
                                <p>Ketua/Mewakili</p>
                            </div>
                            <div>
                                <p>
                                    <input v-if="isEditMode" v-model="harianForm.tempat_tanggal" type="text" class="bgn-input text-center w-56" />
                                    <span v-else>{{ harianForm.tempat_tanggal }}</span>
                                </p>
                                <p>Pihak Kedua</p>
                                <p>Pengawas Keuangan SPPG {{ unitInfo.nama_sppg }}</p>
                                <div class="h-16"></div>
                                <p class="font-semibold">
                                    <input v-if="isEditMode" v-model="unitInfo.pengawas_keuangan" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                    <span v-else>({{ unitInfo.pengawas_keuangan || "Nama Lengkap" }})</span>
                                </p>
                            </div>
                        </div>

                        <div class="mt-8 text-center">
                            <p>Mengetahui,</p>
                            <p>Kepala SPPG {{ unitInfo.nama_sppg }}</p>
                            <div class="h-16"></div>
                            <p class="font-semibold">
                                <input v-if="isEditMode" v-model="unitInfo.kepala_sppg" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                <span v-else>({{ unitInfo.kepala_sppg || "Nama Lengkap" }})</span>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 2: LAMPIRAN IX.b LAPORAN 2 (DUA) MINGGUAN                -->
                <!-- ============================================================ -->
                <div
                    v-else-if="activeTab === 'mingguan'"
                    class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-8 sm:p-10 min-w-[780px] max-w-[840px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:max-w-none print:min-w-0"
                >
                    <div v-html="kopHtml" class="mb-4"></div>
                    <h2 class="text-center text-[13px] font-bold uppercase tracking-wide mb-2">
                        Laporan 2 (Dua) Mingguan Penggunaan Dana Program MBG TA 2026
                    </h2>

                    <div class="text-center text-[12px] mb-5 space-y-0.5">
                        <p>
                            Nomor:
                            <input v-if="isEditMode" v-model="mingguanForm.nomor" type="text" class="bgn-input w-48 text-center" />
                            <span v-else>{{ mingguanForm.nomor }}</span>
                        </p>
                        <p>Periode {{ formatDdMmYyyy(mingguanForm.periode_start) }} s/d {{ formatDdMmYyyy(mingguanForm.periode_end) }}</p>
                    </div>

                    <p class="text-[12px] mb-2">Yang bertandatangan di bawah</p>
                    <table class="w-full text-[12px] mb-4 border-collapse">
                        <tbody>
                            <tr>
                                <td class="w-44 py-1 align-top">Nama</td>
                                <td class="w-4 py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">
                                    <input v-if="isEditMode" v-model="mingguanForm.nama_penandatangan" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ mingguanForm.nama_penandatangan }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">Jabatan</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">
                                    <input v-if="isEditMode" v-model="mingguanForm.jabatan_penandatangan" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ mingguanForm.jabatan_penandatangan }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">pihak penerima Bantuan Pemerintah</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">
                                    <input v-if="isEditMode" v-model="mingguanForm.pihak_penerima" type="text" class="bgn-input w-full" />
                                    <span v-else>{{ mingguanForm.pihak_penerima }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">SPPG</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">{{ unitInfo.nama_sppg }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">ID SPPG</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">{{ unitInfo.id_sppg }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">Kecamatan</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">{{ unitInfo.kecamatan }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">Kab/Kota</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">{{ unitInfo.kabupaten }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 align-top">Provinsi</td>
                                <td class="py-1 align-top">:</td>
                                <td class="py-1 border-b border-slate-400">{{ unitInfo.provinsi }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-[12px] mb-2">Dengan ini menyampaikan laporan penggunaan dana sebagai berikut:</p>

                    <div class="pl-4 text-[12px] space-y-3 mb-5">
                        <div>
                            <p class="font-semibold">a. Rincian Keuangan</p>
                            <div class="pl-4 space-y-1.5 mt-1">
                                <p>Dana Pemasukan</p>
                                <div class="flex items-center gap-2">
                                    <span class="w-40">Total</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model.number="mingguanForm.dana_pemasukan" type="number" min="0" class="bgn-input w-48" />
                                    <span v-else>{{ formatRupiah(mingguanForm.dana_pemasukan) }}</span>
                                </div>

                                <p class="pt-2">Realisasi Anggaran</p>
                                <div class="flex items-center gap-2 pl-3">
                                    <span class="w-36">Bahan Baku</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model.number="mingguanForm.bahan_baku" type="number" min="0" class="bgn-input w-48" />
                                    <span v-else>{{ formatRupiah(mingguanForm.bahan_baku) }}</span>
                                </div>
                                <div class="flex items-center gap-2 pl-3">
                                    <span class="w-36">Operasional</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model.number="mingguanForm.operasional" type="number" min="0" class="bgn-input w-48" />
                                    <span v-else>{{ formatRupiah(mingguanForm.operasional) }}</span>
                                </div>
                                <div class="flex items-center gap-2 pl-3 font-semibold">
                                    <span class="w-36">Total</span>
                                    <span>:</span>
                                    <span>{{ formatRupiah(mingguanTotalRealisasi) }}</span>
                                </div>

                                <p class="pt-2">Sisa Anggaran</p>
                                <div class="flex items-center gap-2 font-semibold">
                                    <span class="w-40">Total</span>
                                    <span>:</span>
                                    <span>{{ formatRupiah(mingguanSisaAnggaran) }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2">
                            <p class="font-semibold">b. Keterangan</p>
                            <div class="pl-4 space-y-1.5 mt-1">
                                <p>Dana yang telah digunakan sesuai dengan kebutuhan kegiatan yang telah direncanakan dengan rincian sebagai berikut:</p>
                                <div class="flex items-center gap-2">
                                    <span class="w-52">Bahan Baku</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model="mingguanForm.ket_bahan_baku" type="text" class="bgn-input flex-1" />
                                    <span v-else>{{ mingguanForm.ket_bahan_baku }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="w-52">Operasional</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model="mingguanForm.ket_operasional" type="text" class="bgn-input flex-1" />
                                    <span v-else>{{ mingguanForm.ket_operasional }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="w-52">No. Rekening / Virtual Account</span>
                                    <span>:</span>
                                    <input v-if="isEditMode" v-model="mingguanForm.no_rekening_va" type="text" class="bgn-input flex-1" />
                                    <span v-else>{{ mingguanForm.no_rekening_va || "-" }}</span>
                                </div>

                                <p class="pt-3 leading-relaxed">
                                    Sisa dana sebesar <strong>{{ formatRupiah(mingguanSisaAnggaran) }}</strong> akan dialihkan ke periode selanjutnya.
                                    Pengalihan sisa dana ini bertujuan untuk mendukung kegiatan yang telah direncanakan pada periode selanjutnya.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Blok Tanda Tangan Resmi IX.b -->
                    <div class="mt-10 text-[11.5px] break-inside-avoid">
                        <div class="grid grid-cols-2 gap-8 text-center">
                            <div>
                                <p class="invisible">Tanggal</p>
                                <p>Pihak Pertama</p>
                                <p>({{ mingguanForm.pihak_penerima || "Nama pihak penerima Bantuan Pemerintah" }})</p>
                                <div class="h-16"></div>
                                <p class="font-semibold">({{ mingguanForm.pihak_penerima ? "Ketua / Mewakili" : "Nama Lengkap" }})</p>
                                <p>Ketua/Mewakili</p>
                            </div>
                            <div>
                                <p>
                                    <input v-if="isEditMode" v-model="mingguanForm.tempat_tanggal" type="text" class="bgn-input text-center w-56" />
                                    <span v-else>{{ mingguanForm.tempat_tanggal }}</span>
                                </p>
                                <p>Pihak Kedua</p>
                                <p>Pengawas Keuangan SPPG {{ unitInfo.nama_sppg }}</p>
                                <div class="h-16"></div>
                                <p class="font-semibold">
                                    <input v-if="isEditMode" v-model="unitInfo.pengawas_keuangan" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                    <span v-else>({{ unitInfo.pengawas_keuangan || "Nama Lengkap" }})</span>
                                </p>
                            </div>
                        </div>

                        <div class="mt-8 text-center">
                            <p>Mengetahui,</p>
                            <p>Kepala SPPG {{ unitInfo.nama_sppg }}</p>
                            <div class="h-16"></div>
                            <p class="font-semibold">
                                <input v-if="isEditMode" v-model="unitInfo.kepala_sppg" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                <span v-else>({{ unitInfo.kepala_sppg || "Nama Lengkap" }})</span>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 3: LAMPIRAN IX.c LAPORAN BULANAN (A, B, C)               -->
                <!-- ============================================================ -->
                <div v-else-if="activeTab === 'bulanan'" class="space-y-6 print:space-y-0">
                    <!-- A. Laporan Bulanan (Summary) -->
                    <div
                        v-if="bulananSection === 'semua' || bulananSection === 'summary'"
                        class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-8 sm:p-10 min-w-[780px] max-w-[840px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:max-w-none print:min-w-0"
                    >
                        <div v-html="kopHtml" class="mb-4"></div>
                        <h2 class="text-center text-[13px] font-bold uppercase tracking-wide mb-2">
                            Laporan Bulanan Penggunaan Dana Program MBG TA 2026
                        </h2>
                        <div class="text-center text-[12px] mb-4 space-y-0.5">
                            <p>
                                Nomor:
                                <input v-if="isEditMode" v-model="bulananForm.nomor" type="text" class="bgn-input w-48 text-center" />
                                <span v-else>{{ bulananForm.nomor }}</span>
                            </p>
                            <p>Periode Bulan {{ bulananForm.bulan_label }}</p>
                        </div>

                        <p class="text-[12px] font-semibold mb-1">A. Laporan Bulanan (<em>Summary</em>)</p>
                        <p class="text-[12px] mb-2">Yang bertandatangan di bawah</p>

                        <table class="w-full text-[12px] mb-4 border-collapse">
                            <tbody>
                                <tr>
                                    <td class="w-44 py-1 align-top">Nama</td>
                                    <td class="w-4 py-1 align-top">:</td>
                                    <td class="py-1 border-b border-slate-400">
                                        <input v-if="isEditMode" v-model="bulananForm.nama_penandatangan" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.nama_penandatangan }}</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-1 align-top">Jabatan</td>
                                    <td class="py-1 align-top">:</td>
                                    <td class="py-1 border-b border-slate-400">
                                        <input v-if="isEditMode" v-model="bulananForm.jabatan_penandatangan" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.jabatan_penandatangan }}</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-1 align-top">pihak penerima Bantuan Pemerintah</td>
                                    <td class="py-1 align-top">:</td>
                                    <td class="py-1 border-b border-slate-400">
                                        <input v-if="isEditMode" v-model="bulananForm.pihak_penerima" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.pihak_penerima }}</span>
                                    </td>
                                </tr>
                                <tr><td class="py-1">SPPG</td><td class="py-1">:</td><td class="py-1 border-b border-slate-400">{{ unitInfo.nama_sppg }}</td></tr>
                                <tr><td class="py-1">ID SPPG</td><td class="py-1">:</td><td class="py-1 border-b border-slate-400">{{ unitInfo.id_sppg }}</td></tr>
                                <tr><td class="py-1">Kecamatan</td><td class="py-1">:</td><td class="py-1 border-b border-slate-400">{{ unitInfo.kecamatan }}</td></tr>
                                <tr><td class="py-1">Kab/Kota</td><td class="py-1">:</td><td class="py-1 border-b border-slate-400">{{ unitInfo.kabupaten }}</td></tr>
                                <tr><td class="py-1">Provinsi</td><td class="py-1">:</td><td class="py-1 border-b border-slate-400">{{ unitInfo.provinsi }}</td></tr>
                            </tbody>
                        </table>

                        <p class="text-[12px] mb-2">Dengan ini menyampaikan laporan penggunaan dana sebagai berikut:</p>

                        <table class="bgn-table-plain w-full text-[11.5px] mb-4">
                            <thead>
                                <tr>
                                    <th class="w-10">No</th>
                                    <th class="w-60">Uraian</th>
                                    <th class="w-44">Jumlah</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-center">I</td>
                                    <td>Rincian Keuangan Dana Pemasukan</td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="bulananForm.dana_pemasukan" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ formatRupiah(bulananForm.dana_pemasukan) }}</span>
                                    </td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>Realisasi Anggaran</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>Bahan Baku</td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="bulananForm.bahan_baku" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ formatRupiah(bulananForm.bahan_baku) }}</span>
                                    </td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>Operasional</td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="bulananForm.operasional" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ formatRupiah(bulananForm.operasional) }}</span>
                                    </td>
                                    <td></td>
                                </tr>
                                <tr class="font-bold">
                                    <td></td>
                                    <td>Total</td>
                                    <td class="text-right">{{ formatRupiah(bulananTotalRealisasi) }}</td>
                                    <td></td>
                                </tr>
                                <tr class="font-bold">
                                    <td></td>
                                    <td>Sisa anggaran Total</td>
                                    <td class="text-right">{{ formatRupiah(bulananSisaAnggaran) }}</td>
                                    <td></td>
                                </tr>
                            </tbody>
                        </table>

                        <table class="bgn-table-plain w-full text-[11.5px] mb-4">
                            <thead>
                                <tr>
                                    <th class="w-10">No</th>
                                    <th class="w-60">Uraian</th>
                                    <th class="w-44">Jumlah</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-center">II</td>
                                    <td>Keterangan</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td colspan="3">Dana yang telah digunakan sesuai dengan kebutuhan kegiatan yang telah direncanakan dengan rincian sebagai berikut:</td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>Bahan Baku</td>
                                    <td class="text-right">{{ formatRupiah(bulananForm.bahan_baku) }}</td>
                                    <td>
                                        <input v-if="isEditMode" v-model="bulananForm.ket_bahan_baku" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.ket_bahan_baku }}</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>Operasional</td>
                                    <td class="text-right">{{ formatRupiah(bulananForm.operasional) }}</td>
                                    <td>
                                        <input v-if="isEditMode" v-model="bulananForm.ket_operasional" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.ket_operasional }}</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td>No. Rekening / <em>Virtual Account</em></td>
                                    <td colspan="2">
                                        <input v-if="isEditMode" v-model="bulananForm.no_rekening_va" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ bulananForm.no_rekening_va || "-" }}</span>
                                    </td>
                                </tr>
                                <tr class="font-bold">
                                    <td></td>
                                    <td>Sisa dana sebesar Rp</td>
                                    <td class="text-right">{{ formatRupiah(bulananSisaAnggaran) }}</td>
                                    <td></td>
                                </tr>
                            </tbody>
                        </table>

                        <p class="text-[11.5px] leading-relaxed mb-6">
                            Pengalihan sisa dana ini bertujuan untuk mendukung kegiatan yang telah direncanakan pada periode selanjutnya.
                        </p>

                        <div class="mt-8 text-[11.5px] break-inside-avoid">
                            <div class="grid grid-cols-2 gap-8 text-center">
                                <div>
                                    <p class="invisible">Tanggal</p>
                                    <p>Pihak Pertama</p>
                                    <p>({{ bulananForm.pihak_penerima || "Nama pihak penerima Bantuan Pemerintah" }})</p>
                                    <div class="h-16"></div>
                                    <p class="font-semibold">({{ bulananForm.pihak_penerima ? "Ketua / Mewakili" : "Nama Lengkap" }})</p>
                                    <p>Ketua/Mewakili</p>
                                </div>
                                <div>
                                    <p>
                                        <input v-if="isEditMode" v-model="bulananForm.tempat_tanggal" type="text" class="bgn-input text-center w-56" />
                                        <span v-else>{{ bulananForm.tempat_tanggal }}</span>
                                    </p>
                                    <p>Pihak Kedua</p>
                                    <p>Pengawas Keuangan SPPG {{ unitInfo.nama_sppg }}</p>
                                    <div class="h-16"></div>
                                    <p class="font-semibold">
                                        <input v-if="isEditMode" v-model="unitInfo.pengawas_keuangan" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                        <span v-else>({{ unitInfo.pengawas_keuangan || "Nama Lengkap" }})</span>
                                    </p>
                                </div>
                            </div>
                            <div class="mt-8 text-center">
                                <p>Mengetahui,</p>
                                <p>Kepala SPPG {{ unitInfo.nama_sppg }}</p>
                                <div class="h-16"></div>
                                <p class="font-semibold">
                                    <input v-if="isEditMode" v-model="unitInfo.kepala_sppg" type="text" placeholder="(Nama Lengkap)" class="bgn-input text-center w-56" />
                                    <span v-else>({{ unitInfo.kepala_sppg || "Nama Lengkap" }})</span>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- B. Laporan Bulanan (Anggaran) -->
                    <div
                        v-if="bulananSection === 'semua' || bulananSection === 'anggaran'"
                        class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-8 sm:p-10 min-w-[780px] max-w-[840px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:max-w-none print:min-w-0 print:break-before-page"
                    >
                        <div v-html="kopHtml" class="mb-4"></div>
                        <div class="flex items-center justify-between mb-2">
                            <div>
                                <p class="text-[12px] font-semibold">B. Laporan Bulanan (Anggaran)</p>
                                <p class="text-[12px]">
                                    Nomor :
                                    <input v-if="isEditMode" v-model="bulananForm.nomor_anggaran" type="text" class="bgn-input w-48" />
                                    <span v-else>{{ bulananForm.nomor_anggaran }}</span>
                                </p>
                                <p class="text-[12px]">Periode Bulan {{ bulananForm.bulan_label }}</p>
                            </div>
                            <button
                                v-if="isEditMode"
                                type="button"
                                @click="addAnggaranRow"
                                class="print:hidden inline-flex items-center gap-1 px-2.5 py-1 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[11px] font-bold hover:bg-sky-100 cursor-pointer"
                            >
                                <Plus class="h-3.5 w-3.5" /> Tambah Baris
                            </button>
                        </div>

                        <table class="bgn-table w-full text-[11px] mb-2">
                            <thead>
                                <tr>
                                    <th class="w-10">No</th>
                                    <th class="w-24">Tanggal</th>
                                    <th>Perihal</th>
                                    <th class="w-28">Dana Masuk</th>
                                    <th class="w-28">Dana Keluar</th>
                                    <th class="w-28">Saldo</th>
                                    <th class="w-36">Keterangan</th>
                                    <th v-if="isEditMode" class="w-8 print:hidden"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, idx) in bulananForm.anggaran_rows" :key="idx">
                                    <td class="text-center">{{ idx + 1 }}</td>
                                    <td class="text-center">
                                        <input v-if="isEditMode" v-model="row.tanggal" type="text" class="bgn-input w-full text-center" />
                                        <span v-else>{{ formatDdMmYyyy(row.tanggal) }}</span>
                                    </td>
                                    <td>
                                        <input v-if="isEditMode" v-model="row.perihal" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ row.perihal }}</span>
                                    </td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="row.dana_masuk" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ row.dana_masuk ? formatRupiah(row.dana_masuk) : "" }}</span>
                                    </td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="row.dana_keluar" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ row.dana_keluar ? formatRupiah(row.dana_keluar) : "" }}</span>
                                    </td>
                                    <td class="text-right font-semibold">
                                        <input v-if="isEditMode" v-model.number="row.saldo" type="number" class="bgn-input w-full text-right font-semibold" />
                                        <span v-else>{{ formatRupiah(row.saldo) }}</span>
                                    </td>
                                    <td>
                                        <input v-if="isEditMode" v-model="row.keterangan" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ row.keterangan }}</span>
                                    </td>
                                    <td v-if="isEditMode" class="text-center print:hidden">
                                        <button type="button" @click="removeAnggaranRow(idx)" class="text-rose-600 hover:text-rose-800 cursor-pointer">
                                            <Trash2 class="h-3 w-3 inline" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-[11px]">*dibuat dari tanggal awal sampai dengan akhir bulan</p>
                    </div>

                    <!-- C. Laporan Bulanan (Penerima Manfaat) -->
                    <div
                        v-if="bulananSection === 'semua' || bulananSection === 'pm'"
                        class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-6 sm:p-8 min-w-[1040px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:min-w-0 print:break-before-page"
                    >
                        <div v-html="kopHtml" class="mb-4"></div>
                        <div class="flex items-center justify-between mb-2">
                            <div>
                                <p class="text-[12px] font-semibold">C. Laporan Bulanan (Penerima Manfaat)</p>
                                <p class="text-[12px]">Bulan: {{ bulananForm.bulan_label }}</p>
                            </div>
                            <button
                                v-if="isEditMode"
                                type="button"
                                @click="addPmRow"
                                class="print:hidden inline-flex items-center gap-1 px-2.5 py-1 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[11px] font-bold hover:bg-sky-100 cursor-pointer"
                            >
                                <Plus class="h-3.5 w-3.5" /> Tambah Baris
                            </button>
                        </div>

                        <table class="bgn-table w-full text-[10px]">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="w-7">No</th>
                                    <th rowspan="2" class="w-16">Hari</th>
                                    <th rowspan="2" class="w-20">Tanggal</th>
                                    <th rowspan="2" class="w-24">Ket</th>
                                    <th colspan="9">Peserta Didik</th>
                                    <th colspan="3">Non Peserta Didik</th>
                                    <th rowspan="2" class="w-14">Total</th>
                                    <th v-if="isEditMode" rowspan="2" class="w-7 print:hidden"></th>
                                </tr>
                                <tr>
                                    <th>PAUD/TK/RA/TKLB</th>
                                    <th>SD/MI/SD SLB Kls 1-3</th>
                                    <th>SD/MI/SD SLB Kls 4-6</th>
                                    <th>SMP/MTs/SLB/Pesantren Kls 1-3</th>
                                    <th>SMA/MA/SMK/SLB/Pesantren Kls 4-6</th>
                                    <th>ATS Usia &lt; 9 th</th>
                                    <th>ATS Usia 9-18 Th</th>
                                    <th>Pendidik</th>
                                    <th>Tenaga Kependidikan</th>
                                    <th>Ibu Hamil</th>
                                    <th>Ibu Menyusui</th>
                                    <th>Balita (Non PAUD/6-59 bln)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, idx) in bulananForm.pm_rows" :key="idx">
                                    <td class="text-center">{{ idx + 1 }}</td>
                                    <td>
                                        <input v-if="isEditMode" v-model="row.hari" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ row.hari }}</span>
                                    </td>
                                    <td class="text-center">
                                        <input v-if="isEditMode" v-model="row.tanggal" type="text" class="bgn-input w-full text-center" />
                                        <span v-else>{{ row.tanggal }}</span>
                                    </td>
                                    <td>
                                        <input v-if="isEditMode" v-model="row.ket" type="text" class="bgn-input w-full" />
                                        <span v-else>{{ row.ket }}</span>
                                    </td>
                                    <td v-for="k in pmCategoryKeys" :key="k" class="text-center">
                                        <input v-if="isEditMode" v-model.number="row[k]" type="number" min="0" class="bgn-input w-full text-center" />
                                        <span v-else>{{ formatNumber(row[k]) }}</span>
                                    </td>
                                    <td class="text-center font-bold">{{ formatNumber(computePmRowTotal(row)) }}</td>
                                    <td v-if="isEditMode" class="text-center print:hidden">
                                        <button type="button" @click="removePmRow(idx)" class="text-rose-600 hover:text-rose-800 cursor-pointer">
                                            <Trash2 class="h-3 w-3 inline" />
                                        </button>
                                    </td>
                                </tr>
                                <tr class="font-bold">
                                    <td colspan="4" class="text-center">Total</td>
                                    <td v-for="k in pmCategoryKeys" :key="k" class="text-center">{{ formatNumber(bulananPmGrandTotal[k]) }}</td>
                                    <td class="text-center">{{ formatNumber(bulananPmGrandTotal.total) }}</td>
                                    <td v-if="isEditMode" class="print:hidden"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 4: LAMPIRAN X.a REKAPITULASI PERHITUNGAN PORSI MBG       -->
                <!-- ============================================================ -->
                <div
                    v-else-if="activeTab === 'rekap_porsi'"
                    class="bgn-paper mx-auto bg-white border border-slate-300 shadow-sm p-6 sm:p-8 min-w-[920px] max-w-[1040px] text-slate-900 print:border-0 print:shadow-none print:p-0 print:max-w-none print:min-w-0 space-y-6"
                >
                    <div v-html="kopHtml" class="mb-2"></div>
                    <h2 class="text-center text-[13px] font-bold uppercase tracking-wide mb-3">
                        Rekapitulasi Perhitungan Porsi MBG di SPPG
                    </h2>

                    <div v-for="(blockDays, bIdx) in rekapPorsiBlocks" :key="bIdx" class="break-inside-avoid">
                        <table class="bgn-table-plain w-full text-[10.5px]">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="w-8">No</th>
                                    <th rowspan="2" class="w-40">KEBUTUHAN</th>
                                    <th rowspan="2" class="w-24">ANGGARAN</th>
                                    <th v-for="d in blockDays" :key="d.date" colspan="2" class="text-center">
                                        {{ d.label }}
                                    </th>
                                    <th rowspan="2" class="w-24">TOTAL</th>
                                </tr>
                                <tr>
                                    <template v-for="d in blockDays" :key="'sub-' + d.date">
                                        <th class="w-16 text-center">JUMLAH PORSI</th>
                                        <th class="w-24 text-center">BIAYA PER HARI</th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in rekapPorsiForm.rows" :key="row.no">
                                    <td class="text-center">{{ row.no }}</td>
                                    <td>{{ row.kebutuhan }}</td>
                                    <td class="text-right">
                                        <input v-if="isEditMode" v-model.number="row.anggaran" type="number" min="0" class="bgn-input w-full text-right" />
                                        <span v-else>{{ formatRupiah(row.anggaran) }}</span>
                                    </td>
                                    <template v-for="d in blockDays" :key="'cell-' + row.no + '-' + d.date">
                                        <td class="text-center">
                                            <input
                                                v-if="isEditMode && row.per_date[d.date]"
                                                v-model.number="row.per_date[d.date].porsi"
                                                type="number"
                                                min="0"
                                                class="bgn-input w-full text-center"
                                            />
                                            <span v-else>{{ formatNumber(row.per_date?.[d.date]?.porsi) }}</span>
                                        </td>
                                        <td class="text-right">
                                            <input
                                                v-if="isEditMode && row.per_date[d.date]"
                                                v-model.number="row.per_date[d.date].biaya"
                                                type="number"
                                                min="0"
                                                class="bgn-input w-full text-right"
                                            />
                                            <span v-else>{{ row.per_date?.[d.date]?.biaya ? formatRupiah(row.per_date[d.date].biaya) : "" }}</span>
                                        </td>
                                    </template>
                                    <td class="text-right font-bold">
                                        {{ formatRupiah(getBlockRowTotal(row, blockDays)) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.bgn-paper {
    font-family: "Times New Roman", Times, Georgia, serif;
}

.bgn-table,
.bgn-table-plain {
    border-collapse: collapse;
}

.bgn-table th,
.bgn-table td,
.bgn-table-plain th,
.bgn-table-plain td {
    border: 1px solid #334155;
    padding: 4px 6px;
}

.bgn-table thead th {
    background-color: #bfe2f7;
    color: #0f172a;
    font-weight: 700;
    text-align: center;
}

.bgn-table-plain thead th {
    background-color: #ffffff;
    color: #0f172a;
    font-weight: 700;
    text-align: center;
}

.bgn-input {
    border: 1px dashed #94a3b8;
    border-radius: 3px;
    padding: 1px 4px;
    font-family: inherit;
    font-size: inherit;
    background: #f8fafc;
}

.bgn-input:focus {
    outline: none;
    border-color: #0284c7;
    background: #ffffff;
}

@media print {
    .bgn-table thead th {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
        background-color: #bfe2f7 !important;
    }
}
</style>
