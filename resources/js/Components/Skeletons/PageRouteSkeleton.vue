<script setup>
import { computed } from "vue";
import AsetDigitalSkeleton from "@/Components/AsetDigitalSkeleton.vue";
import DashboardSkeleton from "@/Components/Skeletons/DashboardSkeleton.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import WorkOrderSkeleton from "@/Components/Skeletons/WorkOrderSkeleton.vue";
import GiziSkeleton from "@/Components/Skeletons/GiziSkeleton.vue";
import KeuanganSkeleton from "@/Components/Skeletons/KeuanganSkeleton.vue";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import PublicAuthSkeleton from "@/Components/Skeletons/PublicAuthSkeleton.vue";

const props = defineProps({
    targetPath: {
        type: String,
        default: "",
    },
    targetSearch: {
        type: String,
        default: "",
    },
    componentName: {
        type: String,
        default: "",
    },
    activeTab: {
        type: String,
        default: "",
    },
});

const normalizedPath = computed(() => {
    const raw = (props.targetPath || "/").toLowerCase().replace(/\/+$/, "") || "/";
    return raw;
});

const searchTab = computed(() => {
    if (props.activeTab) return props.activeTab;
    try {
        const params = new URLSearchParams(props.targetSearch || "");
        return params.get("tab") || "";
    } catch {
        return "";
    }
});

const resolvedSpec = computed(() => {
    const path = normalizedPath.value;
    const comp = props.componentName || "";

    // 1. Aset Digital
    if (path.startsWith("/aset-digital") || comp.startsWith("AsetDigital/")) {
        const tabFromPath = path.split("/")[2] || searchTab.value || "logo";
        return { kind: "aset", isLogoTab: tabFromPath === "logo" };
    }

    // 2. Dashboard
    if (path === "/dashboard" || comp.startsWith("Dashboard/")) {
        return { kind: "dashboard", activeTab: searchTab.value || "overview" };
    }

    // 3. Penerima Manfaat & Kategori KPM (/data-master/... & /laporan-pm/...)
    if (
        path === "/data-master/penerima-manfaat/create" ||
        /^\/data-master\/penerima-manfaat\/[^/]+\/edit/.test(path) ||
        path === "/penerima-manfaat/create" ||
        /^\/penerima-manfaat\/[^/]+\/edit/.test(path) ||
        comp === "DataMaster/PenerimaManfaat/Create" ||
        comp === "DataMaster/PenerimaManfaat/Edit"
    ) {
        return { kind: "master", variant: "penerima-manfaat-form" };
    }
    if (
        path.startsWith("/laporan-pm/rekap-distribusi") ||
        path.startsWith("/laporan-penyaluran/rekap-distribusi") ||
        path.startsWith("/penerima-manfaat/rekap-distribusi") ||
        comp === "Laporan/Penyaluran/RekapDistribusi"
    ) {
        return { kind: "master", variant: "rekap-matrix" };
    }
    if (
        path.startsWith("/laporan-pm/pembayaran-insentif") ||
        path.startsWith("/laporan-penyaluran/pembayaran-insentif") ||
        path.startsWith("/penerima-manfaat/pembayaran-insentif") ||
        comp === "Laporan/Penyaluran/PembayaranInsentif"
    ) {
        return { kind: "master", variant: "pembayaran-gaji" };
    }
    if (
        path.startsWith("/data-master/penerima-manfaat/kategori-kpm") ||
        path.startsWith("/data-master/kategori-kpm") ||
        path.startsWith("/penerima-manfaat/kategori-kpm") ||
        comp === "DataMaster/PenerimaManfaat/KategoriKpm"
    ) {
        return { kind: "master", variant: "kategori-kpm" };
    }
    if (
        path.startsWith("/data-master/penerima-manfaat/daftar-bnba") ||
        path.startsWith("/data-master/daftar-bnba") ||
        path.startsWith("/data-master/penerima-manfaat/bnba") ||
        path.startsWith("/penerima-manfaat/bnba") ||
        comp === "DataMaster/PenerimaManfaat/BnbaIndex"
    ) {
        return { kind: "master", variant: "daftar-bnba" };
    }
    if (path.startsWith("/data-master/daftar-kpm") || path.startsWith("/data-master/penerima-manfaat") || path.startsWith("/penerima-manfaat") || comp.startsWith("DataMaster/PenerimaManfaat/")) {
        return { kind: "master", variant: "penerima-manfaat" };
    }

    // 4. Work Order
    if (path.startsWith("/work-order/daftar") || comp === "WorkOrder/Daftar") {
        return { kind: "work-order", variant: "daftar" };
    }
    if (path.startsWith("/work-order") || comp.startsWith("WorkOrder/")) {
        return { kind: "work-order", variant: "perencanaan" };
    }

    // 5. Gizi
    if (path.startsWith("/gizi") || comp.startsWith("Gizi/")) {
        const sub = path.split("/")[2] || searchTab.value || "database-pangan";
        return { kind: "gizi", activeTab: sub };
    }

    // 6. Kas & Bank, Proposal, Persuratan
    if (path.startsWith("/data-master/kas-bank") || path.startsWith("/kas-bank") || comp.startsWith("DataMaster/KasBank/")) {
        return { kind: "master", variant: "kas-bank" };
    }
    if (path.startsWith("/data-master/proposal") || path.startsWith("/proposal") || comp.startsWith("DataMaster/Proposal")) {
        return { kind: "keuangan", activeTab: "rab" };
    }
    if (path.startsWith("/persuratan") || comp.startsWith("Persuratan/")) {
        return { kind: "master", variant: "table-standard" };
    }

    // 7. Keuangan & Laporan Keuangan
    if (path.startsWith("/laporan-keuangan") || comp.startsWith("Laporan/Keuangan/")) {
        const sub = path.includes("harian") ? "laporan-harian" : "laporan-periodik";
        return { kind: "keuangan", activeTab: sub };
    }
    if (path.startsWith("/keuangan") || comp.startsWith("Keuangan/")) {
        const parts = path.split("/").filter(Boolean);
        let sub = searchTab.value || "transaksi";
        if (parts[1] === "pembelanjaan") {
            if (parts[2] === "bahan-baku") sub = "bp-bahan-baku";
            else if (parts[2] === "operasional") sub = "bp-operasional";
            else if (parts[2] === "insentif-fasilitas") sub = "bp-fasilitas";
        } else if (parts[1] === "pencatatan-transaksi") {
            sub = "transaksi";
        } else if (parts[1] === "penyesuaian-kas") {
            sub = "penyesuaian";
        } else if (parts[1]) {
            sub = parts[1];
        }
        return { kind: "keuangan", activeTab: sub };
    }

    // 8. Supplier & Petugas
    if (path.startsWith("/data-master/supplier") || path.startsWith("/supplier") || comp.startsWith("DataMaster/Supplier/")) {
        return { kind: "master", variant: "supplier" };
    }
    if (
        path.startsWith("/laporan-petugas/rekap-kehadiran") ||
        path.startsWith("/laporan-petugas/kehadiran") ||
        path.startsWith("/laporan-petugas/rekap-bonus") ||
        path.startsWith("/petugas/rekap-kehadiran") ||
        path.startsWith("/petugas/kehadiran") ||
        path.startsWith("/petugas/rekap-bonus") ||
        comp === "Laporan/Petugas/RekapKehadiran" ||
        comp === "Laporan/Petugas/RekapBonus"
    ) {
        return { kind: "master", variant: "rekap-matrix" };
    }
    if (path.startsWith("/laporan-petugas/pembayaran-gaji") || path.startsWith("/petugas/pembayaran-gaji") || comp === "Laporan/Petugas/PembayaranGaji") {
        return { kind: "master", variant: "pembayaran-gaji" };
    }
    if (path.startsWith("/data-master/petugas") || path.startsWith("/petugas") || comp.startsWith("DataMaster/Petugas/")) {
        return { kind: "master", variant: "petugas" };
    }

    // 9. Label Kemasan, Residu, Penerimaan, Keamanan, Surat, Laporan, Periode, Petunjuk
    if (path.startsWith("/label-kemasan") || path.startsWith("/label") || comp.startsWith("LabelKemasan/")) {
        return { kind: "operational", variant: "label" };
    }
    if (path.startsWith("/laporan-residu") || path.startsWith("/residu") || comp.startsWith("Laporan/Residu/")) {
        return { kind: "operational", variant: "residu" };
    }
    if (path.startsWith("/lapor-penerimaan") || comp === "Penerimaan/PublicForm") {
        return { kind: "public-auth", variant: "penerimaan-public-form" };
    }
    if (path.startsWith("/penerimaan") || comp.startsWith("Penerimaan/")) {
        return { kind: "operational", variant: "penerimaan" };
    }
    if (path.startsWith("/lapor-keamanan") || comp === "Keamanan/PublicForm") {
        return { kind: "public-auth", variant: "keamanan-public-form" };
    }
    if (path.startsWith("/monitoring-keamanan") || comp === "Keamanan/PublicMonitoring") {
        return { kind: "public-auth", variant: "keamanan-public-monitoring" };
    }
    if (comp === "Keamanan/LinkBerubah") {
        return { kind: "public-auth", variant: "link-berubah" };
    }
    if (path.startsWith("/keamanan") || comp.startsWith("Keamanan/")) {
        return { kind: "operational", variant: "keamanan" };
    }
    if (path.startsWith("/laporan-gizi") || comp.startsWith("Laporan/Gizi/")) {
        return { kind: "master", variant: "table-standard" };
    }
    if (
        path.startsWith("/laporan-umum/mingguan") ||
        path.startsWith("/laporan/mingguan") ||
        path.startsWith("/laporan/laporan-mingguan") ||
        comp === "Laporan/Umum/Mingguan"
    ) {
        return { kind: "operational", variant: "laporan-mingguan" };
    }
    if (path.startsWith("/laporan-umum") || path.startsWith("/laporan/") || path === "/laporan" || comp.startsWith("Laporan/Umum/")) {
        return { kind: "operational", variant: "laporan-harian" };
    }
    if (path.startsWith("/data-master/periode") || path.startsWith("/periode") || comp.startsWith("DataMaster/Periode/")) {
        return { kind: "master", variant: "periode" };
    }
    if (path.startsWith("/petunjuk") || path.startsWith("/sop") || comp.startsWith("Petunjuk/") || comp.startsWith("Sop/")) {
        return { kind: "operational", variant: "petunjuk" };
    }

    // 10. Admin & Pengaturan
    if (path.startsWith("/admin/pengguna") || path.startsWith("/admin/sppg") || comp.startsWith("Admin/Pengguna") || comp.startsWith("Admin/Sppg")) {
        return { kind: "master", variant: "admin-pengguna" };
    }
    if (path.startsWith("/admin/pengaturan/hak-akses") || comp === "Admin/Pengaturan/HakAkses") {
        return { kind: "master", variant: "table-standard" };
    }
    if (path.startsWith("/admin/paket-langganan") || path.startsWith("/admin/pengaturan/paket-langganan") || comp === "Admin/Pengaturan/PaketLangganan") {
        return { kind: "operational", variant: "layanan" };
    }
    if (path.startsWith("/cadangkan-pulihkan") || path.startsWith("/admin/pengaturan/cadangkan-pulihkan") || path.startsWith("/admin/pengaturan/backup-restore") || comp === "Pengaturan/BackupRestore") {
        return { kind: "master", variant: "backup-restore" };
    }
    if (path.startsWith("/admin/pengaturan/layanan") || path.startsWith("/pengaturan/layanan") || path.startsWith("/layanan") || comp.startsWith("Pengaturan/Layanan")) {
        return { kind: "operational", variant: "layanan" };
    }

    // 11. Welcome & Auth
    if (path === "/" || comp === "Welcome") {
        return { kind: "public-auth", variant: "welcome" };
    }
    if (path.startsWith("/paket-langganan") || comp === "Auth/PaketLangganan") {
        return { kind: "public-auth", variant: "paket-langganan" };
    }
    if (path.startsWith("/onboarding") || comp === "Auth/Onboarding") {
        return { kind: "public-auth", variant: "onboarding" };
    }
    if (comp.startsWith("Auth/") || ["/login", "/register", "/forgot-password", "/verify-email", "/confirm-password"].some((p) => path.startsWith(p)) || path.startsWith("/reset-password")) {
        return { kind: "public-auth", variant: "auth-card" };
    }

    return { kind: "master", variant: "table-standard" };
});
</script>

<template>
    <AsetDigitalSkeleton v-if="resolvedSpec.kind === 'aset'" :is-logo-tab="resolvedSpec.isLogoTab" />
    <DashboardSkeleton v-else-if="resolvedSpec.kind === 'dashboard'" :active-tab="resolvedSpec.activeTab" />
    <WorkOrderSkeleton v-else-if="resolvedSpec.kind === 'work-order'" :variant="resolvedSpec.variant" />
    <GiziSkeleton v-else-if="resolvedSpec.kind === 'gizi'" :active-tab="resolvedSpec.activeTab" />
    <KeuanganSkeleton v-else-if="resolvedSpec.kind === 'keuangan'" :active-tab="resolvedSpec.activeTab" />
    <OperationalSkeleton v-else-if="resolvedSpec.kind === 'operational'" :variant="resolvedSpec.variant" />
    <PublicAuthSkeleton v-else-if="resolvedSpec.kind === 'public-auth'" :variant="resolvedSpec.variant" />
    <DataMasterSkeleton v-else :variant="resolvedSpec.variant" />
</template>
