<script setup>
import { computed, ref, watch } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import KeuanganRabTab from "@/Pages/Keuangan/Partials/KeuanganRabTab.vue";
import { calculateTabelBantuItem } from "@/Services/operasionalBantuHelper";
import { downloadProposalPdf } from "@/Services/exportProposalPdfHelper";
import {
    AlertTriangle,
    BookOpen,
    Calculator,
    CheckCircle2,
    FileDown,
    RotateCcw,
    Save,
    ZoomIn,
    ZoomOut,
} from "lucide-vue-next";

const props = defineProps({
    selectedYear: {
        type: Number,
        default: () => new Date().getFullYear(),
    },
    activeTab: {
        type: String,
        default: "dokumen",
    },
    proposal: {
        type: Object,
        default: null,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    isPerseorangan: {
        type: Boolean,
        default: false,
    },
    kopDokumen: {
        type: Object,
        default: null,
    },
    rekeningUtama: {
        type: Object,
        default: null,
    },
    pejabatSppg: {
        type: Object,
        default: () => ({
            kepala_sppg: "",
            pengawas_keuangan: "",
            pengawas_gizi: "",
        }),
    },
    strukturDefault: {
        type: Array,
        default: () => [],
    },
    penerimaManfaatSummary: {
        type: Array,
        default: () => [],
    },
    identitasProposal: {
        type: Object,
        default: () => ({}),
    },
    rabList: {
        type: Array,
        default: () => [],
    },
    autoOperasional: {
        type: Object,
        default: () => ({}),
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
            cost_pk: 8000,
            cost_pb: 10000,
            pagu_harian: 0,
            pagu_bulanan: 0,
            hari_efektif: 22,
        }),
    },
});

const page = usePage();
const currentTab = ref(props.activeTab === "rab" ? "rab" : "dokumen");
const rabTahunanMode = ref(props.proposal?.rab_tahunan_mode || "rata2"); // 'rata2' | 'terakhir'
const isSaving = ref(false);
const isCancelling = ref(false);
const isExporting = ref(false);
const previewZoom = ref(1);

function adjustPreviewZoom(delta) {
    const next = Math.round((previewZoom.value + delta) * 100) / 100;
    previewZoom.value = Math.min(1.5, Math.max(0.4, next));
}

watch(
    () => props.proposal?.rab_tahunan_mode,
    (val) => {
        if (val === "rata2" || val === "terakhir") {
            rabTahunanMode.value = val;
        } else {
            rabTahunanMode.value = "rata2";
        }
    },
);

function setRabTahunanMode(mode) {
    if (mode !== "rata2" && mode !== "terakhir") return;
    if (rabTahunanMode.value === mode) return;
    rabTahunanMode.value = mode;
    router.patch(
        route("proposal.tahunan-mode"),
        { tahun: props.selectedYear, rab_tahunan_mode: mode },
        { preserveScroll: true, preserveState: true },
    );
}

watch(
    () => props.activeTab,
    (val) => {
        if (val === "rab" || val === "dokumen") {
            currentTab.value = val;
        }
    },
);

const isProposalSaved = computed(() => Boolean(props.proposal?.is_completed));

const identitas = computed(() => ({
    is_perseorangan: Boolean(props.identitasProposal?.is_perseorangan ?? props.isPerseorangan),
    pihak_penerima: props.identitasProposal?.pihak_penerima || "",
    nama_yayasan: props.identitasProposal?.nama_yayasan || "",
    nomor_rekening_yayasan: props.identitasProposal?.nomor_rekening_yayasan || "",
    npwp: props.identitasProposal?.npwp || "",
    contact_person: props.identitasProposal?.contact_person || "",
    perwakilan_yayasan: props.identitasProposal?.perwakilan_yayasan || "",
    kepala_sppg_nama: props.identitasProposal?.kepala_sppg_nama || "",
    ketua_yayasan: props.identitasProposal?.ketua_yayasan || "",
    tempat_ttd: props.identitasProposal?.tempat_ttd || "",
    tanggal_ttd: props.identitasProposal?.tanggal_ttd || "",
}));

const logoYayasanUrl = computed(() => {
    const logos = page.props?.resolvedLogos || {};
    if (logos.logo_yayasan?.is_filled && logos.logo_yayasan?.url) {
        return logos.logo_yayasan.url;
    }
    if (props.kopDokumen?.logo_kiri_url) {
        return props.kopDokumen.logo_kiri_url;
    }
    if (logos.kop_kiri?.is_filled && logos.kop_kiri?.url) {
        return logos.kop_kiri.url;
    }
    return null;
});

const totalPenerimaManfaat = computed(() =>
    (props.penerimaManfaatSummary || []).reduce((sum, item) => sum + Number(item.jumlah || 0), 0),
);

const BAB_V_OPERASIONAL_DEFS = [
    {
        no: 1,
        kebutuhan: "Insentif Relawan",
        keterangan:
            "Pembayaran honorarium Relawan di SPPG per 2 mingguan, berdasarkan daftar hadir kerja di SPPG (sesuai hari pelayanan MBG). Untuk honorarium relawan yang bertugas sebagai keamanan dibayarkan 7 (Tujuh) hari dalam seminggu.",
    },
    {
        no: 2,
        kebutuhan: "Insentif Penanggung Jawab Satuan Pendidikan",
        keterangan:
            "Besaran biaya Insentif untuk penanggung jawab satuan pendidikan dihitung berdasarkan hari pelayanan X jumlah yang penerima manfaat.",
    },
    {
        no: 3,
        kebutuhan: "Insentif penanggung jawab 3B (kader/ Tim Pendamping Keluarga (TPK))",
        keterangan:
            "Besaran insentif untuk penanggung jawab 3B (Kader/TPK) per SPPG per hari pelayanan efektif sesuai tingkat pada Tabel 1, dibagikan kepada kader/TPK secara proporsional sesuai jumlah penerima manfaat yang didampingi.",
    },
    {
        no: 4,
        kebutuhan: "Jaminan Sosial Ketenagakerjaan",
        keterangan:
            "Pembayaran jaminan sosial ketenagakerjaan sesuai ketentuan peraturan perundang-undangan diperuntukkan bagi relawan, pengawas gizi dan pengawas keuangan sesuai ketentuan (selama belum menjadi PPPK).",
    },
    {
        no: 5,
        kebutuhan: "Listrik",
        keterangan: "Biaya listrik dibayarkan sesuai dengan hasil pemakaian dan ditunjukkan dengan tagihan dari PLN.",
    },
    {
        no: 6,
        kebutuhan: "Air Kemasan Galon",
        keterangan:
            "Pembelian air kemasan galon untuk mencuci bahan baku dan memasak setiap hari disesuaikan dengan jumlah penerima manfaat dan sesuai kebutuhan operasional, sepanjang kualitas pelayanan tetap terjaga dan tidak melampaui batas maksimal biaya operasional yang ditetapkan.",
    },
    {
        no: 7,
        kebutuhan: "Air PDAM",
        keterangan: "Biaya tagihan air berlangganan dibayarkan setiap bulan sesuai dengan tagihan dari PDAM.",
    },
    {
        no: 8,
        kebutuhan: "BBM",
        keterangan:
            "BBM yang berfungsi untuk: a. kendaraan sarana penyaluran sesuai kebutuhan operasional; b. mobilitas untuk survei harga di pasar; c. mobilitas untuk koordinasi dan konsultasi penanggung jawab satuan pendidikan, penanggung jawab 3B dan pemangku kepentingan. Pembelian BBM merupakan biaya riil sesuai dengan jarak antara SPPG ke Penerima manfaat, jarak antara SPPG ke Pasar untuk kepentingan survei, jarak antara SPPG ke tempat konsultasi untuk Pengawas Gizi, Pengawas keuangan, serta Pembelian BBM untuk Genset (jika dibutuhkan).",
    },
    {
        no: 9,
        kebutuhan: "Internet",
        keterangan: "Biaya tagihan internet dibayarkan setiap bulan sesuai dengan tagihan dari lembaga penyedia layanan internet.",
    },
    {
        no: 10,
        kebutuhan: "Gas",
        keterangan:
            "Pembelian gas harian disesuaikan dengan jumlah penerima manfaat dan sesuai kebutuhan operasional, sepanjang kualitas pelayanan tetap terjaga dan tidak melampaui batas maksimal biaya operasional yang ditetapkan.",
    },
    {
        no: 11,
        kebutuhan: "ATK",
        keterangan:
            "Pembelian ATK dihitung sesuai dengan kewajaran dan mengedepankan prinsip efisiensi didalam ATK didalamnya twinwall, serta stiker label.",
    },
    {
        no: 12,
        kebutuhan: "Sampah/Limbah cair",
        keterangan: "Besaran biaya untuk pembayaran retribusi pengelolaan sampah bulanan.",
    },
    {
        no: 13,
        kebutuhan: "Alat Kebersihan",
        keterangan:
            "Besaran biaya untuk pembelian dan pengadaan alat kebersihan yang digunakan untuk menunjang kebersihan SPPG (Sapu, Janitor, cairan untuk kebersihan) dihitung sesuai dengan kewajaran dan mengedepankan prinsip efisiensi.",
    },
    {
        no: 14,
        kebutuhan: "APD",
        keterangan:
            "Besaran biaya untuk pembelian dan pengadaan APD (Masker, penutup kepala, sarung tangan) serta celemek sebagaimana yang diperlukan untuk menunjang kesehatan dan keselamatan kerja bagi relawan, dihitung sesuai dengan kewajaran dan mengedepankan prinsip efisiensi.",
    },
    {
        no: 15,
        kebutuhan: "Konsumsi Rapat Koordinasi",
        keterangan: "Besaran biaya pembelian snack untuk pertemuan rutin per 2 (dua) minggu dikali dengan jumlah relawan SPPG.",
    },
    {
        no: 16,
        kebutuhan: "Pemeliharaan",
        keterangan:
            "Pemeliharaan meliputi: a. Bulanan: AC (Isi Freon, pencucian), filterisasi air, Pest Control; b. Per 3 (tiga) bulan: IPAL dan pengecekan dan pengisian APAR.",
    },
    {
        no: 17,
        kebutuhan: "Pembayaran Gaji Non-ASN untuk Pengawas Gizi dan Pengawas Keuangan",
        keterangan: "Diberikan rutin diawal bulan (minggu pertama) kepada Pengawas Gizi dan Pengawas Keuangan yang bukan ASN.",
    },
];

const latestRab = computed(() => {
    const list = props.rabList || [];
    if (list.length === 0) return null;
    return list[list.length - 1];
});

const operasionalPerPosHarian = computed(() => {
    const map = {};
    for (let i = 1; i <= 17; i++) map[i] = 0;

    const rab = latestRab.value;
    if (!rab) return map;

    const hariEfektif = Math.max(1, Number(rab.hari_efektif || 22));
    const bantu = Array.isArray(rab.rincian_operasional_bantu) ? rab.rincian_operasional_bantu : [];

    if (bantu.length > 0) {
        bantu.forEach((item) => {
            const pos = Number(item.pos_ref || 0);
            if (pos >= 1 && pos <= 17) {
                const calc = calculateTabelBantuItem(item, hariEfektif);
                map[pos] += Number(calc.rerataHarian || 0);
            }
        });
        return map;
    }

    const opList = Array.isArray(rab.rincian_operasional) ? rab.rincian_operasional : [];
    opList.forEach((op, idx) => {
        const pos = Number(op.no || idx + 1);
        if (pos >= 1 && pos <= 17) {
            map[pos] += Number(op.biaya || 0) / hariEfektif;
        }
    });
    return map;
});

const rabTahunanRows = computed(() => {
    const list = props.rabList || [];
    const baseDefs = [
        {
            no: 1,
            kebutuhan: "Bahan makanan anak balita, siswa TK/PAUD/RA dan SD/MI/SDSLB Kelas 1-3",
            hargaSatuan: 8000,
            keterangan: "Maksimal 8.000 adalah perhitungan dasar sesuai dengan harga riil",
        },
        {
            no: 2,
            kebutuhan: "Bahan Makanan uji organoleptik untuk kelompok anak balita, siswa TK/PAUD/RA dan SD/MI/SDSLB Kelas 1-3",
            hargaSatuan: 8000,
            keterangan: "untuk kelompok 3B 1 paket per pengantaran",
        },
        {
            no: 3,
            kebutuhan: "Bahan makanan kelompok siswa SD/MI/SD SLB Kelas 4-6, SMP/MTS/SMP SLB, SMA/MA/SMK/SMA LB, Pendidik, Tenaga Kependidikan, ibu hamil dan ibu menyusui",
            hargaSatuan: 10000,
            keterangan: "Maksimal 10.000 adalah perhitungan dasar sesuai dengan harga riil",
        },
        {
            no: 4,
            kebutuhan: "Bahan Makanan uji organoleptik untuk kelompok SD/MI/SD SLB Kelas 4-6, SMP/MTS/SMP SLB, SMA/MA/SMK/SMA LB, Pendidik, Tenaga Kependidikan, ibu hamil dan ibu menyusui",
            hargaSatuan: 10000,
            keterangan: "untuk kelompok 3B 1 paket per pengantaran",
        },
        {
            no: 5,
            kebutuhan:
                "Operasional (listrik, gas, air, insentif relawan, insentif kader/TPK, insentif satuan pendidikan, asuransi kecelakaan kerja relawan termasuk Jurutama Masak, Biaya Bahan Bakar Minyak Kendaraan Operasional dan Genset, internet, satpam, rapat koordinasi satu kali sebulan dll)",
            hargaSatuan: 3000,
            keterangan: "Maksimal 3.000 adalah perhitungan dasar biaya riil",
        },
    ];

    if (list.length === 0) {
        return baseDefs.map((d) => ({
            ...d,
            jumlahPaket: 0,
            biayaHari: 0,
            biaya2Minggu: 0,
            biayaBulan: 0,
            biayaTahunan: 0,
        }));
    }

    const latest = list[list.length - 1];
    const latestItems = Array.isArray(latest?.rincian_porsi) ? latest.rincian_porsi : [];
    const annualSums = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 };
    const avgAccum = {
        1: { paket: 0, harga: 0, hari: 0, duaMinggu: 0, bulan: 0, count: 0 },
        2: { paket: 0, harga: 0, hari: 0, duaMinggu: 0, bulan: 0, count: 0 },
        3: { paket: 0, harga: 0, hari: 0, duaMinggu: 0, bulan: 0, count: 0 },
        4: { paket: 0, harga: 0, hari: 0, duaMinggu: 0, bulan: 0, count: 0 },
        5: { paket: 0, harga: 0, hari: 0, duaMinggu: 0, bulan: 0, count: 0 },
    };

    list.forEach((rab) => {
        const items = Array.isArray(rab.rincian_porsi) ? rab.rincian_porsi : [];
        const hEff = Number(rab.hari_efektif || 20);
        items.forEach((item, idx) => {
            const no = Number(item.no || idx + 1);
            if (annualSums[no] === undefined) return;
            const paket = Number(item.jumlah_paket || 0);
            const harga = Number(item.harga_satuan || (no <= 2 ? 8000 : no <= 4 ? 10000 : 3000));
            const hari = Number(item.biaya_per_hari || paket * harga);
            const duaMinggu = Number(item.biaya_per_2_minggu || hari * 12);
            const bulan =
                Number(item.biaya_per_bulan) ||
                paket * harga * hEff;
            annualSums[no] += Math.round(bulan);
            avgAccum[no].paket += paket;
            avgAccum[no].harga += harga;
            avgAccum[no].hari += hari;
            avgAccum[no].duaMinggu += duaMinggu;
            avgAccum[no].bulan += bulan;
            avgAccum[no].count += 1;
        });
    });

    if (rabTahunanMode.value === "rata2") {
        return baseDefs.map((d) => {
            const a = avgAccum[d.no];
            const div = Math.max(1, a.count);
            return {
                ...d,
                hargaSatuan: a.count > 0 ? Math.round(a.harga / div) : d.hargaSatuan,
                jumlahPaket: Math.round(a.paket / div),
                biayaHari: Math.round(a.hari / div),
                biaya2Minggu: Math.round(a.duaMinggu / div),
                biayaBulan: Math.round(a.bulan / div),
                biayaTahunan: Math.round(annualSums[d.no] || 0),
            };
        });
    }

    return baseDefs.map((d) => {
        const lItem = latestItems.find((it, idx) => Number(it.no || idx + 1) === d.no) || {};
        const paket = Number(lItem.jumlah_paket || 0);
        const harga = Number(lItem.harga_satuan || d.hargaSatuan);
        const hari = Number(lItem.biaya_per_hari || paket * harga);
        const duaMinggu = Number(lItem.biaya_per_2_minggu || hari * 12);
        const bulan = Number(lItem.biaya_per_bulan || 0);
        return {
            ...d,
            hargaSatuan: harga,
            jumlahPaket: Math.round(paket),
            biayaHari: Math.round(hari),
            biaya2Minggu: Math.round(duaMinggu),
            biayaBulan: Math.round(bulan),
            biayaTahunan: Math.round(annualSums[d.no] || 0),
        };
    });
});

const rabTahunanTotals = computed(() => {
    return rabTahunanRows.value.reduce(
        (acc, r) => {
            acc.biayaHari += r.biayaHari;
            acc.biaya2Minggu += r.biaya2Minggu;
            acc.biayaBulan += r.biayaBulan;
            acc.biayaTahunan += r.biayaTahunan;
            return acc;
        },
        { biayaHari: 0, biaya2Minggu: 0, biayaBulan: 0, biayaTahunan: 0 },
    );
});

const NAMA_BULAN = [
    "",
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
];

const rabBulananBreakdown = computed(() => {
    const defaultKeterangan = {
        1: "Maksimal 8.000 dengan dasar perhitungan sesuai biaya riil",
        2: "1 paket per pengantaran untuk kelompok 3B",
        3: "Maksimal 10.000 dengan dasar perhitungan sesuai biaya riil",
        4: "1 paket per pengantaran untuk kelompok 3B",
        5: "Maksimal 3.000 dengan dasar perhitungan sesuai biaya riil",
    };

    const defaultKebutuhan = {
        1: "Bahan makanan anak balita, siswa TK/PAUD/RA dan SD/MI/SD SLB Kelas 1-3",
        2: "Bahan Makanan uji organoleptik untuk kelompok anak balita, siswa TK/PAUD/RA dan SD/MI/SD SLB Kelas 1-3",
        3: "Bahan makanan kelompok siswa SD/MI/ SD SLB Kelas 4-6, SMP/MTS/SMP SLB, SMA/MA/SMK/SMA SLB, Pendidik, Tenaga Kependidikan, ibu hamil dan ibu menyusui",
        4: "Bahan Makanan uji organoleptik untuk kelompok SD/MI/ SD SLB Kelas 4-6, SMP/MTS/SMP SLB, SMA/MA/SMK/SMA SLB, Pendidik, Tenaga Kependidikan, ibu hamil dan ibu menyusui",
        5: "Operasional (listrik, gas, air, insentif relawan, insentif kader/TPK, insentif satuan pendidikan, asuransi kecelakaan kerja relawan termasuk Jurutama Masak, Biaya Bahan Bakar Minyak Kendaraan Operasional dan Genset, internet, satpam, rapat koordinasi satu kali sebulan dll);",
    };

    return (props.rabList || []).map((rab) => {
        const hariEfektif = Number(rab.hari_efektif || 0);
        const items = Array.isArray(rab.rincian_porsi) ? rab.rincian_porsi : [];
        const rows = [1, 2, 3, 4, 5].map((no) => {
            const it = items.find((x, idx) => Number(x.no || idx + 1) === no) || {};
            const paket = Number(it.jumlah_paket || 0);
            const harga = Number(it.harga_satuan || (no <= 2 ? 8000 : no <= 4 ? 10000 : 3000));
            const biayaHari = Math.round(Number(it.biaya_per_hari || 0));
            const biaya2Minggu = Math.round(Number(it.biaya_per_2_minggu || biayaHari * 12));
            const biayaBulan = Math.round(Number(it.biaya_per_bulan || 0));
            return {
                no,
                kebutuhan: defaultKebutuhan[no],
                jumlahPaket: paket,
                hargaSatuan: harga,
                biayaHari,
                biaya2Minggu,
                hariEfektif,
                biayaBulan,
                keterangan: it.keterangan || defaultKeterangan[no],
            };
        });

        const totalHari = rows.reduce((s, r) => s + r.biayaHari, 0);
        const total2Minggu = rows.reduce((s, r) => s + r.biaya2Minggu, 0);
        const totalBulan = rows.reduce((s, r) => s + r.biayaBulan, 0);

        return {
            bulan: Number(rab.bulan || 0),
            bulanNama: NAMA_BULAN[Number(rab.bulan)] || `Bulan ${rab.bulan}`,
            tahun: rab.tahun || props.selectedYear,
            hariEfektif,
            rows,
            totalHari,
            total2Minggu,
            totalBulan,
        };
    });
});

function formatRupiah(val) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val || 0);
}

function formatNumber(val) {
    return new Intl.NumberFormat("id-ID", {
        maximumFractionDigits: 0,
    }).format(val || 0);
}

function formatTanggalIndo(dateStr) {
    if (!dateStr) return "........................";
    const dt = new Date(dateStr);
    if (Number.isNaN(dt.getTime())) return dateStr;
    return dt.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

function changeYear(yr) {
    router.get(
        route("proposal.index"),
        { tahun: Number(yr), tab: currentTab.value },
        { preserveState: true },
    );
}

function switchTab(tab) {
    currentTab.value = tab;
}

function submitProposal() {
    isSaving.value = true;
    router.post(
        route("proposal.store"),
        { tahun: props.selectedYear, rab_tahunan_mode: rabTahunanMode.value },
        {
            preserveScroll: true,
            onFinish: () => {
                isSaving.value = false;
            },
        },
    );
}

function cancelSavedProposal() {
    if (!window.confirm(`Batalkan simpan Proposal Tahun ${props.selectedYear}?`)) {
        return;
    }
    isCancelling.value = true;
    router.delete(route("proposal.destroy"), {
        data: { tahun: props.selectedYear },
        preserveScroll: true,
        onFinish: () => {
            isCancelling.value = false;
        },
    });
}

async function handleExportPdf() {
    isExporting.value = true;
    try {
        await downloadProposalPdf({
            tahun: props.selectedYear,
            identitas: identitas.value,
            unitSppg: props.unitSppg,
            penerimaManfaatSummary: props.penerimaManfaatSummary,
            totalPenerimaManfaat: totalPenerimaManfaat.value,
            strukturOrganisasi: props.strukturDefault,
            bab5Items: BAB_V_OPERASIONAL_DEFS,
            operasionalPerPosHarian: operasionalPerPosHarian.value,
            rabTahunanRows: rabTahunanRows.value,
            rabTahunanTotals: rabTahunanTotals.value,
            rabBulananBreakdown: rabBulananBreakdown.value,
            logoYayasanUrl: logoYayasanUrl.value,
        });
    } finally {
        isExporting.value = false;
    }
}
</script>

<template>
    <AppLayout title="Proposal" subtitle="Dokumen Proposal Dinamis A4 serta Perencanaan RAB Bulanan & Tahunan">
        <Head title="Proposal - SIPEGE" />

        <div class="space-y-4">
            <!-- Header Halaman (selaras dengan Data Master lainnya) -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <BookOpen class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">
                            Proposal &amp; RAB SPPG
                        </h1>
                        <p class="text-xs text-slate-500">
                            Dokumen Proposal Dinamis A4 serta Perencanaan RAB Bulanan &amp; Tahunan.
                        </p>
                    </div>
                </div>

                <div v-if="currentTab === 'dokumen'" class="flex flex-wrap items-center gap-2">
                    <select
                        :value="selectedYear"
                        @change="changeYear($event.target.value)"
                        aria-label="Pilih Tahun Proposal"
                        class="h-9 rounded-xl border border-slate-200 bg-white pl-3 pr-8 text-xs font-semibold text-slate-800 cursor-pointer focus:border-primary focus:outline-none"
                    >
                        <option v-for="yr in [2025, 2026, 2027, 2028, 2029]" :key="yr" :value="yr">
                            Tahun {{ yr }}
                        </option>
                    </select>

                    <button
                        type="button"
                        @click="handleExportPdf"
                        :disabled="isExporting"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer disabled:opacity-60"
                    >
                        <FileDown class="h-3.5 w-3.5 shrink-0 text-rose-600" />
                        <span>{{ isExporting ? "Menyiapkan PDF..." : "Export PDF" }}</span>
                    </button>

                    <button
                        v-if="!isProposalSaved"
                        type="button"
                        @click="submitProposal"
                        :disabled="isSaving"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-xs font-semibold text-white hover:bg-primary/90 cursor-pointer disabled:opacity-60"
                    >
                        <Save class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ isSaving ? "Menyimpan..." : "Simpan Proposal" }}</span>
                    </button>

                    <template v-else>
                        <button
                            type="button"
                            @click="submitProposal"
                            :disabled="isSaving || isCancelling"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer disabled:opacity-60"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ isSaving ? "Memperbarui..." : "Tersimpan (Perbarui)" }}</span>
                        </button>

                        <button
                            type="button"
                            @click="cancelSavedProposal"
                            :disabled="isSaving || isCancelling"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer disabled:opacity-60"
                        >
                            <RotateCcw class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ isCancelling ? "Membatalkan..." : "Batal Simpan" }}</span>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Tab Switcher & Status -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-2xs">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="switchTab('dokumen')"
                        :class="[
                            'inline-flex h-9 items-center gap-2 px-3.5 rounded-xl text-xs font-semibold transition-colors cursor-pointer',
                            currentTab === 'dokumen'
                                ? 'bg-primary text-white shadow-2xs'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                        ]"
                    >
                        <BookOpen class="h-3.5 w-3.5 shrink-0" />
                        <span>Dokumen Proposal</span>
                    </button>
                    <button
                        type="button"
                        @click="switchTab('rab')"
                        :class="[
                            'inline-flex h-9 items-center gap-2 px-3.5 rounded-xl text-xs font-semibold transition-colors cursor-pointer',
                            currentTab === 'rab'
                                ? 'bg-primary text-white shadow-2xs'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                        ]"
                    >
                        <Calculator class="h-3.5 w-3.5 shrink-0" />
                        <span>RAB Bulanan &amp; Tahunan</span>
                    </button>
                </div>

                <span
                    v-if="isProposalSaved"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"
                >
                    <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                    <span>Proposal {{ selectedYear }} Tersimpan</span>
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200"
                >
                    <AlertTriangle class="h-3.5 w-3.5 text-rose-600 shrink-0" />
                    <span>Wajib Disimpan</span>
                </span>
            </div>

            <!-- TAB 1: PREVIEW HALAMAN RIIL A4 SEBELUM EXPORT PDF -->
            <div v-if="currentTab === 'dokumen'" class="bg-slate-100 border border-slate-200 rounded-2xl p-3 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 mb-3">
                    <span>Pratinjau halaman riil A4 (otomatis terisi dari Data Master Unit SPPG, KPM, Petugas &amp; RAB Tahun {{ selectedYear }}).</span>
                    <div class="flex items-center gap-2">
                        <div class="inline-flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden">
                            <button
                                type="button"
                                @click="adjustPreviewZoom(-0.15)"
                                aria-label="Perkecil Pratinjau"
                                class="px-2 py-1 text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <ZoomOut class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                @click="previewZoom = 1"
                                class="px-2 py-1 text-[11px] font-semibold text-slate-800 border-x border-slate-200 hover:bg-slate-50 cursor-pointer min-w-[46px] text-center"
                                title="Reset Zoom 100%"
                            >
                                {{ Math.round(previewZoom * 100) }}%
                            </button>
                            <button
                                type="button"
                                @click="adjustPreviewZoom(0.15)"
                                aria-label="Perbesar Pratinjau"
                                class="px-2 py-1 text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <ZoomIn class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <span class="font-semibold text-slate-700">{{ 7 + rabBulananBreakdown.length }} Halaman Resmi A4</span>
                    </div>
                </div>

                <div
                    class="max-h-[75vh] overflow-y-auto overflow-x-auto rounded-xl border border-slate-200/80 bg-slate-200/60 p-3 sm:p-6"
                    style="touch-action: pan-x pan-y pinch-zoom; -webkit-overflow-scrolling: touch; overscroll-behavior: contain;"
                >
                <div class="space-y-6 origin-top-left" :style="{ zoom: previewZoom }">
                <!-- HALAMAN 1 (A4 PORTRAIT): COVER + BAB I (1.1 Bagian 1) -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.6] relative">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 1 • A4 Portrait</div>

                    <div class="text-center space-y-2 mb-8">
                        <div class="flex justify-center mb-3">
                            <img
                                v-if="logoYayasanUrl"
                                :src="logoYayasanUrl"
                                alt="Logo Yayasan"
                                width="84"
                                height="84"
                                class="h-[22mm] w-[22mm] object-contain"
                            />
                            <div
                                v-else
                                class="h-[22mm] w-[22mm] rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-sans font-semibold text-center p-2"
                            >
                                Logo Yayasan
                            </div>
                        </div>
                        <h1 class="text-[12pt] font-bold uppercase tracking-wide">PROPOSAL</h1>
                        <p class="text-[11.5pt] font-bold uppercase">
                            PROGRAM MAKAN BERGIZI GRATIS TAHUN {{ selectedYear }}
                        </p>
                        <p class="text-[11pt]">
                            Pihak penerima Bantuan Pemerintah {{ identitas.pihak_penerima || "...................................." }}
                        </p>
                    </div>

                    <div class="text-center font-bold uppercase mb-5">
                        <p>BAB I</p>
                        <p>PENDAHULUAN</p>
                    </div>

                    <div class="space-y-3 text-justify">
                        <h2 class="font-bold uppercase">1.1. LATAR BELAKANG</h2>
                        <p class="indent-8">
                            Masalah gizi buruk masih menjadi tantangan besar di berbagai daerah, terutama di desa terpencil yang memiliki akses terbatas terhadap makanan bergizi. Kondisi ini dapat berdampak negatif pada kesehatan dan perkembangan anak-anak serta produktivitas masyarakat. Oleh karena itu, diperlukan langkah nyata untuk memberikan akses makanan untuk perbaikan bergizi kepada Penerima Manfaat sekaligus meningkatkan kesadaran akan pentingnya pola makan sehat, disamping itu juga untuk mengurangi angka kemiskinan serta peningkatan ekonomi lokal.
                        </p>
                        <p class="indent-8">
                            Indonesia menghadapi berbagai tantangan permasalahan gizi yaitu <em>stunting</em>, <em>wasting</em> dan obesitas, salah satunya adalah prevalensi stunting yang tinggi akibat kekurangan gizi kronis. Data dari Kementerian Kesehatan menunjukkan bahwa anak-anak di bawah usia lima tahun di beberapa wilayah mengalami kekurangan gizi, yang berdampak pada tingkat kecerdasan dan daya saing mereka di masa depan. Program intervensi yang terfokus pada penyediaan makanan bergizi menjadi solusi yang mendesak untuk diterapkan.
                        </p>
                        <p class="indent-8">
                            Selain itu, akses makanan sehat sangat mahal serta kesadaran masyarakat tentang pentingnya pola makan sehat masih rendah. Banyak keluarga, terutama di wilayah pedesaan, belum memahami pentingnya asupan makanan bergizi untuk menunjang kesehatan. Hal ini diperparah oleh keterbatasan ekonomi yang membuat sebagian besar keluarga hanya mampu menyediakan makanan pokok tanpa memikirkan kandungan nutrisinya.
                        </p>
                    </div>
                </article>

                <!-- HALAMAN 2 (A4 PORTRAIT): BAB I LANJUTAN + 1.2 TUJUAN -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.6]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-4">Halaman 2 • A4 Portrait</div>

                    <div class="space-y-3 text-justify mb-8">
                        <p class="indent-8">
                            Program ini dirancang untuk memberikan dampak jangka pendek dan jangka panjang. Dalam jangka pendek, diharapkan masyarakat dapat merasakan manfaat langsung dari makanan bergizi yang disediakan. Dalam jangka panjang, program ini bertujuan untuk meningkatkan kualitas hidup masyarakat melalui edukasi berkelanjutan tentang pentingnya pola makan yang sehat.
                        </p>
                    </div>

                    <div class="space-y-2 text-justify">
                        <h2 class="font-bold uppercase">1.2. TUJUAN</h2>
                        <p>Program ini bertujuan untuk:</p>
                        <ol class="list-decimal pl-7 space-y-2">
                            <li>
                                Memberikan makanan bergizi secara gratis kepada kelompok penerima manfaat sesuai dengan Peraturan Presiden Nomor 115 Tahun 2025 tentang Tata Kelola Penyelenggaraan Program Makan Bergizi Gratis dengan target sesuai dengan Peraturan Badan Gizi Nasional Republik Indonesia Nomor 5 Tahun 2025 tentang Rencana Strategi Badan Gizi Nasional Tahun 2025-2029.
                            </li>
                            <li>Meningkatkan kesadaran masyarakat akan pentingnya pola makan sehat.</li>
                            <li>Meningkatkan akses makanan gizi seimbang masyarakat di lokasi sasaran.</li>
                        </ol>
                    </div>
                </article>

                <!-- HALAMAN 3 (A4 PORTRAIT): BAB II PELAKSANAAN KEGIATAN -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.55]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 3 • A4 Portrait</div>

                    <div class="text-center font-bold uppercase mb-5">
                        <p>BAB II</p>
                        <p>PELAKSANAAN KEGIATAN</p>
                    </div>

                    <div class="mb-6">
                        <h2 class="font-bold uppercase mb-1.5">2.1. LOKASI</h2>
                        <p class="mb-2">Kegiatan ini akan dilaksanakan di: <span class="font-semibold">{{ unitSppg?.nama || "-" }}</span></p>
                        <table class="w-full text-[10.5pt]">
                            <tbody>
                                <tr>
                                    <td class="py-0.5 w-36">Alamat</td>
                                    <td class="py-0.5 w-4">:</td>
                                    <td class="py-0.5">{{ unitSppg?.alamat_lengkap || "-" }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5">Desa/Kelurahan</td>
                                    <td class="py-0.5">:</td>
                                    <td class="py-0.5">{{ unitSppg?.desa_kelurahan || "-" }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5">Kecamatan</td>
                                    <td class="py-0.5">:</td>
                                    <td class="py-0.5">{{ unitSppg?.kecamatan || "-" }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5">Kabupaten/Kota</td>
                                    <td class="py-0.5">:</td>
                                    <td class="py-0.5">{{ unitSppg?.kabupaten || "-" }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5">Provinsi</td>
                                    <td class="py-0.5">:</td>
                                    <td class="py-0.5">{{ unitSppg?.provinsi || "-" }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div>
                        <h2 class="font-bold uppercase mb-1.5">2.2. PENERIMA MANFAAT</h2>
                        <p class="text-[10.5pt] text-justify mb-3">
                            (Diisi sesuai dengan jumlah penerima manfaat yang akan dilayani di sekitar SPPG, dengan radius jarak tempuh maksimal 30 menit. Untuk menjaga mutu dan keamanan pangan, makanan yang telah diporsikan wajib dikonsumsi oleh penerima manfaat maksimal 4 (empat) jam dan 2 (dua) jam untuk balita 6-11 bulan setelah diproduksi. Menetapkan jumlah penerima manfaat hasil sinkronisasi sesuai kategori:
                        </p>

                        <table class="w-full border-collapse border border-slate-800 text-[10pt]">
                            <thead>
                                <tr>
                                    <th class="border border-slate-800 px-2.5 py-1.5 w-12 text-center">NO</th>
                                    <th class="border border-slate-800 px-2.5 py-1.5 text-left">JENIS KELOMPOK PENERIMA MANFAAT</th>
                                    <th class="border border-slate-800 px-2.5 py-1.5 w-28 text-center">JUMLAH</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="3" class="border border-slate-800 px-2.5 py-1 font-semibold">Kelompok Peserta Didik</td>
                                </tr>
                                <tr v-for="row in penerimaManfaatSummary.filter((r) => r.group === 'Kelompok Peserta Didik')" :key="row.no">
                                    <td class="border border-slate-800 px-2.5 py-1 text-center">{{ row.no }}.</td>
                                    <td class="border border-slate-800 px-2.5 py-1">{{ row.label }}</td>
                                    <td class="border border-slate-800 px-2.5 py-1 text-right">{{ formatNumber(row.jumlah) }}</td>
                                </tr>
                                <tr>
                                    <td colspan="3" class="border border-slate-800 px-2.5 py-1 font-semibold">Kelompok Non Peserta Didik</td>
                                </tr>
                                <tr v-for="row in penerimaManfaatSummary.filter((r) => r.group === 'Kelompok Non Peserta Didik')" :key="row.no">
                                    <td class="border border-slate-800 px-2.5 py-1 text-center">{{ row.no }}.</td>
                                    <td class="border border-slate-800 px-2.5 py-1">{{ row.label }}</td>
                                    <td class="border border-slate-800 px-2.5 py-1 text-right">{{ formatNumber(row.jumlah) }}</td>
                                </tr>
                                <tr class="font-bold bg-slate-50">
                                    <td colspan="2" class="border border-slate-800 px-2.5 py-1.5 text-right">TOTAL PENERIMA MANFAAT</td>
                                    <td class="border border-slate-800 px-2.5 py-1.5 text-right">{{ formatNumber(totalPenerimaManfaat) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </article>

                <!-- HALAMAN 4 (A4 PORTRAIT): BAB III PROFIL ORGANISASI -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.6]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 4 • A4 Portrait</div>

                    <div class="text-center font-bold uppercase mb-5">
                        <p>BAB III</p>
                        <p>PROFIL ORGANISASI</p>
                    </div>

                    <div class="space-y-4 text-justify">
                        <div>
                            <h2 class="font-bold uppercase mb-1">3.1. VISI</h2>
                            <p class="pl-6">Mewujudkan masyarakat sehat dan sejahtera melalui pola makan bergizi.</p>
                        </div>

                        <div>
                            <h2 class="font-bold uppercase mb-1">3.2. MISI</h2>
                            <ol class="list-decimal pl-9 space-y-1">
                                <li>Memberikan makanan bergizi kepada penerima manfaat (peserta didik, non peserta didik) untuk program makan bergizi gratis</li>
                                <li>Menyediakan edukasi tentang pentingnya makanan beragam, bergizi seimbang dan keamanan pangan.</li>
                                <li>Bekerja sama dengan berbagai pihak untuk mendukung keberlanjutan program.</li>
                            </ol>
                        </div>

                        <div>
                            <h2 class="font-bold uppercase mb-1">3.3. PROGRAM KERJA</h2>
                            <p class="mb-1">Pihak penerima bantuan pemerintah memiliki beberapa program kerja, termasuk:</p>
                            <ol class="list-decimal pl-9 space-y-1">
                                <li>Penyiapan SPPG makan bergizi gratis.</li>
                                <li>Penyediaan makanan bergizi gratis.</li>
                                <li>Pemantauan dan evaluasi program makan bergizi gratis.</li>
                            </ol>
                        </div>

                        <div>
                            <h2 class="font-bold uppercase mb-1">3.4. KEGIATAN</h2>
                            <ol class="list-decimal pl-9 space-y-1.5">
                                <li>Nama Kegiatan: Program Makan Bergizi Gratis.</li>
                                <li>Bentuk Kegiatan: Penyediaan makanan bergizi secara gratis kepada kelompok penerima manfaat, disertai dengan edukasi singkat tentang pola makan sehat.</li>
                                <li>Dasar Pemikiran: Gizi yang baik merupakan fondasi untuk kesehatan dan produktivitas kelompok penerima manfaat. Memberikan akses makanan bergizi seimbang dapat membantu mengatasi masalah gizi buruk secara langsung.</li>
                                <li>Tujuan Kegiatan: Meningkatkan status gizi penerima manfaat dan kesadaran tentang pentingnya pola makan sehat.</li>
                                <li>
                                    Pelaksanaan Kegiatan
                                    <div class="pl-4 mt-1 space-y-1">
                                        <p>
                                            a) Lokasi: {{ unitSppg?.alamat_lengkap || "-" }}, Desa {{ unitSppg?.desa_kelurahan || "-" }}, Kecamatan {{ unitSppg?.kecamatan || "-" }}, Kabupaten/Kota {{ unitSppg?.kabupaten || "-" }}, Provinsi {{ unitSppg?.provinsi || "-" }}.
                                        </p>
                                        <p>
                                            b) Penerima Manfaat: Peserta didik Satuan Pendidikan dari semua jenjang pendidikan, Pendidik, Tenaga Kependidikan, Ibu hamil (bumil), ibu menyusui (busui), dan anak balita (usia 6-59 bulan) sebanyak {{ formatNumber(totalPenerimaManfaat) }} orang.
                                        </p>
                                    </div>
                                </li>
                            </ol>
                        </div>
                    </div>
                </article>

                <!-- HALAMAN 5 (A4 PORTRAIT): BAB IV STRUKTUR ORGANISASI -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.7]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 5 • A4 Portrait</div>

                    <div class="text-center font-bold uppercase mb-6">
                        <p>BAB IV</p>
                        <p>STRUKTUR ORGANISASI</p>
                    </div>

                    <p class="mb-4">Struktur organisasi yang terlibat dalam pelaksanaan program ini adalah:</p>
                    <table class="w-full text-[11pt]">
                        <tbody>
                            <tr v-for="(item, idx) in strukturDefault" :key="item.key || idx">
                                <td class="py-1.5 w-8 align-top">{{ idx + 1 }}.</td>
                                <td class="py-1.5 w-[52%] align-top">{{ item.label }}</td>
                                <td class="py-1.5 w-4 align-top">:</td>
                                <td class="py-1.5 font-medium align-top">{{ item.nama || "-" }}</td>
                            </tr>
                        </tbody>
                    </table>
                </article>

                <!-- HALAMAN 6 (A4 LANDSCAPE): BAB V RINCIAN BIAYA OPERASIONAL -->
                <article class="mx-auto w-[297mm] min-w-[297mm] min-h-[210mm] bg-white border border-slate-300 p-[16mm] text-slate-900 font-serif text-[10pt] leading-[1.45]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 6 • A4 Landscape</div>

                    <div class="text-center font-bold uppercase text-[11pt] mb-4">
                        <p>BAB V</p>
                        <p>RINCIAN BIAYA OPERASIONAL</p>
                    </div>

                    <table class="w-full border-collapse border border-slate-800 text-[9.5pt]">
                        <thead>
                            <tr>
                                <th class="border border-slate-800 px-2.5 py-2 w-10 text-center">No</th>
                                <th class="border border-slate-800 px-2.5 py-2 w-52 text-left">Kebutuhan</th>
                                <th class="border border-slate-800 px-2.5 py-2 w-36 text-center">Biaya per hari (Rp)<br />Keterangan</th>
                                <th class="border border-slate-800 px-2.5 py-2 text-center">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in BAB_V_OPERASIONAL_DEFS" :key="item.no">
                                <td class="border border-slate-800 px-2.5 py-1.5 text-center align-top">{{ item.no }}.</td>
                                <td class="border border-slate-800 px-2.5 py-1.5 align-top">{{ item.kebutuhan }}</td>
                                <td class="border border-slate-800 px-2.5 py-1.5 text-right align-top">
                                    {{ operasionalPerPosHarian[item.no] > 0 ? formatNumber(operasionalPerPosHarian[item.no]) : "-" }}
                                </td>
                                <td class="border border-slate-800 px-2.5 py-1.5 text-justify align-top">{{ item.keterangan }}</td>
                            </tr>
                        </tbody>
                    </table>
                </article>

                <!-- HALAMAN 7 (A4 LANDSCAPE): BAB VI RAB TAHUNAN -->
                <article class="mx-auto w-[297mm] min-w-[297mm] min-h-[210mm] bg-white border border-slate-300 p-[16mm] text-slate-900 font-serif text-[9.5pt] leading-[1.4]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">Halaman 7 • A4 Landscape</div>

                    <div class="text-center font-bold uppercase text-[11pt] mb-4">
                        <p>BAB VI</p>
                        <p>RAB (RENCANA ANGGARAN BIAYA) TAHUNAN</p>
                    </div>

                    <div
                        v-if="(rabList || []).length === 0"
                        class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-sans text-amber-800 flex flex-wrap items-center justify-between gap-2"
                    >
                        <span>Belum ada data RAB Bulanan yang disimpan untuk tahun {{ selectedYear }}. Silakan isi pada tab RAB Bulanan &amp; Tahunan.</span>
                        <button
                            type="button"
                            @click="switchTab('rab')"
                            class="px-3 py-1.5 rounded-lg bg-amber-800 text-white font-semibold cursor-pointer"
                        >
                            Buka RAB Bulanan &amp; Tahunan
                        </button>
                    </div>

                    <table class="w-full border-collapse border border-slate-800 text-[9pt] mb-4">
                        <thead>
                            <tr>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">No</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Kebutuhan</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Jumlah paket MBG* (Paket)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Harga Satuan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per hari (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per 2 mingguan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per bulan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Jumlah Biaya s/d 31 Des {{ selectedYear }} (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Keterangan</th>
                            </tr>
                            <tr>
                                <th v-for="col in 9" :key="col" class="border border-slate-800 px-2 py-1 text-center font-normal">
                                    {{ col }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rabTahunanRows" :key="row.no">
                                <td class="border border-slate-800 px-2 py-1.5 text-center align-top">{{ row.no }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 align-top">{{ row.kebutuhan }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ row.jumlahPaket > 0 ? formatNumber(row.jumlahPaket) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ formatNumber(row.hargaSatuan) }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ row.biayaHari > 0 ? formatNumber(row.biayaHari) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ row.biaya2Minggu > 0 ? formatNumber(row.biaya2Minggu) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ row.biayaBulan > 0 ? formatNumber(row.biayaBulan) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ row.biayaTahunan > 0 ? formatNumber(row.biayaTahunan) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 align-top">{{ row.keterangan }}</td>
                            </tr>
                            <tr class="font-bold">
                                <td colspan="4" class="border border-slate-800 px-2 py-1.5 text-center">Total</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(rabTahunanTotals.biayaHari) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(rabTahunanTotals.biaya2Minggu) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(rabTahunanTotals.biayaBulan) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(rabTahunanTotals.biayaTahunan) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5"></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="text-[9.5pt] space-y-1">
                        <p class="font-semibold">Keterangan:</p>
                        <p>*) Diisi sesuai jumlah penerima manfaat yang akan dilayani di sekitar SPPG dengan jarak sekitar 6 km dan/atau dengan jarak tempuh maksimal 30 menit dari lokasi SPPG.</p>
                        <p>**) Biaya Riil: besarannya berdasarkan kebutuhan riil dengan merujuk kepada Harga Eceran tertinggi (HET) perwilayah untuk beras premium, sedangkan bahan baku lainnya merujuk kepada Harga Acuan Pembelian (HAP) di tingkat konsumen.</p>
                        <p>***) Jumlah hari penyaluran efektif per bulan dihitung berdasarkan 5 (lima) hari KBM dalam seminggu dikurangi hari libur nasional dan hari libur kalender akademik, serta hari pembelajaran jarak jauh (jika ada).</p>
                        <p>****) Memasukan sisa uang yang ada dalam Virtual Account sebagai pengurang jumlah anggaran yg diajukan dalam proposal.</p>
                    </div>
                </article>

                <!-- HALAMAN PER BULAN BAB VI (A4 LANDSCAPE - MASING-MASING HALAMAN TERPISAH SESUAI PDF) -->
                <article
                    v-for="(m, mIdx) in rabBulananBreakdown"
                    :key="m.bulan"
                    class="mx-auto w-[297mm] min-w-[297mm] min-h-[210mm] bg-white border border-slate-300 p-[16mm] text-slate-900 font-serif text-[9.5pt] leading-[1.4]"
                >
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-2">
                        Halaman {{ 8 + mIdx }} • A4 Landscape
                    </div>

                    <h3 class="text-[10.5pt] font-normal mb-2">
                        Rencana Anggaran Biaya Bulan {{ m.bulanNama }}
                    </h3>
                    <table class="w-full border-collapse border border-slate-800 text-[9pt] mb-3">
                        <thead>
                            <tr>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">No</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Kebutuhan</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Jumlah paket MBG* (Paket)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Harga Satuan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per hari (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per 2 mingguan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Jumlah hari pelayanan efektif dalam 1 bulan</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Biaya per bulan (Rp)</th>
                                <th class="border border-slate-800 px-2 py-1.5 text-center">Keterangan</th>
                            </tr>
                            <tr>
                                <th v-for="col in 9" :key="col" class="border border-slate-800 px-2 py-1 text-center font-normal">
                                    {{ col }}
                                </th>
                            </tr>
                            <tr>
                                <th class="border border-slate-800 px-2 py-1"></th>
                                <th class="border border-slate-800 px-2 py-1"></th>
                                <th class="border border-slate-800 px-2 py-1"></th>
                                <th class="border border-slate-800 px-2 py-1"></th>
                                <th class="border border-slate-800 px-2 py-1 text-center font-normal">(5)=(3)*(4)</th>
                                <th class="border border-slate-800 px-2 py-1 text-center font-normal">(6)=(5)*12</th>
                                <th class="border border-slate-800 px-2 py-1"></th>
                                <th class="border border-slate-800 px-2 py-1 text-center font-normal">(8)=(7)*(5)</th>
                                <th class="border border-slate-800 px-2 py-1"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in m.rows" :key="r.no">
                                <td class="border border-slate-800 px-2 py-1.5 text-center align-top">{{ r.no }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 align-top">{{ r.kebutuhan }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ r.jumlahPaket > 0 ? formatNumber(r.jumlahPaket) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ formatNumber(r.hargaSatuan) }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ r.biayaHari > 0 ? formatNumber(r.biayaHari) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ r.biaya2Minggu > 0 ? formatNumber(r.biaya2Minggu) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-center align-top">
                                    {{ r.hariEfektif }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right align-top">
                                    {{ r.biayaBulan > 0 ? formatNumber(r.biayaBulan) : "..." }}
                                </td>
                                <td class="border border-slate-800 px-2 py-1.5 align-top">{{ r.keterangan }}</td>
                            </tr>
                            <tr class="font-bold">
                                <td colspan="4" class="border border-slate-800 px-2 py-1.5 text-center">Total</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(m.totalHari) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(m.total2Minggu) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5 text-center"></td>
                                <td class="border border-slate-800 px-2 py-1.5 text-right">{{ formatNumber(m.totalBulan) }}</td>
                                <td class="border border-slate-800 px-2 py-1.5"></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="text-[9pt] space-y-1 pt-1">
                        <p>Catatan :</p>
                        <p>*Jumlah hari pelayanan efektif = {{ m.hariEfektif }} hari</p>
                        <p>Hari pelayanan efektif belum memperhitungkan hari libur nasional dan kalender akademik</p>
                    </div>
                </article>

                <!-- HALAMAN TERAKHIR (A4 PORTRAIT): BAB VII PENUTUP -->
                <article class="mx-auto w-[210mm] min-w-[210mm] min-h-[297mm] bg-white border border-slate-300 p-[20mm] text-slate-900 font-serif text-[11pt] leading-[1.6]">
                    <div class="text-right text-[10px] font-sans text-slate-400 mb-4">
                        Halaman {{ 8 + rabBulananBreakdown.length }} • A4 Portrait
                    </div>

                    <div class="text-center font-bold uppercase mb-8">
                        <p>BAB VII</p>
                        <p>PENUTUP</p>
                    </div>

                    <p class="mb-4">Program ini diharapkan bermanfaat bagi masyarakat. Informasi lebih lanjut:</p>

                    <table class="w-full max-w-xl text-[11pt] mb-12">
                        <tbody>
                            <tr>
                                <td class="py-1 w-56 font-bold">
                                    {{ identitas.is_perseorangan ? "Nama Mitra" : "Nama Yayasan" }}
                                </td>
                                <td class="py-1 w-4">:</td>
                                <td class="py-1">{{ identitas.nama_yayasan || "-" }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 font-bold">
                                    {{ identitas.is_perseorangan ? "Nomor Rekening" : "Nomor Rekening Yayasan" }}
                                </td>
                                <td class="py-1">:</td>
                                <td class="py-1">{{ identitas.nomor_rekening_yayasan || "-" }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 font-bold">NPWP</td>
                                <td class="py-1">:</td>
                                <td class="py-1">{{ identitas.npwp || "-" }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 font-bold">Nomor HP contact person</td>
                                <td class="py-1">:</td>
                                <td class="py-1">{{ identitas.contact_person || "-" }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="grid grid-cols-2 gap-10 mb-14">
                        <div>
                            <p class="invisible" aria-hidden="true">&nbsp;</p>
                            <p>{{ identitas.is_perseorangan ? "Perwakilan Mitra" : "Perwakilan Yayasan" }}</p>
                            <div class="h-24"></div>
                            <p>({{ identitas.perwakilan_yayasan || "...................................." }})</p>
                        </div>
                        <div>
                            <p>{{ identitas.tempat_ttd || "................" }}, {{ formatTanggalIndo(identitas.tanggal_ttd) }}</p>
                            <p>Kepala SPPG</p>
                            <div class="h-24"></div>
                            <p>({{ identitas.kepala_sppg_nama || "...................................." }})</p>
                        </div>
                    </div>

                    <div>
                        <p>
                            {{
                                identitas.is_perseorangan
                                    ? `Mitra ${identitas.nama_yayasan || "...................."}`
                                    : /^yayasan\b/i.test(identitas.nama_yayasan || "")
                                        ? identitas.nama_yayasan
                                        : `Yayasan ${identitas.nama_yayasan || "...................."}`
                            }}
                        </p>
                        <p>{{ identitas.is_perseorangan ? "(Pimpinan Mitra)" : "(Ketua Yayasan)" }}</p>
                        <div class="h-24 flex items-center">
                            <div class="w-16 h-11 border border-dashed border-slate-300 text-slate-400/70 text-[8pt] flex items-center justify-center rounded select-none">
                                Materai
                            </div>
                        </div>
                        <p>({{ identitas.ketua_yayasan || "...................................." }})</p>
                    </div>
                </article>
                </div>
                </div>
            </div>

            <!-- TAB 2: RAB BULANAN & TAHUNAN (DARI KEUANGAN > PERENCANAAN) -->
            <div v-if="currentTab === 'rab'" class="space-y-6">
                <KeuanganRabTab
                    :rab-list="rabList"
                    :selected-year="selectedYear"
                    :pejabat-sppg="pejabatSppg"
                    :rekening-utama="rekeningUtama"
                    :kop-dokumen="kopDokumen"
                    :auto-operasional="autoOperasional"
                    :unit-sppg="unitSppg"
                    :stats="stats"
                    :kelompok-list="kelompokList"
                    :format-rupiah="formatRupiah"
                    store-route-name="proposal.rab.store"
                    year-route-name="proposal.index"
                    :year-route-params="{ tab: 'rab' }"
                    :tahunan-mode="rabTahunanMode"
                    @update:tahunan-mode="setRabTahunanMode"
                />

                <!-- Ringkasan Hasil RAB Tahunan yang Digunakan di Proposal (BAB VI) -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                Hasil RAB Tahunan {{ selectedYear }} (Digunakan di Proposal BAB VI)
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Akumulasi otomatis dari {{ rabBulananBreakdown.length }} bulan RAB yang sudah tersimpan pada tahun {{ selectedYear }}.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                            <div class="inline-flex rounded-lg border border-slate-300 bg-slate-100 p-0.5 text-xs font-semibold">
                                <button
                                    type="button"
                                    @click="setRabTahunanMode('terakhir')"
                                    :class="[
                                        'px-2.5 py-1.5 rounded-md transition-colors cursor-pointer',
                                        rabTahunanMode === 'terakhir'
                                            ? 'bg-white text-slate-900 shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Bulan Terakhir
                                </button>
                                <button
                                    type="button"
                                    @click="setRabTahunanMode('rata2')"
                                    :class="[
                                        'px-2.5 py-1.5 rounded-md transition-colors cursor-pointer',
                                        rabTahunanMode === 'rata2'
                                            ? 'bg-white text-slate-900 shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Rata-rata
                                </button>
                            </div>
                            <button
                                type="button"
                                @click="switchTab('dokumen')"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer"
                            >
                                <BookOpen class="h-3.5 w-3.5 shrink-0" />
                                <span>Lihat di Dokumen Proposal</span>
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse border border-slate-300 text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-800">
                                    <th class="border border-slate-300 px-2.5 py-2 w-10 text-center">No</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-left">Kebutuhan</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Rerata Paket MBG</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Harga Satuan (Rp)</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Biaya / Hari (Rp)</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Biaya 2 Mingguan (Rp)</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Biaya / Bulan (Rp)</th>
                                    <th class="border border-slate-300 px-2.5 py-2 text-right">Jumlah Biaya s/d 31 Des {{ selectedYear }} (Rp)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in rabTahunanRows" :key="row.no" class="hover:bg-slate-50/60">
                                    <td class="border border-slate-300 px-2.5 py-2 text-center">{{ row.no }}</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-slate-800">{{ row.kebutuhan }}</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">
                                        {{ row.jumlahPaket > 0 ? formatNumber(row.jumlahPaket) : "-" }}
                                    </td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">
                                        {{ formatNumber(row.hargaSatuan) }}
                                    </td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">
                                        {{ row.biayaHari > 0 ? formatNumber(row.biayaHari) : "-" }}
                                    </td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">
                                        {{ row.biaya2Minggu > 0 ? formatNumber(row.biaya2Minggu) : "-" }}
                                    </td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">
                                        {{ row.biayaBulan > 0 ? formatNumber(row.biayaBulan) : "-" }}
                                    </td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono font-semibold text-slate-900">
                                        {{ row.biayaTahunan > 0 ? formatNumber(row.biayaTahunan) : "-" }}
                                    </td>
                                </tr>
                                <tr class="bg-slate-100 font-bold text-slate-900">
                                    <td colspan="4" class="border border-slate-300 px-2.5 py-2 text-center">Total</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">{{ formatNumber(rabTahunanTotals.biayaHari) }}</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">{{ formatNumber(rabTahunanTotals.biaya2Minggu) }}</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono">{{ formatNumber(rabTahunanTotals.biayaBulan) }}</td>
                                    <td class="border border-slate-300 px-2.5 py-2 text-right font-mono text-blue-700">{{ formatNumber(rabTahunanTotals.biayaTahunan) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
