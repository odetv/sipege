<script setup>
import { ref, computed, watch } from "vue";
import { Head } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";

// Partials
import KeuanganPenyesuaianTab from "@/Pages/Keuangan/Partials/KeuanganPenyesuaianTab.vue";
import KeuanganRabTab from "@/Pages/Keuangan/Partials/KeuanganRabTab.vue";
import KeuanganAnggaranTab from "@/Pages/Keuangan/Partials/KeuanganAnggaranTab.vue";
import KeuanganVerifikasiPoTab from "@/Pages/Keuangan/Partials/KeuanganVerifikasiPoTab.vue";
import KeuanganDaftarPoTab from "@/Pages/Keuangan/Partials/KeuanganDaftarPoTab.vue";
import KeuanganTransaksiTab from "@/Pages/Keuangan/Partials/KeuanganTransaksiTab.vue";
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
import KeuanganLpdhTab from "@/Pages/Keuangan/Partials/KeuanganLpdhTab.vue";
import KeuanganNeracaTab from "@/Pages/Keuangan/Partials/KeuanganNeracaTab.vue";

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
    if (tab === "rab" || tab === "rab-anggaran" || tab === "rencana-anggaran-biaya") return "rab";
    if (tab === "penyesuaian" || tab === "penyesuaian-keuangan" || tab === "saldo-awal") return "penyesuaian";
    if (tab === "persetujuan" || tab === "verifikasi" || tab === "verifikasi-po" || tab === "verifikasi_po") return "verifikasi_po";
    if (tab === "transaksi" || tab === "arus_kas") return "transaksi";
    if (tab === "daftar-po" || tab === "daftar_po") return "daftar_po";
    if (tab === "ringkasan" || tab === "anggaran") return "anggaran";
    if (tab === "bku") return "bku";
    if (tab === "bp-bank" || tab === "bp_bank" || tab === "bp-bbank") return "bp_bank";
    if (tab === "bp-petty-cash" || tab === "bp_petty_cash") return "bp_petty_cash";
    if (tab === "bp-bahan-baku" || tab === "bp_bahan_baku" || tab === "bahan-baku") return "bp_bahan_baku";
    if (tab === "bp-operasional" || tab === "bp_operasional" || tab === "operasional") return "bp_operasional";
    if (tab === "bp-fasilitas" || tab === "bp_fasilitas" || tab === "insentif-fasilitas" || tab === "fasilitas") return "bp_fasilitas";
    if (tab === "lpdh") return "lpdh";
    if (tab === "neraca") return "neraca";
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

// 1. DATA TRANSAKSI
const transaksiList = ref([
    {
        id: "TRX-001",
        tanggal: "2026-08-26",
        kategori: "Bahan Baku Segar",
        uraian: "Belanja Daging Ayam Segar & Telur Ayam (Vendor Pasar)",
        tipe: "keluar",
        jumlah: 2850000,
        status: "Selesai",
        pj: "Koor. Dapur",
    },
    {
        id: "TRX-002",
        tanggal: "2026-08-25",
        kategori: "Bahan Pokok & Sembako",
        uraian: "Pengadaan Beras Pulen Lokal & Minyak Goreng",
        tipe: "keluar",
        jumlah: 1950000,
        status: "Selesai",
        pj: "Logistik",
    },
    {
        id: "TRX-003",
        tanggal: "2026-08-23",
        kategori: "Penerimaan Dana",
        uraian: "Pencairan Dana Alokasi Operasional SPPG Tahap II",
        tipe: "masuk",
        jumlah: 45000000,
        status: "Selesai",
        pj: "Bendahara",
    },
    {
        id: "TRX-004",
        tanggal: "2026-08-22",
        kategori: "Sayuran & Buah Segar",
        uraian: "Sayuran Bayam, Wortel, Buncis & Buah Pisang Cavendish",
        tipe: "keluar",
        jumlah: 1450000,
        status: "Selesai",
        pj: "Koor. Dapur",
    },
]);

// 2. DATA PO (Diambil langsung dari props.poList dari database)

// 3. DATA BKU (BUKU KAS UMUM)
const bkuList = ref([
    {
        no_bukti: "BKU-001",
        tanggal: "2026-08-20",
        uraian: "Penerimaan Dropping Dana Bantuan Operasional SPPG BGN",
        debit: 95400000,
        kredit: 0,
        saldo: 95400000,
    },
    {
        no_bukti: "BKU-002",
        tanggal: "2026-08-22",
        uraian: "Penarikan Tunai untuk Kas Kecil Dapur (Petty Cash)",
        debit: 0,
        kredit: 5000000,
        saldo: 90400000,
    },
    {
        no_bukti: "BKU-003",
        tanggal: "2026-08-23",
        uraian: "Pembayaran Belanja Bahan Baku PO-20260825-001 (Koperasi Pangan)",
        debit: 0,
        kredit: 17450000,
        saldo: 72950000,
    },
    {
        no_bukti: "BKU-004",
        tanggal: "2026-08-24",
        uraian: "Pembayaran Sewa Dapur & Utilitas Listrik/Air Bulan Berjalan",
        debit: 0,
        kredit: 4500000,
        saldo: 68450000,
    },
    {
        no_bukti: "BKU-005",
        tanggal: "2026-08-25",
        uraian: "Pembayaran Insentif Mingguan Tenaga Masak Dapur SPPG (6 Org)",
        debit: 0,
        kredit: 3600000,
        saldo: 64850000,
    },
]);

// 4. DATA BP BANK
const bpBankList = ref([
    {
        no_ref: "BANK-20260820",
        tanggal: "2026-08-20",
        uraian: "Transfer Masuk Rekening Kas Negara (KPPN / BGN)",
        penerimaan: 95400000,
        pengeluaran: 0,
        saldo: 95400000,
    },
    {
        no_ref: "BANK-20260822",
        tanggal: "2026-08-22",
        uraian: "Tarik Tunai Operasional Kas Kecil",
        penerimaan: 0,
        pengeluaran: 5000000,
        saldo: 90400000,
    },
    {
        no_ref: "BANK-20260823",
        tanggal: "2026-08-23",
        uraian: "Transfer Kliring ke Vendor Koperasi Pangan Sejahtera",
        penerimaan: 0,
        pengeluaran: 17450000,
        saldo: 72950000,
    },
    {
        no_ref: "BANK-20260824",
        tanggal: "2026-08-24",
        uraian: "Transfer Pembayaran Sewa Dapur & Fasilitas Unit",
        penerimaan: 0,
        pengeluaran: 4500000,
        saldo: 68450000,
    },
]);

// 5. DATA BP PETTY CASH
const bpPettyCashList = ref([
    {
        no_voucher: "PC-001",
        tanggal: "2026-08-22",
        uraian: "Penerimaan Saldo Awal Kas Kecil (Imprest Fund)",
        masuk: 5000000,
        keluar: 0,
        sisa: 5000000,
    },
    {
        no_voucher: "PC-002",
        tanggal: "2026-08-23",
        uraian: "Beli Es Batu Balok Dapur & Kantong Sampah Food Grade",
        masuk: 0,
        keluar: 85000,
        sisa: 4915000,
    },
    {
        no_voucher: "PC-003",
        tanggal: "2026-08-24",
        uraian: "Bumbu Dapur Tambahan & Daun Pisang Pembungkus",
        masuk: 0,
        keluar: 120000,
        sisa: 4795000,
    },
    {
        no_voucher: "PC-004",
        tanggal: "2026-08-25",
        uraian: "Gas LPG 12kg Tambahan Darurat Masak Pagi",
        masuk: 0,
        keluar: 220000,
        sisa: 4575000,
    },
]);

// 6. DATA BP BAHAN BAKU (70%) - Filter riil dari Transaksi Disetujui
const realBahanBakuList = computed(() => {
    return (props.transaksiList || []).filter(
        (t) =>
            (t.kategori === "Bahan Baku" || t.kategori === "Bahan Baku Pangan") &&
            t.status === "Disetujui" &&
            (t.arus === "Keluar" || !t.arus)
    );
});

// 7. DATA BP OPERASIONAL (20%) - Filter riil dari Transaksi Disetujui
const realOperasionalList = computed(() => {
    return (props.transaksiList || []).filter(
        (t) =>
            (t.kategori === "Operasional" || t.kategori === "Biaya Operasional") &&
            t.status === "Disetujui" &&
            (t.arus === "Keluar" || !t.arus)
    );
});

// 8. DATA BP FASILITAS (10%) - Filter riil dari Transaksi Disetujui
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

// 9. DATA BAPSD
const bapsdList = ref([
    {
        no_bap: "BAPSD/2026/08/001",
        tanggal: "2026-08-25",
        rekanan: "Koperasi Pangan Sejahtera",
        komoditas: "Ayam Broiler 350kg & Telur 120kg",
        nominal: 17450000,
        status: "Lengkap & Disetujui",
    },
    {
        no_bap: "BAPSD/2026/08/002",
        tanggal: "2026-08-26",
        rekanan: "Kelompok Tani & Nelayan Mandiri",
        komoditas: "Ikan Kembung Segar 380kg & Sayur 150kg",
        nominal: 17380000,
        status: "Verifikasi Berkas",
    },
]);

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
            return "RAB - SIPEGE";
        case "penyesuaian":
            return "Penyesuaian Keuangan - SIPEGE";
        case "anggaran":
            return "Anggaran - SIPEGE";
        case "verifikasi_po":
        case "verifikasi":
            return "Verifikasi - SIPEGE";
        case "daftar_po":
            return "Daftar PO - SIPEGE";
        case "survei_harga":
            return "Survei Harga Pasar - SIPEGE";
        case "transaksi":
            return "Transaksi - SIPEGE";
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
</script>

<template>
    <AppLayout
        title="Tata Kelola Keuangan SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <div class="space-y-6">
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

            <!-- 2. VERIFIKASI PO (TELAAH & PERSETUJUAN DARI TIM GIZI) -->
            <KeuanganVerifikasiPoTab
                v-if="activeTab === 'verifikasi_po'"
                :verifikasi-po-list="props.verifikasiPoList || []"
                :suppliers="props.suppliers || []"
                :periodes="props.periodes || []"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 3. DAFTAR PO (PURCHASE ORDER RESMI) -->
            <KeuanganDaftarPoTab
                v-if="activeTab === 'daftar_po'"
                :po-list="poList"
                :suppliers="suppliers"
                :available-work-orders="availableWorkOrders || []"
                :periodes="props.periodes || []"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- TRANSAKSI -->
            <KeuanganTransaksiTab
                v-if="activeTab === 'transaksi'"
                :transaksi-list="props.transaksiList || []"
                :suppliers="props.suppliers || []"
                :work-orders-list="props.workOrdersList || []"
                :periodes="props.periodes || []"
                :unit-sppg="props.unitSppg"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 4. BKU (BUKU KAS UMUM) -->
            <KeuanganBkuTab
                v-if="activeTab === 'bku'"
                :bku-list="bkuList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 5. BP BANK -->
            <KeuanganBpBankTab
                v-if="activeTab === 'bp_bank'"
                :bp-bank-list="bpBankList"
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 6. BP PETTY CASH -->
            <KeuanganBpPettyCashTab
                v-if="activeTab === 'bp_petty_cash'"
                :bp-petty-cash-list="bpPettyCashList"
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
                :format-rupiah="formatRupiah"
            />

            <!-- 11. SPTJ -->
            <KeuanganSptjTab
                v-if="activeTab === 'sptj'"
                :user="user"
                :unit-sppg="unitSppg"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 12. BAPSD -->
            <KeuanganBapsdTab
                v-if="activeTab === 'bapsd'"
                :bapsd-list="bapsdList"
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
                :format-rupiah="formatRupiah"
                :format-tanggal-indo="formatTanggalIndo"
            />

            <!-- 15. LAPORAN PERIODIK -->
            <KeuanganLaporanPeriodikTab
                v-if="activeTab === 'laporan-periodik' || activeTab === 'laporan_periodik'"
                :summary="summary"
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

            <!-- 17. LPDH (SEGERA HADIR) -->
            <KeuanganLpdhTab
                v-if="activeTab === 'lpdh'"
                :unit-sppg="unitSppg"
            />

            <!-- 18. NERACA (SEGERA HADIR) -->
            <KeuanganNeracaTab
                v-if="activeTab === 'neraca'"
                :unit-sppg="unitSppg"
            />
        </div>
    </AppLayout>
</template>
