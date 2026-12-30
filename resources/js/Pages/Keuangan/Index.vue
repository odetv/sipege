<script setup>
import { ref, computed, watch } from "vue";
import { Deferred, Head } from "@inertiajs/vue3";
import {
    Calculator,
    ShoppingCart,
    CreditCard,
    BookOpen,
    Landmark,
    Banknote,
    ShoppingBag,
    Fuel,
    Building2,
    FileCheck2,
    FileText,
    FileSignature,
    BookMarked,
} from "lucide-vue-next";
import AppLayout from "@/Layouts/AppLayout.vue";
import KeuanganSkeleton from "@/Components/Skeletons/KeuanganSkeleton.vue";

// Partials
import KeuanganPenyesuaianTab from "@/Pages/Keuangan/Partials/KeuanganPenyesuaianTab.vue";
import KeuanganRabTab from "@/Pages/Keuangan/Partials/KeuanganRabTab.vue";
import KeuanganAnggaranTab from "@/Pages/Keuangan/Partials/KeuanganAnggaranTab.vue";
import KeuanganDaftarPoTab from "@/Pages/Keuangan/Partials/KeuanganDaftarPoTab.vue";
import KeuanganTransaksiTab from "@/Pages/Keuangan/Partials/KeuanganTransaksiTab.vue";
import KeuanganBukuBantuTransaksiTab from "@/Pages/Keuangan/Partials/KeuanganBukuBantuTransaksiTab.vue";
import KeuanganBkuTab from "@/Pages/Keuangan/Partials/KeuanganBkuTab.vue";
import KeuanganBpBankTab from "@/Pages/Keuangan/Partials/KeuanganBpBankTab.vue";
import KeuanganBpPettyCashTab from "@/Pages/Keuangan/Partials/KeuanganBpPettyCashTab.vue";
import KeuanganBpBahanBakuTab from "@/Pages/Keuangan/Partials/KeuanganBpBahanBakuTab.vue";
import KeuanganBpOperasionalTab from "@/Pages/Keuangan/Partials/KeuanganBpOperasionalTab.vue";
import KeuanganBpFasilitasTab from "@/Pages/Keuangan/Partials/KeuanganBpFasilitasTab.vue";
import KeuanganLpaTab from "@/Pages/Keuangan/Partials/KeuanganLpaTab.vue";
import KeuanganSptjTab from "@/Pages/Keuangan/Partials/KeuanganSptjTab.vue";
import KeuanganBapsdTab from "@/Pages/Keuangan/Partials/KeuanganBapsdTab.vue";
import KeuanganStokTab from "@/Pages/Keuangan/Partials/KeuanganStokTab.vue";
import KeuanganLaporanHarianTab from "@/Pages/Keuangan/Partials/KeuanganLaporanHarianTab.vue";
import KeuanganLaporanPeriodikTab from "@/Pages/Keuangan/Partials/KeuanganLaporanPeriodikTab.vue";
import KeuanganSurveiHargaTab from "@/Pages/Keuangan/Partials/KeuanganSurveiHargaTab.vue";

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    activeTab: {
        type: String,
        default: "anggaran",
    },
    periodes: {
        type: Array,
        default: () => [],
    },
    verifikasiPoList: {
        type: Array,
        default: () => [],
    },
    poList: {
        type: Array,
        default: () => [],
    },
    availableWorkOrders: {
        type: Array,
        default: () => [],
    },
    workOrdersList: {
        type: Array,
        default: () => [],
    },
    suppliers: {
        type: Array,
        default: () => [],
    },
    surveiHargaList: {
        type: Array,
        default: () => [],
    },
    defaultSurveiItems: {
        type: Array,
        default: () => [],
    },
    transaksiList: {
        type: Array,
        default: () => [],
    },
    saldoAwal: {
        type: Object,
        default: null,
    },
    penyesuaianList: {
        type: Array,
        default: () => [],
    },
    rabList: {
        type: Array,
        default: () => [],
    },
    selectedYear: {
        type: Number,
        default: () => new Date().getFullYear(),
    },
    pejabatSppg: {
        type: Object,
        default: () => ({
            kepala_sppg: "",
            pengawas_keuangan: "",
            pengawas_gizi: "",
        }),
    },
    rekeningUtama: {
        type: Object,
        default: null,
    },
    kopDokumen: {
        type: Object,
        default: null,
    },
    autoOperasional: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
        }),
    },
    summary: {
        type: Object,
        default: () => ({
            total_kelompok: 0,
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
            cost_porsi_kecil: 8000,
            cost_porsi_besar: 10000,
            estimasi_harian_pk: 0,
            estimasi_harian_pb: 0,
            estimasi_harian_total: 0,
            estimasi_bulanan_total: 0,
        }),
    },
});

const normalizeTab = (tab) => {
    if (tab === "rab" || tab === "perencanaan" || tab === "rab-anggaran" || tab === "rencana-anggaran-biaya") return "rab";
    if (tab === "penyesuaian" || tab === "penyesuaian-kas" || tab === "penyesuaian-keuangan" || tab === "saldo-awal") return "penyesuaian";
    if (tab === "persetujuan" || tab === "persetujuan-transaksi" || tab === "verifikasi" || tab === "verifikasi-po" || tab === "verifikasi_po") return "transaksi";
    if (tab === "transaksi" || tab === "pencatatan-transaksi" || tab === "arus_kas") return "transaksi";
    if (tab === "daftar-po" || tab === "daftar_po") return "daftar_po";
    if (tab === "ringkasan" || tab === "anggaran") return "anggaran";
    if (tab === "bku") return "bku";
    if (tab === "bp-bank" || tab === "bp_bank" || tab === "bp-bbank") return "bp_bank";
    if (tab === "bp-petty-cash" || tab === "bp_petty_cash") return "bp_petty_cash";
    if (tab === "bp-bahan-baku" || tab === "bp_bahan_baku" || tab === "bahan-baku") return "bp_bahan_baku";
    if (tab === "bp-operasional" || tab === "bp_operasional" || tab === "operasional") return "bp_operasional";
    if (tab === "bp-fasilitas" || tab === "bp_fasilitas" || tab === "insentif-fasilitas" || tab === "fasilitas") return "bp_fasilitas";
    if (tab === "lpa") return "lpa";
    if (tab === "sptj") return "sptj";
    if (tab === "bapsd") return "bapsd";
    if (tab === "stok") return "stok";
    if (tab === "laporan-harian" || tab === "laporan_harian") return "laporan_harian";
    if (tab === "laporan-periodik" || tab === "laporan_periodik") return "laporan_periodik";
    if (tab === "survei-harga-pasar" || tab === "survei-harga" || tab === "survei_harga" || tab === "survei") return "survei_harga";
    return tab || "transaksi";
};

const activeTab = ref(normalizeTab(props.activeTab));

watch(
    () => props.activeTab,
    (val) => {
        if (val) activeTab.value = normalizeTab(val);
    },
);

// 1. BKU (Buku Kas Umum) - Diderivasi dari transaksi berstatus Disetujui + Saldo Awal
const realBkuList = computed(() => {
    const awal = Number(props.saldoAwal?.nominal || 0);
    const approved = (props.transaksiList || [])
        .filter((t) => t.status === "Disetujui")
        .slice()
        .sort((a, b) => String(a.tanggal || "").localeCompare(String(b.tanggal || "")));

    let running = awal;
    return approved.map((t, idx) => {
        const isMasuk = t.arus === "Masuk";
        const nominal = Number(t.nominal || 0);
        const debit = isMasuk ? nominal : 0;
        const kredit = !isMasuk ? nominal : 0;
        running = running + debit - kredit;
        return {
            no_bukti: t.nomor_transaksi || `TRX-${idx + 1}`,
            tanggal: t.tanggal,
            uraian: t.nama_transaksi || t.kategori || "Transaksi Keuangan",
            debit,
            kredit,
            saldo: running,
        };
    });
});

// 2. BP Bank - Transaksi non-tunai/bank berstatus Disetujui
const realBpBankList = computed(() => {
    const awal = Number(props.saldoAwal?.nominal || 0);
    const bankTx = (props.transaksiList || [])
        .filter((t) => {
            if (t.status !== "Disetujui") return false;
            const m = String(t.metode_bayar || "").toLowerCase();
            return !m.includes("tunai") && !m.includes("petty") && !m.includes("kas kecil");
        })
        .slice()
        .sort((a, b) => String(a.tanggal || "").localeCompare(String(b.tanggal || "")));

    let running = awal;
    return bankTx.map((t, idx) => {
        const isMasuk = t.arus === "Masuk";
        const nominal = Number(t.nominal || 0);
        const penerimaan = isMasuk ? nominal : 0;
        const pengeluaran = !isMasuk ? nominal : 0;
        running = running + penerimaan - pengeluaran;
        return {
            no_ref: t.nomor_transaksi || `BANK-${idx + 1}`,
            tanggal: t.tanggal,
            uraian: t.nama_transaksi || t.kategori || "Mutasi Bank",
            penerimaan,
            pengeluaran,
            saldo: running,
        };
    });
});

// 3. BP Petty Cash - Transaksi tunai/kas kecil berstatus Disetujui
const realBpPettyCashList = computed(() => {
    const cashTx = (props.transaksiList || [])
        .filter((t) => {
            if (t.status !== "Disetujui") return false;
            const m = String(t.metode_bayar || "").toLowerCase();
            return m.includes("tunai") || m.includes("petty") || m.includes("kas kecil");
        })
        .slice()
        .sort((a, b) => String(a.tanggal || "").localeCompare(String(b.tanggal || "")));

    let running = 0;
    return cashTx.map((t, idx) => {
        const isMasuk = t.arus === "Masuk";
        const nominal = Number(t.nominal || 0);
        const masuk = isMasuk ? nominal : 0;
        const keluar = !isMasuk ? nominal : 0;
        running = running + masuk - keluar;
        return {
            no_voucher: t.nomor_transaksi || `PC-${idx + 1}`,
            tanggal: t.tanggal,
            uraian: t.nama_transaksi || t.kategori || "Belanja Tunai",
            masuk,
            keluar,
            sisa: running,
        };
    });
});

// 4. BP BAHAN BAKU (70%) - Filter riil dari Transaksi Disetujui
const realBahanBakuList = computed(() => {
    return (props.transaksiList || []).filter(
        (t) =>
            (t.kategori === "Bahan Baku" || t.kategori === "Bahan Baku Pangan") &&
            t.status === "Disetujui" &&
            (t.arus === "Keluar" || !t.arus)
    );
});

// 5. BP OPERASIONAL (20%) - Filter riil dari Transaksi Disetujui
const realOperasionalList = computed(() => {
    return (props.transaksiList || []).filter(
        (t) =>
            (t.kategori === "Operasional" || t.kategori === "Biaya Operasional") &&
            t.status === "Disetujui" &&
            (t.arus === "Keluar" || !t.arus)
    );
});

// 6. BP FASILITAS (10%) - Filter riil dari Transaksi Disetujui
const realFasilitasList = computed(() => {
    return (props.transaksiList || []).filter(
        (t) =>
            (t.kategori === "Insentif Fasilitas" ||
                t.kategori === "Fasilitas" ||
                t.kategori === "Fasilitas & Sarpras") &&
            t.status === "Disetujui" &&
            (t.arus === "Keluar" || !t.arus)
    );
});

// 7. BAPSD - Diderivasi dari PO yang telah diverifikasi/disetujui
const realBapsdList = computed(() => {
    return (props.poList || [])
        .filter((po) => ["Disetujui", "Lunas", "Selesai", "Terverifikasi"].includes(po.status_po))
        .map((po) => ({
            no_bap: po.id || `BAPSD-${po.db_id || ""}`,
            tanggal: po.tanggal,
            rekanan: po.vendor || "-",
            komoditas: po.items_count ? `${po.items_count} jenis bahan pangan (${po.menu || "PO"})` : (po.menu || "-"),
            nominal: Number(po.total_nominal || 0),
            status: po.status_bayar || po.status_po || "Terverifikasi",
        }));
});

const posAlokasi = [
    {
        nama: "Bahan Baku Pangan (70%)",
        persen: 70,
        warna: "bg-emerald-500",
        desc: "Beras, lauk pauk segar, sayur, buah, bumbu makanan bergizi",
    },
    {
        nama: "Biaya Operasional (20%)",
        persen: 20,
        warna: "bg-amber-500",
        desc: "Insentif juru masak, bahan bakar, gas LPG, distribusi ke sekolah",
    },
    {
        nama: "Fasilitas & Sarpras (10%)",
        persen: 10,
        warna: "bg-indigo-500",
        desc: "Sewa dapur, wadah ompreng food grade, alat masak, sanitasi",
    },
];

function formatRupiah(num) {
    if (!num) return "Rp 0";
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(num);
}

function formatTanggalIndo(tgl) {
    if (!tgl) return "-";
    try {
        const d = new Date(tgl);
        return d.toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
    } catch {
        return tgl;
    }
}

const pageTitle = computed(() => {
    switch (activeTab.value) {
        case "rab":
            return "Perencanaan - SIPEGE";
        case "penyesuaian":
            return "Penyesuaian Kas - SIPEGE";
        case "anggaran":
            return "Anggaran - SIPEGE";
        case "verifikasi_po":
        case "verifikasi":
            return "Persetujuan Transaksi - SIPEGE";
        case "daftar_po":
            return "Daftar PO - SIPEGE";
        case "survei_harga":
            return "Survei Harga Pasar - SIPEGE";
        case "transaksi":
            return "Pencatatan Transaksi - SIPEGE";
        case "buku-bantu-bahan-baku":
            return "Buku Bantu Bahan Baku - SIPEGE";
        case "buku-bantu-operasional":
            return "Buku Bantu Operasional - SIPEGE";
        case "buku-bantu-gaji-pengawas-gizi":
            return "Buku Bantu Gaji Pengawas Gizi - SIPEGE";
        case "buku-bantu-gaji-pengawas-keuangan":
            return "Buku Bantu Gaji Pengawas Keuangan - SIPEGE";
        case "buku-bantu-insentif-fasilitas":
            return "Buku Bantu Insentif Fasilitas - SIPEGE";
        case "buku-bantu-dana-bantuan-pemerintah":
            return "Buku Bantu Dana Bantuan Pemerintah - SIPEGE";
        case "buku-bantu-petty-cash":
            return "Buku Bantu Petty Cash - SIPEGE";
        case "buku-bantu-neraca-besar":
            return "Buku Bantu Neraca Besar - SIPEGE";
        case "bku":
            return "BKU - SIPEGE";
        case "bp_bank":
            return "BP Bank - SIPEGE";
        case "bp_petty_cash":
            return "BP Petty Cash - SIPEGE";
        case "bp_bahan_baku":
            return "BP Bahan Baku - SIPEGE";
        case "bp_operasional":
            return "BP Operasional - SIPEGE";
        case "bp_fasilitas":
            return "BP Fasilitas - SIPEGE";
        case "lpa":
            return "LPA - SIPEGE";
        case "sptj":
            return "SPTJ - SIPEGE";
        case "bapsd":
            return "BAPSD - SIPEGE";
        case "stok":
            return "Stok - SIPEGE";
        case "laporan_harian":
            return "Harian - SIPEGE";
        case "laporan_periodik":
            return "Periodik - SIPEGE";
        default:
            return "Keuangan - SIPEGE";
    }
});

const tabHeaderMeta = computed(() => {
    const tab = props.activeTab;
    if (tab && tab.startsWith("buku-bantu-")) {
        const label = pageTitle.value.replace(" - SIPEGE", "");
        return {
            title: label,
            subtitle: "Rincian mutasi, arus kas, dan rekonsiliasi transaksi per pos anggaran SPPG.",
            icon: BookMarked,
        };
    }
    switch (tab) {
        case "anggaran":
            return {
                title: "Anggaran & Biaya Per Porsi",
                subtitle: "Ringkasan estimasi belanja harian dan alokasi pagu anggaran per kelompok sasaran.",
                icon: Calculator,
            };
        case "daftar_po":
            return {
                title: "Daftar Purchase Order (PO)",
                subtitle: "Monitoring pengajuan, status verifikasi, dan rekapitulasi Purchase Order bahan pangan.",
                icon: ShoppingCart,
            };
        case "transaksi":
            return {
                title: "Transaksi Keuangan",
                subtitle: "Pencatatan seluruh mutasi kas masuk, pengeluaran belanja, dan pembayaran tagihan SPPG.",
                icon: CreditCard,
            };
        case "bku":
            return {
                title: "Buku Kas Umum (BKU) SPPG",
                subtitle: "Pembukuan kas induk mencatat seluruh mutasi debit, kredit, dan saldo kumulatif dari transaksi disetujui.",
                icon: BookOpen,
            };
        case "bp_bank":
            return {
                title: "Buku Pembantu (BP) Bank Unit SPPG",
                subtitle: "Pencatatan mutasi rekening bank/transfer unit SPPG BGN dari transaksi disetujui.",
                icon: Landmark,
            };
        case "bp_petty_cash":
            return {
                title: "Buku Pembantu (BP) Petty Cash / Kas Kecil Dapur",
                subtitle: "Pengeluaran operasional tunai dapur SPPG harian dari transaksi disetujui.",
                icon: Banknote,
            };
        case "bp_bahan_baku":
            return {
                title: "Buku Pembantu (BP) Bahan Baku",
                subtitle: "Realisasi pengeluaran pengadaan bahan baku pangan dari transaksi yang telah disetujui.",
                icon: ShoppingBag,
            };
        case "bp_operasional":
            return {
                title: "Buku Pembantu (BP) Operasional",
                subtitle: "Realisasi pengeluaran biaya operasional dapur dan distribusi dari transaksi disetujui.",
                icon: Fuel,
            };
        case "bp_fasilitas":
            return {
                title: "Buku Pembantu (BP) Fasilitas",
                subtitle: "Realisasi pengeluaran sarana, prasarana, dan insentif fasilitas dari transaksi disetujui.",
                icon: Building2,
            };
        case "lpa":
            return {
                title: "Laporan Pertanggungjawaban Anggaran (LPA)",
                subtitle: "Ikhtisar pertanggungjawaban realisasi penggunaan anggaran SPPG.",
                icon: FileCheck2,
            };
        case "sptj":
            return {
                title: "Surat Pernyataan Tanggung Jawab (SPTJ) Belanja",
                subtitle: "Dokumen formal pertanggungjawaban atas penggunaan dana operasional SPPG.",
                icon: FileText,
            };
        case "bapsd":
            return {
                title: "Berita Acara Pembayaran & Serah Terima Dokumen (BAPSD)",
                subtitle: "Berita acara serah terima penerimaan barang pangan dan tagihan rekanan vendor dari PO terverifikasi.",
                icon: FileSignature,
            };
        default:
            return null;
    }
});
</script>

<template>
    <AppLayout
        title="Tata Kelola Keuangan SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <Deferred :data="['transaksiList', 'poList', 'stats', 'rabList', 'kelompokList', 'periodes', 'penyesuaianList']">
            <template #fallback>
                <KeuanganSkeleton :active-tab="activeTab" />
            </template>

            <div class="space-y-6">
            <div
                v-if="tabHeaderMeta"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <component :is="tabHeaderMeta.icon" class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">
                            {{ tabHeaderMeta.title }}
                        </h1>
                        <p class="text-xs text-slate-500">
                            {{ tabHeaderMeta.subtitle }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- 0. PENYESUAIAN KEUANGAN & SALDO AWAL -->
            <KeuanganPenyesuaianTab
                v-if="activeTab === 'penyesuaian'"
                :saldo-awal="props.saldoAwal"
                :penyesuaian-list="props.penyesuaianList || []"
                :periodes="props.periodes || []"
                :unit-sppg="props.unitSppg"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- RAB (RENCANA ANGGARAN BIAYA) - SETELAH PENYESUAIAN -->
            <KeuanganRabTab
                v-if="activeTab === 'rab'"
                :rab-list="props.rabList || []"
                :selected-year="props.selectedYear"
                :pejabat-sppg="props.pejabatSppg"
                :rekening-utama="props.rekeningUtama"
                :kop-dokumen="props.kopDokumen"
                :auto-operasional="props.autoOperasional"
                :unit-sppg="props.unitSppg"
                :stats="props.stats"
                :kelompok-list="props.kelompokList || []"
                :format-rupiah="formatRupiah"
            />

            <!-- 1. ANGGARAN & BIAYA PER PORSI -->
            <KeuanganAnggaranTab
                v-if="activeTab === 'anggaran'"
                :summary="summary"
                :kelompok-list="kelompokList"
                :pos-alokasi="posAlokasi"
                :format-rupiah="formatRupiah"
            />

            <!-- 2. DAFTAR PO (PURCHASE ORDER RESMI) -->
            <KeuanganDaftarPoTab
                v-if="activeTab === 'daftar_po'"
                :po-list="poList"
                :suppliers="suppliers"
                :available-work-orders="availableWorkOrders || []"
                :periodes="props.periodes || []"
                :unit-sppg="props.unitSppg"
                :pejabat-sppg="props.pejabatSppg"
                :kop-dokumen="props.kopDokumen"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- TRANSAKSI -->
            <KeuanganTransaksiTab
                v-if="activeTab === 'transaksi'"
                :transaksi-list="props.transaksiList || []"
                :verifikasi-po-list="props.verifikasiPoList || []"
                :saldo-awal="props.saldoAwal"
                :penyesuaian-list="props.penyesuaianList || []"
                :suppliers="props.suppliers || []"
                :work-orders-list="props.workOrdersList || []"
                :periodes="props.periodes || []"
                :unit-sppg="props.unitSppg"
                :pejabat-sppg="props.pejabatSppg"
                :kop-dokumen="props.kopDokumen"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- BUKU BANTU TRANSAKSI (8 SUB-MENU) -->
            <KeuanganBukuBantuTransaksiTab
                v-if="activeTab && activeTab.startsWith('buku-bantu-')"
                :book-key="activeTab.replace('buku-bantu-', '')"
                :transaksi-list="props.transaksiList || []"
                :saldo-awal="props.saldoAwal"
                :penyesuaian-list="props.penyesuaianList || []"
                :periodes="props.periodes || []"
                :unit-sppg="props.unitSppg"
                :pejabat-sppg="props.pejabatSppg"
                :kop-dokumen="props.kopDokumen"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 4. BKU (BUKU KAS UMUM) -->
            <KeuanganBkuTab
                v-if="activeTab === 'bku'"
                :bku-list="realBkuList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 5. BP BANK -->
            <KeuanganBpBankTab
                v-if="activeTab === 'bp_bank'"
                :bp-bank-list="realBpBankList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 6. BP PETTY CASH -->
            <KeuanganBpPettyCashTab
                v-if="activeTab === 'bp_petty_cash'"
                :bp-petty-cash-list="realBpPettyCashList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 7. BP BAHAN BAKU -->
            <KeuanganBpBahanBakuTab
                v-if="activeTab === 'bp_bahan_baku'"
                :bp-bahan-baku-list="realBahanBakuList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 8. BP OPERASIONAL -->
            <KeuanganBpOperasionalTab
                v-if="activeTab === 'bp_operasional'"
                :bp-operasional-list="realOperasionalList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 9. BP FASILITAS -->
            <KeuanganBpFasilitasTab
                v-if="activeTab === 'bp_fasilitas'"
                :bp-fasilitas-list="realFasilitasList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 10. LPA -->
            <KeuanganLpaTab
                v-if="activeTab === 'lpa'"
                :summary="summary"
                :transaksi-list="props.transaksiList || []"
                :format-rupiah="formatRupiah"
            />

            <!-- 11. SPTJ -->
            <KeuanganSptjTab
                v-if="activeTab === 'sptj'"
                :user="user"
                :unit-sppg="unitSppg"
                :pejabat-sppg="props.pejabatSppg"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 12. BAPSD -->
            <KeuanganBapsdTab
                v-if="activeTab === 'bapsd'"
                :bapsd-list="realBapsdList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 13. STOK PERSADAAN -->
            <KeuanganStokTab
                v-if="activeTab === 'stok'"
                :po-list="poList"
                :format-rupiah="formatRupiah"
            />

            <!-- 14. LAPORAN HARIAN -->
            <KeuanganLaporanHarianTab
                v-if="activeTab === 'laporan-harian' || activeTab === 'laporan_harian'"
                :po-list="poList"
                :transaksi-list="props.transaksiList || []"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 15. LAPORAN PERIODIK -->
            <KeuanganLaporanPeriodikTab
                v-if="activeTab === 'laporan-periodik' || activeTab === 'laporan_periodik'"
                :summary="summary"
                :transaksi-list="props.transaksiList || []"
                :format-rupiah="formatRupiah"
            />

            <!-- 16. SURVEI HARGA PASAR -->
            <KeuanganSurveiHargaTab
                v-if="activeTab === 'survei-harga' || activeTab === 'survei_harga'"
                :user="user"
                :unit-sppg="unitSppg"
                :suppliers="suppliers"
                :available-work-orders="availableWorkOrders || []"
                :survei-harga-list="surveiHargaList"
                :default-survei-items="defaultSurveiItems"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />
        </div>
        </Deferred>
    </AppLayout>
</template>
