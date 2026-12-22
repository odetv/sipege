<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useToast } from "@/Services/toast";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import {
    DatabaseBackup,
    Database,
    ShieldCheck,
    Archive,
    Clock,
    CalendarClock,
    RotateCcw,
    Download,
    Trash2,
    Search,
    Filter,
    HardDrive,
    Cloud,
    UploadCloud,
    FileCode2,
    FileArchive,
    CheckCircle2,
    AlertTriangle,
    Settings2,
    Lock,
    FileCheck,
    RefreshCw,
    X,
    FolderKanban,
    Loader2,
    Layers,
    Eye,
    Table,
    Image as ImageIcon,
    Activity,
    MoreHorizontal,
} from "lucide-vue-next";

const props = defineProps({
    unitSppg: {
        type: Object,
        default: () => ({}),
    },
    allUnitsSppg: {
        type: Array,
        default: () => [],
    },
    isSuperAdmin: {
        type: Boolean,
        default: false,
    },
    summary: {
        type: Object,
        default: () => ({}),
    },
    backupHistory: {
        type: Array,
        default: () => [],
    },
    scheduleConfig: {
        type: Object,
        default: () => ({}),
    },
    storageUsage: {
        type: Object,
        default: () => ({}),
    },
    activeTasks: {
        type: Array,
        default: () => [],
    },
});

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

// Active Tab State: hanya 'riwayat' dan 'penjadwalan'
const activeTab = ref("riwayat");

// Filter & Search State
const searchQuery = ref("");
const filterAktivitas = ref("semua"); // 'semua' | 'cadangan' | 'pemulihan'
const filterTipe = ref("semua");

// Modal Cadangkan (Buat Cadangan Baru)
const isCreateModalOpen = ref(false);
const formBackup = ref({
    lingkup: "full", // 'full' | 'database' | 'media'
    format_kompresi: "zip", // 'zip' | 'tar_gz'
    cakupan_unit: props.unitSppg?.id ? "unit" : "platform", // 'unit' | 'platform' (Semua SPPG)
    gunakan_enkripsi: false,
    kata_sandi: "",
    catatan: "",
});

const capturedUnitsForBackup = computed(() => {
    const all = Array.isArray(props.allUnitsSppg) ? props.allUnitsSppg : [];
    if (formBackup.value.cakupan_unit === "platform" || !props.unitSppg?.id) {
        return all;
    }
    const current = all.find((u) => Number(u.id) === Number(props.unitSppg.id));
    if (current) {
        return [current];
    }
    return props.unitSppg?.id
        ? [
              {
                  id: props.unitSppg.id,
                  id_sppg: props.unitSppg.id_sppg,
                  nama: props.unitSppg.nama || "Unit SPPG Aktif",
                  status: props.unitSppg.status || null,
                  wilayah: "",
              },
          ]
        : [];
});

watch(
    () => formBackup.value.gunakan_enkripsi,
    (enabled) => {
        if (enabled && formBackup.value.format_kompresi !== "zip") {
            formBackup.value.format_kompresi = "zip";
        }
    }
);
watch(
    () => formBackup.value.format_kompresi,
    (fmt) => {
        if (fmt !== "zip" && formBackup.value.gunakan_enkripsi) {
            formBackup.value.gunakan_enkripsi = false;
            formBackup.value.kata_sandi = "";
        }
    }
);

// Modal Pulihkan (Unggah Arsip Eksternal - Wajib 2 Langkah: Validasi Ketat lalu Pulihkan)
const isUploadRestoreModalOpen = ref(false);
const externalRestoreFile = ref(null);
const externalFileInputRef = ref(null);
const isDraggingArchive = ref(false);
const externalRestorePassword = ref("");
const externalRestoreConfirmInput = ref("");
const dryRunResult = ref(null);
const dryRunError = ref(null);

watch(externalRestorePassword, () => {
    dryRunResult.value = null;
    dryRunError.value = null;
    externalRestoreConfirmInput.value = "";
});

// Form Penjadwalan (Default: Manual / false)
const formJadwal = ref({
    auto_backup: props.scheduleConfig?.auto_backup ?? false,
    frekuensi: props.scheduleConfig?.frekuensi ?? "harian",
    jam_eksekusi: props.scheduleConfig?.jam_eksekusi ?? "01:00",
    retensi_hari: props.scheduleConfig?.retensi_hari ?? 14,
    simpan_cloud: props.summary?.is_cloud_active ?? props.scheduleConfig?.simpan_cloud ?? false,
    tipe_default: props.scheduleConfig?.tipe_default ?? "full",
});

// Operational & Modal States
const isRestoreModalOpen = ref(false);
const selectedBackupForRestore = ref(null);
const restoreConfirmationInput = ref("");
const restorePasswordInput = ref("");
const modalInspectResult = ref(null);
const modalInspectError = ref(null);
watch(restorePasswordInput, () => {
    modalInspectResult.value = null;
    modalInspectError.value = null;
});
const toast = useToast();
const isBusy = ref(false);
const lastOperationReport = ref(null);

// Modal Detail Log Pemulihan
const isRestoreLogDetailOpen = ref(false);
const selectedRestoreLog = ref(null);

// Modal Aksi Baris Riwayat & Modal Konfirmasi Hapus
const isRowActionModalOpen = ref(false);
const selectedRowActionItem = ref(null);
const isDeleteModalOpen = ref(false);
const selectedItemToDelete = ref(null);

// Preview Modal States (untuk arsip cadangan)
const isPreviewModalOpen = ref(false);
const selectedPreviewItem = ref(null);
const previewData = ref(null);
const previewLoading = ref(false);
const previewError = ref(null);
const previewTab = ref("tables");
const previewTableSearch = ref("");
const previewMediaSearch = ref("");
const previewPasswordInput = ref("");

// Background Task Tracking States
const trackedTasks = ref([...(props.activeTasks || [])]);
let pollTimer = null;

function showFeedback(type, text) {
    toast.show(type, text);
}

function formatBytes(bytes) {
    const num = Number(bytes || 0);
    if (num >= 1073741824) return (num / 1073741824).toFixed(2) + " GB";
    if (num >= 1048576) return (num / 1048576).toFixed(2) + " MB";
    if (num >= 1024) return (num / 1024).toFixed(1) + " KB";
    return num + " B";
}

function categoryLabel(cat) {
    const map = {
        wo_dokumentasi: "Foto Dokumentasi Work Order",
        desain_menu: "Desain Menu Harian WO",
        menu_design: "Desain Menu Harian WO",
        penerimaan_foto: "Foto Bukti Penerimaan",
        penerimaan: "Foto Bukti Penerimaan",
        unit_sppg_photo: "Foto Profil Unit SPPG",
        profil_unit: "Foto Profil Unit SPPG",
        profil_avatar: "Avatar Pengguna",
        kop_logo: "Logo Kop Dokumen",
        logo: "Aset Digital Logo",
        denah: "Aset Digital Denah",
        struktur: "Aset Digital Struktur Organisasi",
        "plang-ruangan": "Aset Digital Plang Ruangan",
        poster: "Aset Digital Poster",
        lainnya: "Aset Digital Lainnya",
        bukti_keuangan: "Bukti Keuangan",
        bukti_po: "Bukti Purchase Order",
        bukti_residu: "Bukti Residu Limbah",
        keamanan: "Dokumentasi Keamanan",
        keamanan_foto: "Dokumentasi Keamanan",
        persuratan: "Arsip Persuratan SPPG",
        surat_masuk: "Berkas Surat Masuk",
        surat_keluar: "Berkas Surat Keluar",
        surat_lampiran: "Lampiran Persuratan",
        supplier_legal: "Dokumen Legal Supplier (NIB/NPWP)",
        supplier_nib: "Dokumen NIB Supplier",
        supplier_npwp: "Dokumen NPWP Supplier",
        bukti_pembayaran_langganan: "Bukti Transfer Langganan",
        storage_assets: "Aset Penyimpanan Publik",
    };
    return map[cat] || cat;
}

// Background Task Polling
const hasRunningTask = computed(() =>
    trackedTasks.value.some((t) => t.status === "queued" || t.status === "running")
);

function upsertTask(taskObj) {
    if (!taskObj || !taskObj.task_id) return;
    const idx = trackedTasks.value.findIndex((t) => t.task_id === taskObj.task_id);
    if (idx === -1) {
        trackedTasks.value.unshift(taskObj);
    } else {
        trackedTasks.value[idx] = taskObj;
    }
}

function dismissTask(taskId) {
    trackedTasks.value = trackedTasks.value.filter((t) => t.task_id !== taskId);
}

function startPollingIfNeeded() {
    if (pollTimer || !hasRunningTask.value) return;

    pollTimer = setInterval(async () => {
        const activeList = trackedTasks.value.filter(
            (t) => t.status === "queued" || t.status === "running"
        );
        if (activeList.length === 0) {
            stopPolling();
            return;
        }

        let completedAny = false;
        for (const t of activeList) {
            try {
                const res = await fetch(
                    route("admin.pengaturan.cadangkan-pulihkan.tasks.status", { taskId: t.task_id }),
                    { headers: { Accept: "application/json" } }
                );
                if (!res.ok) continue;
                const data = await res.json();
                if (data?.success && data.task) {
                    const prevStatus = t.status;
                    upsertTask(data.task);
                    if (prevStatus !== "completed" && data.task.status === "completed") {
                        completedAny = true;
                        showFeedback("success", data.task.message);
                        if (data.task.type === "restore" && data.task.result) {
                            lastOperationReport.value = data.task.result;
                        }
                    } else if (prevStatus !== "failed" && data.task.status === "failed") {
                        showFeedback("error", data.task.error || data.task.message || "Tugas gagal dijalankan.");
                    }
                }
            } catch {
                // Abaikan gangguan sesaat saat polling
            }
        }

        if (completedAny) {
            router.reload({ preserveScroll: true });
        }

        if (!hasRunningTask.value) {
            stopPolling();
        }
    }, 1200);
}

function stopPolling() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

onMounted(() => {
    if (hasRunningTask.value) {
        startPollingIfNeeded();
    }
});

onUnmounted(() => {
    stopPolling();
});

// Filtered History
const filteredHistory = computed(() => {
    let list = props.backupHistory || [];

    if (filterAktivitas.value !== "semua") {
        list = list.filter((item) => (item.aktivitas || "cadangan") === filterAktivitas.value);
    }

    if (filterTipe.value !== "semua") {
        list = list.filter((item) => item.lingkup === filterTipe.value);
    }

    if (searchQuery.value.trim() !== "") {
        const q = searchQuery.value.toLowerCase().trim();
        list = list.filter(
            (item) =>
                (item.filename || "").toLowerCase().includes(q) ||
                (item.dibuat_oleh || "").toLowerCase().includes(q) ||
                (item.dibuat_oleh_jabatan || "").toLowerCase().includes(q) ||
                (item.keterangan && item.keterangan.toLowerCase().includes(q))
        );
    }

    return list;
});

const historyCounts = computed(() => {
    const all = props.backupHistory || [];
    return {
        semua: all.length,
        cadangan: all.filter((i) => (i.aktivitas || "cadangan") === "cadangan").length,
        pemulihan: all.filter((i) => i.aktivitas === "pemulihan").length,
    };
});

const filteredPreviewTables = computed(() => {
    const list = previewData.value?.tables || [];
    const q = previewTableSearch.value.toLowerCase().trim();
    if (!q) return list;
    return list.filter((t) => (t.name || "").toLowerCase().includes(q));
});

const filteredPreviewMedia = computed(() => {
    const list = previewData.value?.media_items || [];
    const q = previewMediaSearch.value.toLowerCase().trim();
    if (!q) return list;
    return list.filter(
        (m) =>
            (m.original_name || "").toLowerCase().includes(q) ||
            (m.category || "").toLowerCase().includes(q) ||
            (m.path || "").toLowerCase().includes(q)
    );
});

// Modal Controls
function unlockArchivePasswordInput(event) {
    if (event?.target?.hasAttribute?.("readonly")) {
        event.target.removeAttribute("readonly");
    }
}

function openCreateBackupModal() {
    if (!formBackup.value.gunakan_enkripsi) {
        formBackup.value.kata_sandi = "";
    }
    isCreateModalOpen.value = true;
}

function closeCreateBackupModal() {
    isCreateModalOpen.value = false;
}

function openUploadRestoreModal() {
    externalRestoreFile.value = null;
    externalRestorePassword.value = "";
    externalRestoreConfirmInput.value = "";
    dryRunResult.value = null;
    dryRunError.value = null;
    isUploadRestoreModalOpen.value = true;
}

function closeUploadRestoreModal() {
    isUploadRestoreModalOpen.value = false;
    isDraggingArchive.value = false;
    dryRunError.value = null;
}

function openRestoreLogDetail(item) {
    selectedRestoreLog.value = item;
    isRestoreLogDetailOpen.value = true;
}

function closeRestoreLogDetail() {
    isRestoreLogDetailOpen.value = false;
    selectedRestoreLog.value = null;
}

function openRowActionModal(item) {
    selectedRowActionItem.value = item;
    isRowActionModalOpen.value = true;
}

function closeRowActionModal() {
    isRowActionModalOpen.value = false;
    selectedRowActionItem.value = null;
}

function triggerRowPreview() {
    const item = selectedRowActionItem.value;
    closeRowActionModal();
    if (item) {
        openPreviewModal(item);
    }
}

function triggerRowRestore() {
    const item = selectedRowActionItem.value;
    closeRowActionModal();
    if (item) {
        openRestoreModal(item);
    }
}

function triggerRowDelete() {
    const item = selectedRowActionItem.value;
    closeRowActionModal();
    if (item) {
        openDeleteConfirmModal(item);
    }
}

function openDeleteConfirmModal(item) {
    selectedItemToDelete.value = item;
    isDeleteModalOpen.value = true;
}

function closeDeleteConfirmModal() {
    isDeleteModalOpen.value = false;
    selectedItemToDelete.value = null;
}

async function openPreviewModal(item, password = null) {
    if (item.aktivitas === "pemulihan") {
        openRestoreLogDetail(item);
        return;
    }

    selectedPreviewItem.value = item;
    isPreviewModalOpen.value = true;
    previewLoading.value = true;
    previewError.value = null;
    if (!password) {
        previewData.value = null;
        previewTableSearch.value = "";
        previewMediaSearch.value = "";
        previewPasswordInput.value = "";
        previewTab.value = item.lingkup === "media" ? "media" : "tables";
    }

    try {
        const url = new URL(
            route("admin.pengaturan.cadangkan-pulihkan.preview", { uuid: item.uuid }),
            window.location.origin
        );
        if (password) {
            url.searchParams.set("password", password);
        }
        const res = await fetch(url.toString(), {
            headers: { Accept: "application/json" },
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal memuat pratinjau arsip.");
        }
        previewData.value = data.preview;
        if (data.preview.total_tables === 0 && data.preview.media_count > 0) {
            previewTab.value = "media";
        }
    } catch (err) {
        previewError.value = err.message;
    } finally {
        previewLoading.value = false;
    }
}

function closePreviewModal() {
    isPreviewModalOpen.value = false;
    selectedPreviewItem.value = null;
    previewData.value = null;
    previewError.value = null;
    previewPasswordInput.value = "";
}

function openRestoreFromPreview() {
    const item = selectedPreviewItem.value;
    closePreviewModal();
    if (item) {
        openRestoreModal(item);
    }
}

function openRestoreModal(item) {
    selectedBackupForRestore.value = item;
    restoreConfirmationInput.value = "";
    restorePasswordInput.value = "";
    modalInspectResult.value = null;
    modalInspectError.value = null;
    isRestoreModalOpen.value = true;
}

function closeRestoreModal() {
    isRestoreModalOpen.value = false;
    selectedBackupForRestore.value = null;
    restoreConfirmationInput.value = "";
    restorePasswordInput.value = "";
    modalInspectResult.value = null;
    modalInspectError.value = null;
}

function refreshHistory() {
    router.reload({ preserveScroll: true });
}

async function createBackupNow() {
    if (isBusy.value) return;
    isBusy.value = true;
    try {
        const res = await fetch(route("admin.pengaturan.cadangkan-pulihkan.store"), {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify(formBackup.value),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal memulai proses pencadangan.");
        }

        if (data.async && data.task) {
            upsertTask(data.task);
            startPollingIfNeeded();
        } else {
            router.reload({ preserveScroll: true });
        }
        showFeedback("success", data.message);
        formBackup.value.kata_sandi = "";
        formBackup.value.catatan = "";
        closeCreateBackupModal();
        activeTab.value = "riwayat";
    } catch (err) {
        showFeedback("error", err.message);
    } finally {
        isBusy.value = false;
    }
}

async function executeRestoreFromHistory(mode = "dry_run") {
    if (!selectedBackupForRestore.value || isBusy.value) return;

    if (mode === "direct") {
        if (!modalInspectResult.value?.validation_token) {
            modalInspectError.value = "Langkah wajib belum terpenuhi: jalankan Uji Validasi terlebih dahulu sebelum memulihkan data.";
            showFeedback("error", modalInspectError.value);
            return;
        }
        if (restoreConfirmationInput.value.trim().toUpperCase() !== "PULIHKAN") {
            return;
        }
    }

    isBusy.value = true;
    if (mode === "dry_run") {
        modalInspectError.value = null;
    }

    try {
        const res = await fetch(
            route("admin.pengaturan.cadangkan-pulihkan.restore", { uuid: selectedBackupForRestore.value.uuid }),
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({
                    mode,
                    password: restorePasswordInput.value || null,
                    validation_token: mode === "direct" ? modalInspectResult.value?.validation_token : null,
                }),
            }
        );
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal memproses pemulihan arsip.");
        }

        if (mode === "dry_run") {
            modalInspectResult.value = data;
            modalInspectError.value = null;
            showFeedback("success", data.message);
        } else if (data.async && data.task) {
            upsertTask(data.task);
            startPollingIfNeeded();
            showFeedback("success", data.message);
            closeRestoreModal();
            activeTab.value = "riwayat";
        } else {
            lastOperationReport.value = data;
            showFeedback("success", data.message);
            closeRestoreModal();
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        if (mode === "dry_run") {
            modalInspectResult.value = null;
            modalInspectError.value = err.message;
        }
        showFeedback("error", err.message);
    } finally {
        isBusy.value = false;
    }
}

function handleArchiveDrop(event) {
    isDraggingArchive.value = false;
    const file = event.dataTransfer?.files?.[0];
    if (file) {
        externalRestoreFile.value = file;
        dryRunResult.value = null;
        dryRunError.value = null;
        externalRestoreConfirmInput.value = "";
    }
}

function onSelectExternalFile(event) {
    const file = event.target.files?.[0];
    if (file) {
        externalRestoreFile.value = file;
        dryRunResult.value = null;
        dryRunError.value = null;
        externalRestoreConfirmInput.value = "";
    }
}

async function executeExternalRestore(mode = "dry_run") {
    if (!externalRestoreFile.value || isBusy.value) {
        showFeedback("error", "Pilih berkas arsip .zip atau .tar.gz terlebih dahulu.");
        return;
    }

    if (mode === "direct") {
        if (!dryRunResult.value?.validation_token) {
            dryRunError.value = "Langkah wajib belum terpenuhi: klik Validasi Berkas terlebih dahulu hingga semua pemeriksaan lulus.";
            showFeedback("error", dryRunError.value);
            return;
        }
        if (externalRestoreConfirmInput.value.trim().toUpperCase() !== "PULIHKAN") {
            showFeedback("error", 'Ketik "PULIHKAN" untuk mengonfirmasi pemulihan data.');
            return;
        }
    }

    isBusy.value = true;
    if (mode === "dry_run") {
        dryRunError.value = null;
    }

    try {
        const fd = new FormData();
        fd.append("file", externalRestoreFile.value);
        fd.append("mode", mode);
        if (externalRestorePassword.value) {
            fd.append("password", externalRestorePassword.value);
        }
        if (mode === "direct" && dryRunResult.value?.validation_token) {
            fd.append("validation_token", dryRunResult.value.validation_token);
        }

        const res = await fetch(route("admin.pengaturan.cadangkan-pulihkan.upload-restore"), {
            method: "POST",
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken(),
            },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal memproses berkas pemulihan.");
        }

        if (mode === "dry_run") {
            dryRunResult.value = data;
            dryRunError.value = null;
            showFeedback("success", data.message);
        } else if (data.async && data.task) {
            upsertTask(data.task);
            startPollingIfNeeded();
            closeUploadRestoreModal();
            activeTab.value = "riwayat";
            showFeedback("success", data.message);
        } else {
            lastOperationReport.value = data;
            closeUploadRestoreModal();
            router.reload({ preserveScroll: true });
            showFeedback("success", data.message);
        }
    } catch (err) {
        if (mode === "dry_run") {
            dryRunResult.value = null;
            dryRunError.value = err.message;
        }
        showFeedback("error", err.message);
    } finally {
        isBusy.value = false;
    }
}

async function confirmDeleteBackup() {
    const item = selectedItemToDelete.value;
    if (!item || isBusy.value) return;
    isBusy.value = true;
    try {
        const res = await fetch(route("admin.pengaturan.cadangkan-pulihkan.destroy", { uuid: item.uuid }), {
            method: "DELETE",
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken(),
            },
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal menghapus riwayat.");
        }
        closeDeleteConfirmModal();
        showFeedback("success", data.message);
        router.reload({ preserveScroll: true });
    } catch (err) {
        showFeedback("error", err.message);
    } finally {
        isBusy.value = false;
    }
}

async function saveSchedule() {
    if (isBusy.value) return;
    isBusy.value = true;
    try {
        const res = await fetch(route("admin.pengaturan.cadangkan-pulihkan.schedule"), {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify(formJadwal.value),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Gagal menyimpan jadwal.");
        }
        showFeedback("success", data.message);
        router.reload({ preserveScroll: true });
    } catch (err) {
        showFeedback("error", err.message);
    } finally {
        isBusy.value = false;
    }
}

function hasSchemaAdaptations(obj) {
    return obj && Object.keys(obj).length > 0;
}
</script>

<template>
    <Head title="Cadangkan & Pulihkan - Admin SIPEGE" />

    <AppLayout title="Cadangkan & Pulihkan - Admin SIPEGE">
        <Deferred :data="['summary', 'backupHistory', 'storageUsage', 'activeTasks']">
            <template #fallback>
                <DataMasterSkeleton variant="backup-restore" />
            </template>

            <div class="space-y-4 max-w-full pb-16">
            <!-- ─── HEADER UTAMA ─── -->
            <div
                class="flex flex-col md:flex-row md:items-center md:justify-between gap-3.5 bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-2xs"
            >
                <div class="flex items-start sm:items-center gap-3 min-w-0">
                    <div class="p-2.5 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 shrink-0">
                        <DatabaseBackup class="h-5 w-5 sm:h-6 sm:w-6" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">
                                Cadangkan &amp; Pulihkan
                            </h1>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-md text-[10.5px] font-bold border',
                                    summary.is_cloud_active
                                        ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                        : 'bg-slate-100 text-slate-700 border-slate-200',
                                ]"
                            >
                                {{ summary.is_cloud_active ? "Cloudflare R2" : "Penyimpanan Lokal" }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">
                            Pencadangan, pratinjau isi arsip, dan pemulihan utuh seluruh tabel relasi, riwayat historis, pengaturan paket/layanan, serta media.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="openUploadRestoreModal"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 text-xs font-semibold shadow-2xs transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <UploadCloud class="h-4 w-4 text-slate-700 shrink-0" />
                        <span>Pulihkan</span>
                    </button>

                    <button
                        type="button"
                        @click="openCreateBackupModal"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        <DatabaseBackup class="h-4 w-4 shrink-0" />
                        <span>Cadangkan</span>
                    </button>
                </div>
            </div>

            <!-- ─── KPI SUMMARY CARDS (4 KARTU) ─── -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                        <ShieldCheck class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-600 uppercase tracking-wider">Status Basis Data</p>
                        <p class="text-base font-bold text-slate-900 leading-tight mt-0.5">Optimal &amp; Sehat</p>
                        <p class="text-[11px] text-slate-600 mt-0.5 truncate tabular-nums">
                            {{ summary.db_driver ?? "PGSQL" }} &bull; {{ summary.total_tabel ?? 0 }} Tabel Aktif
                        </p>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 shrink-0">
                        <Clock class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-600 uppercase tracking-wider">Cadangan Terakhir</p>
                        <p class="text-base font-bold text-slate-900 leading-tight truncate mt-0.5">
                            {{ summary.cadangan_terakhir ?? "Belum ada cadangan" }}
                        </p>
                        <p class="text-[11px] text-slate-600 mt-0.5 truncate tabular-nums">
                            Ukuran: {{ summary.cadangan_terakhir_ukuran ?? "0 B" }} &bull; {{ summary.is_cloud_active ? "R2" : "Lokal" }}
                        </p>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-slate-100 text-slate-700 border border-slate-200 shrink-0">
                        <Archive class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-600 uppercase tracking-wider">Total Berkas Arsip</p>
                        <p class="text-base font-bold text-slate-900 leading-tight mt-0.5 tabular-nums">
                            {{ summary.total_cadangan ?? 0 }} <span class="text-xs font-medium text-slate-600">berkas</span>
                        </p>
                        <p class="text-[11px] text-slate-600 mt-0.5 truncate tabular-nums">
                            Total Ukuran: {{ summary.total_ukuran ?? "0 B" }}
                        </p>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 shrink-0">
                        <CalendarClock class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-600 uppercase tracking-wider">Mode Penjadwalan</p>
                        <p class="text-base font-bold text-slate-900 leading-tight truncate mt-0.5">
                            {{ summary.auto_backup_status ?? "Manual (Nonaktif)" }}
                        </p>
                        <p class="text-[11px] text-slate-600 mt-0.5 truncate tabular-nums">
                            Retensi {{ summary.retensi_hari ?? 14 }} Hari &bull; Media: {{ storageUsage.used_formatted ?? "0 B" }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- ─── PEMANTAU PROGRES LATAR BELAKANG REAL-TIME (DI BAWAH 4 CARD) ─── -->
            <div v-if="trackedTasks.length > 0" class="space-y-2.5">
                <div
                    v-for="task in trackedTasks"
                    :key="task.task_id"
                    :class="[
                        'p-4 rounded-xl border shadow-2xs transition-colors space-y-2.5',
                        task.status === 'failed'
                            ? 'bg-rose-50 border-rose-200 text-rose-950'
                            : task.status === 'completed'
                              ? 'bg-emerald-50 border-emerald-200 text-emerald-950'
                              : task.type === 'restore'
                                ? 'bg-amber-50 border-amber-200 text-amber-950'
                                : 'bg-blue-50 border-blue-200 text-slate-900',
                    ]"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <Loader2
                                v-if="task.status === 'queued' || task.status === 'running'"
                                :class="['h-4 w-4 animate-spin shrink-0', task.type === 'restore' ? 'text-amber-700' : 'text-blue-600']"
                            />
                            <CheckCircle2 v-else-if="task.status === 'completed'" class="h-4 w-4 text-emerald-700 shrink-0" />
                            <AlertTriangle v-else class="h-4 w-4 text-rose-700 shrink-0" />

                            <div class="flex flex-wrap items-center gap-2 min-w-0">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider border bg-white',
                                        task.status === 'failed'
                                            ? 'border-rose-200 text-rose-800'
                                            : task.status === 'completed'
                                              ? 'border-emerald-200 text-emerald-800'
                                              : task.type === 'restore'
                                                ? 'border-amber-200 text-amber-900'
                                                : 'border-blue-200 text-blue-800',
                                    ]"
                                >
                                    {{ task.type === "restore" ? "Pemulihan" : "Pencadangan" }}
                                </span>
                                <span class="text-xs font-bold truncate">{{ task.message }}</span>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span class="font-mono text-xs font-extrabold tabular-nums">{{ task.progress ?? 0 }}%</span>
                            <button
                                v-if="task.status === 'completed' || task.status === 'failed'"
                                type="button"
                                @click="dismissTask(task.task_id)"
                                aria-label="Tutup pemantau tugas"
                                class="h-7 w-7 rounded-lg hover:bg-black/5 flex items-center justify-center cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                title="Tutup"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>

                    <div class="w-full h-2.5 rounded-full bg-white border border-slate-200/80 overflow-hidden">
                        <div
                            :class="[
                                'h-full transition-all duration-300 rounded-full',
                                task.status === 'failed'
                                    ? 'bg-rose-600'
                                    : task.status === 'completed'
                                      ? 'bg-emerald-600'
                                      : task.type === 'restore'
                                        ? 'bg-amber-600'
                                        : 'bg-blue-600',
                            ]"
                            :style="{ width: `${Math.max(4, task.progress ?? 0)}%` }"
                        ></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span class="flex items-center gap-1.5 font-medium">
                            <Activity class="h-3.5 w-3.5 shrink-0" />
                            <span>
                                {{
                                    task.status === "running" || task.status === "queued"
                                        ? "Berjalan di latar belakang. Anda tetap dapat beraktivitas tanpa menunggu."
                                        : task.status === "completed"
                                          ? "Proses selesai."
                                          : "Proses gagal."
                                }}
                            </span>
                        </span>
                        <span v-if="task.detail?.total" class="font-mono font-bold tabular-nums">
                            {{ task.detail.done }} / {{ task.detail.total }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- ─── LAPORAN PEMULIHAN TERAKHIR ─── -->
            <div
                v-if="lastOperationReport"
                class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/70 text-xs text-slate-800 space-y-2"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2 font-bold text-emerald-950">
                        <CheckCircle2 class="h-4 w-4 text-emerald-700 shrink-0" />
                        <span>Laporan Pemulihan Selesai</span>
                    </div>
                    <button
                        type="button"
                        @click="lastOperationReport = null"
                        aria-label="Tutup laporan pemulihan"
                        class="p-1 rounded-lg hover:bg-emerald-100 text-slate-700 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
                <p class="text-slate-700">{{ lastOperationReport.message }}</p>
                <div class="flex flex-wrap gap-2 text-[11px] font-mono">
                    <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 font-bold text-slate-800">
                        Tabel Dipulihkan: {{ lastOperationReport.restored_tables }}
                    </span>
                    <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 font-bold text-slate-800">
                        Baris Data: {{ lastOperationReport.restored_rows }}
                    </span>
                    <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 font-bold text-slate-800">
                        Media Dipulihkan: {{ lastOperationReport.media_restored }}
                    </span>
                    <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 font-bold text-slate-800">
                        Sequence Disinkronkan: {{ lastOperationReport.sequences_reset ?? 0 }}
                    </span>
                </div>
                <div v-if="hasSchemaAdaptations(lastOperationReport.schema_adaptations)" class="pt-2 border-t border-emerald-200/80 space-y-1">
                    <p class="font-bold text-emerald-950">Penyesuaian Skema Otomatis:</p>
                    <ul class="list-disc pl-5 space-y-0.5 text-[11px] text-slate-700 font-mono">
                        <li v-for="(info, tblName) in lastOperationReport.schema_adaptations" :key="tblName">
                            <strong>{{ tblName }}</strong>:
                            <span v-if="info.new_columns?.length">kolom baru teradaptasi ({{ info.new_columns.join(", ") }})</span>
                            <span v-if="info.dropped_columns?.length"> | kolom usang diabaikan ({{ info.dropped_columns.join(", ") }})</span>
                            <span v-if="info.status">{{ info.status }}</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- ─── TAB NAVIGASI UTAMA (2 TAB: RIWAYAT & PENJADWALAN) ─── -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs p-1.5">
                <div class="flex flex-wrap items-center gap-1">
                    <button
                        type="button"
                        @click="activeTab = 'riwayat'"
                        :class="[
                            'flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                            activeTab === 'riwayat'
                                ? 'bg-blue-600 text-white shadow-2xs'
                                : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100',
                        ]"
                    >
                        <Archive class="h-4 w-4" />
                        <span>Riwayat</span>
                        <span
                            class="px-1.5 py-0.2 rounded-md text-[10px] font-bold tabular-nums"
                            :class="activeTab === 'riwayat' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'"
                        >
                            {{ backupHistory.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'penjadwalan'"
                        :class="[
                            'flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                            activeTab === 'penjadwalan'
                                ? 'bg-blue-600 text-white shadow-2xs'
                                : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100',
                        ]"
                    >
                        <Settings2 class="h-4 w-4" />
                        <span>Penjadwalan</span>
                    </button>
                </div>
            </div>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- TAB 1: RIWAYAT (CADANGAN & PEMULIHAN) -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'riwayat'" class="space-y-3">
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                    <!-- Pills Kategori Aktivitas -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="filterAktivitas = 'semua'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                filterAktivitas === 'semua'
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50',
                            ]"
                        >
                            Semua ({{ historyCounts.semua }})
                        </button>
                        <button
                            type="button"
                            @click="filterAktivitas = 'cadangan'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                filterAktivitas === 'cadangan'
                                    ? 'bg-blue-600 text-white border-blue-600'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-blue-50 hover:text-blue-700',
                            ]"
                        >
                            Riwayat Cadangan ({{ historyCounts.cadangan }})
                        </button>
                        <button
                            type="button"
                            @click="filterAktivitas = 'pemulihan'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                filterAktivitas === 'pemulihan'
                                    ? 'bg-amber-700 text-white border-amber-700'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-amber-50 hover:text-amber-800',
                            ]"
                        >
                            Riwayat Pemulihan ({{ historyCounts.pemulihan }})
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 flex-1 lg:max-w-xl justify-end">
                        <div class="relative flex-1 min-w-[200px]">
                            <Search class="h-4 w-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                            <input
                                type="text"
                                v-model="searchQuery"
                                placeholder="Cari berkas, jabatan, nama, atau keterangan..."
                                class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs text-slate-900 placeholder:text-slate-500 focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600"
                            />
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <Filter class="h-3.5 w-3.5 text-slate-600" />
                            <select
                                v-model="filterTipe"
                                class="py-1.5 px-2.5 rounded-lg border border-slate-300 text-xs text-slate-800 font-semibold focus:border-blue-600 cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                            >
                                <option value="semua">Semua Lingkup</option>
                                <option value="full">Lengkap (Data + Media)</option>
                                <option value="database">Basis Data</option>
                                <option value="media">Media &amp; Berkas</option>
                            </select>
                        </div>

                        <button
                            type="button"
                            @click="refreshHistory"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                        >
                            <RefreshCw class="h-3.5 w-3.5" />
                            <span>Segarkan</span>
                        </button>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200">
                                    <th class="py-3 px-3.5 w-10 text-center">#</th>
                                    <th class="py-3 px-3 w-28">Aktivitas</th>
                                    <th class="py-3 px-3 min-w-[240px]">Berkas & Keterangan</th>
                                    <th class="py-3 px-3 w-40">Tipe & Ringkasan</th>
                                    <th class="py-3 px-3 w-24">Ukuran</th>
                                    <th class="py-3 px-3 min-w-[165px]">Waktu (WITA)</th>
                                    <th class="py-3 px-3 min-w-[175px]">Dibuat Oleh</th>
                                    <th class="py-3 px-3 w-24 text-center">Status</th>
                                    <th class="py-3 px-3.5 w-36 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="(item, idx) in filteredHistory"
                                    :key="item.uuid || item.id"
                                    class="hover:bg-slate-50/80 transition-colors"
                                >
                                    <td class="py-3 px-3.5 text-center font-bold text-slate-500">
                                        {{ idx + 1 }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border',
                                                item.aktivitas === 'pemulihan'
                                                    ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                    : 'bg-indigo-50 text-indigo-800 border-indigo-200',
                                            ]"
                                        >
                                            <RotateCcw v-if="item.aktivitas === 'pemulihan'" class="h-3 w-3" />
                                            <DatabaseBackup v-else class="h-3 w-3" />
                                            <span>{{ item.aktivitas === 'pemulihan' ? 'Pemulihan' : 'Cadangan' }}</span>
                                        </span>
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="flex items-start gap-2">
                                            <div class="p-1.5 rounded-md bg-slate-100 text-slate-600 shrink-0 mt-0.5">
                                                <RotateCcw v-if="item.aktivitas === 'pemulihan'" class="h-4 w-4 text-amber-600" />
                                                <FileArchive v-else-if="item.filename.endsWith('.zip') || item.filename.endsWith('.tar.gz')" class="h-4 w-4 text-indigo-600" />
                                                <FileCode2 v-else class="h-4 w-4 text-emerald-600" />
                                            </div>
                                            <div class="min-w-0">
                                                <p class="font-bold text-slate-900 font-mono text-[11.5px] truncate flex items-center gap-1.5" :title="item.filename">
                                                    <span>{{ item.filename }}</span>
                                                    <Lock v-if="item.encrypted" class="h-3 w-3 text-amber-600 shrink-0" title="Terenkripsi AES-256" />
                                                </p>
                                                <p class="text-[11px] text-slate-500 line-clamp-1 mt-0.5">
                                                    {{ item.keterangan || 'Arsip sistem SIPEGE.' }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-bold"
                                            :class="[
                                                item.aktivitas === 'pemulihan'
                                                    ? 'bg-amber-50 text-amber-700 border border-amber-200'
                                                    : item.lingkup === 'full'
                                                        ? 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                                                        : item.lingkup === 'database'
                                                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                                            : 'bg-teal-50 text-teal-700 border border-teal-200'
                                            ]"
                                        >
                                            {{ item.tipe_badge }}
                                        </span>
                                        <span
                                            v-if="item.is_full_system"
                                            class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-violet-50 text-violet-700 border border-violet-200"
                                        >
                                            Semua SPPG{{ item.included_units?.length ? ` (${item.included_units.length})` : '' }}
                                        </span>
                                        <p v-if="item.total_rows !== null || item.media_count !== null" class="text-[10px] text-slate-500 mt-0.5 font-mono">
                                            {{ item.total_tables ?? '-' }} tbl • {{ item.total_rows ?? 0 }} brs • {{ item.media_count ?? 0 }} file
                                        </p>
                                    </td>
                                    <td class="py-3 px-3 font-mono font-bold text-slate-700">
                                        {{ item.ukuran }}
                                    </td>
                                    <td class="py-3 px-3 text-slate-600 font-mono text-[11px]">
                                        {{ item.created_at }}
                                    </td>
                                    <!-- Kolom Dibuat Oleh: 2 baris (1 baris jabatan, bawahnya nama) -->
                                    <td class="py-3 px-3">
                                        <div class="leading-tight space-y-0.5">
                                            <p class="text-[10.5px] font-bold text-indigo-700">
                                                {{ item.dibuat_oleh_jabatan || 'Administrator' }}
                                            </p>
                                            <p class="text-xs font-medium text-slate-800">
                                                {{ item.dibuat_oleh }}
                                            </p>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <CheckCircle2 class="h-3 w-3 text-emerald-600" />
                                            {{ item.status }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3.5 text-center">
                                        <button
                                            type="button"
                                            @click="openRowActionModal(item)"
                                            class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 text-slate-700 hover:text-indigo-700 text-[11px] font-bold shadow-2xs transition-colors cursor-pointer"
                                            title="Pilih Aksi"
                                        >
                                            <MoreHorizontal class="h-3.5 w-3.5" />
                                            <span>Aksi</span>
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="filteredHistory.length === 0">
                                    <td colspan="9" class="py-12 text-center text-slate-500">
                                        <Archive class="h-8 w-8 mx-auto text-slate-300 mb-2" />
                                        <p class="font-bold text-slate-700">Belum ada riwayat cadangan maupun pemulihan yang cocok.</p>
                                        <p class="text-xs text-slate-400 mt-0.5">Klik tombol <strong>Cadangkan</strong> atau <strong>Pulihkan</strong> di kanan atas untuk memulai.</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- TAB 2: PENJADWALAN (DEFAULT MANUAL) -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'penjadwalan'" class="space-y-4">
                <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs space-y-5">
                    <div class="border-b border-slate-100 pb-3">
                        <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <Settings2 class="h-4 w-4 text-indigo-600" />
                            Pengaturan Penjadwalan Pencadangan
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Mode bawaan adalah <strong>Manual</strong>. Aktifkan penjadwalan otomatis di bawah bila ingin server membuat cadangan berkala secara otomatis.
                        </p>
                    </div>

                    <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold text-slate-900">
                                Mode Penjadwalan:
                                <span :class="formJadwal.auto_backup ? 'text-emerald-700' : 'text-slate-700'">
                                    {{ formJadwal.auto_backup ? 'Otomatis Aktif' : 'Manual (Tidak Terjadwal Otomatis)' }}
                                </span>
                            </p>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                {{ formJadwal.auto_backup
                                    ? 'Scheduler server akan membuat cadangan berkala sesuai frekuensi & jam eksekusi yang ditentukan.'
                                    : 'Pencadangan hanya dijalankan saat Anda menekan tombol Cadangkan secara manual.' }}
                            </p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer select-none">
                            <input type="checkbox" v-model="formJadwal.auto_backup" aria-label="Aktifkan penjadwalan cadangan otomatis" class="sr-only peer" />
                            <div class="w-11 h-6 bg-slate-300 peer-focus-visible:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                        <div class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Frekuensi Pencadangan</label>
                            <select
                                v-model="formJadwal.frekuensi"
                                :disabled="!formJadwal.auto_backup"
                                class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-100 disabled:text-slate-400"
                            >
                                <option value="harian">Setiap Hari (Harian)</option>
                                <option value="mingguan">Setiap Minggu (Mingguan)</option>
                                <option value="bulanan">Setiap Bulan (Bulanan)</option>
                            </select>
                        </div>

                        <div class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Jam Eksekusi Otomatis (WITA)</label>
                            <input
                                type="time"
                                v-model="formJadwal.jam_eksekusi"
                                :disabled="!formJadwal.auto_backup"
                                class="w-full rounded-lg border border-slate-300 p-2 text-xs font-mono font-bold focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-100 disabled:text-slate-400"
                            />
                            <p class="text-[10px] text-slate-400">Direkomendasikan dini hari (00:00 - 03:00 WITA).</p>
                        </div>

                        <div class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Lingkup Default</label>
                            <select
                                v-model="formJadwal.tipe_default"
                                :disabled="!formJadwal.auto_backup"
                                class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-100 disabled:text-slate-400"
                            >
                                <option value="full">Cadangan Lengkap (DB + Media)</option>
                                <option value="database">Hanya Basis Data</option>
                                <option value="media">Hanya Media & Berkas</option>
                            </select>
                        </div>

                        <div class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Retensi Penyimpanan (Hari)</label>
                            <select
                                v-model="formJadwal.retensi_hari"
                                :disabled="!formJadwal.auto_backup"
                                class="w-full rounded-lg border border-slate-300 p-2 text-xs focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-100 disabled:text-slate-400"
                            >
                                <option :value="7">Simpan 7 Hari Terakhir</option>
                                <option :value="14">Simpan 14 Hari Terakhir (Default)</option>
                                <option :value="30">Simpan 30 Hari Terakhir</option>
                                <option :value="60">Simpan 60 Hari Terakhir</option>
                            </select>
                            <p class="text-[10px] text-slate-400">Arsip melebihi retensi otomatis dibersihkan.</p>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 space-y-2">
                        <div class="p-3 bg-indigo-50/50 rounded-xl border border-indigo-100 text-xs text-slate-700 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <Cloud class="h-4 w-4 text-indigo-600 shrink-0" />
                                <span>
                                    Lokasi Penyimpanan Arsip:
                                    <strong>{{ summary.is_cloud_active ? 'Cloudflare R2 (Cloud Storage Aktif)' : 'Penyimpanan Lokal Server' }}</strong>
                                </span>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-indigo-700">
                                {{ summary.is_cloud_active ? 'Cloudflare R2' : 'Lokal' }}
                            </span>
                        </div>
                        <p v-if="scheduleConfig?.last_scheduled_run_at" class="text-[11px] text-slate-500">
                            Eksekusi otomatis terakhir: <span class="font-mono font-semibold">{{ scheduleConfig.last_scheduled_run_at }}</span>
                        </p>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            :disabled="isBusy"
                            @click="saveSchedule"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isBusy" class="h-4 w-4 animate-spin" />
                            <CheckCircle2 v-else class="h-4 w-4" />
                            <span>Simpan Pengaturan Penjadwalan</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        </Deferred>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 1: CADANGKAN DATA BARU -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isCreateModalOpen"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeCreateBackupModal"
                    class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="bg-white rounded-2xl max-w-2xl w-full border border-slate-200 shadow-lg overflow-hidden my-auto flex flex-col max-h-[92vh]">
                        <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 shrink-0">
                                    <DatabaseBackup class="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">Cadangkan Data Sistem</h3>
                                    <p class="text-xs text-slate-600">Berjalan di latar belakang mencakup seluruh {{ summary.total_tabel }} tabel relasi, riwayat historis, &amp; berkas media.</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeCreateBackupModal"
                                aria-label="Tutup modal cadangkan data"
                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
                            <!-- 1. Lingkup Cadangan -->
                            <div class="space-y-2">
                                <label class="block font-bold text-slate-800">
                                    1. Pilih Lingkup Cadangan <span class="text-rose-500">*</span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <label
                                        class="p-3 rounded-xl border cursor-pointer transition-all flex flex-col justify-between"
                                        :class="formBackup.lingkup === 'full' ? 'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20' : 'border-slate-200 hover:border-slate-300 bg-white'"
                                    >
                                        <div>
                                            <div class="flex items-center justify-between">
                                                <Archive class="h-4 w-4 text-indigo-600" />
                                                <input type="radio" value="full" v-model="formBackup.lingkup" class="text-indigo-600" />
                                            </div>
                                            <p class="font-bold text-slate-900 mt-2">Cadangan Lengkap</p>
                                            <p class="text-[11px] text-slate-500 leading-tight mt-0.5">Seluruh tabel database + seluruh berkas media R2/Lokal.</p>
                                        </div>
                                        <span class="mt-2.5 text-[10px] font-bold text-indigo-700 bg-indigo-100/70 px-2 py-0.5 rounded w-max">Rekomendasi</span>
                                    </label>

                                    <label
                                        class="p-3 rounded-xl border cursor-pointer transition-all flex flex-col justify-between"
                                        :class="formBackup.lingkup === 'database' ? 'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20' : 'border-slate-200 hover:border-slate-300 bg-white'"
                                    >
                                        <div>
                                            <div class="flex items-center justify-between">
                                                <Database class="h-4 w-4 text-emerald-600" />
                                                <input type="radio" value="database" v-model="formBackup.lingkup" class="text-indigo-600" />
                                            </div>
                                            <p class="font-bold text-slate-900 mt-2">Hanya Basis Data</p>
                                            <p class="text-[11px] text-slate-500 leading-tight mt-0.5">Seluruh tabel induk, anak, histori versi, & skema.</p>
                                        </div>
                                        <span class="mt-2.5 text-[10px] font-bold text-emerald-700 bg-emerald-100/70 px-2 py-0.5 rounded w-max">Cepat & Ringan</span>
                                    </label>

                                    <label
                                        class="p-3 rounded-xl border cursor-pointer transition-all flex flex-col justify-between"
                                        :class="formBackup.lingkup === 'media' ? 'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20' : 'border-slate-200 hover:border-slate-300 bg-white'"
                                    >
                                        <div>
                                            <div class="flex items-center justify-between">
                                                <HardDrive class="h-4 w-4 text-teal-600" />
                                                <input type="radio" value="media" v-model="formBackup.lingkup" class="text-indigo-600" />
                                            </div>
                                            <p class="font-bold text-slate-900 mt-2">Aset Media & Berkas</p>
                                            <p class="text-[11px] text-slate-500 leading-tight mt-0.5">Seluruh foto dokumentasi, penerimaan, & aset unit.</p>
                                        </div>
                                        <span class="mt-2.5 text-[10px] font-bold text-teal-700 bg-teal-100/70 px-2 py-0.5 rounded w-max">Berkas Media</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Cakupan Unit vs Semua SPPG (khusus Superadmin) -->
                            <div v-if="isSuperAdmin" class="space-y-2.5 pt-2 border-t border-slate-100">
                                <label class="font-bold text-slate-800 flex items-center gap-1.5">
                                    <Layers class="h-3.5 w-3.5 text-indigo-600" />
                                    <span>Cakupan SPPG</span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <label
                                        v-if="unitSppg?.id"
                                        class="p-3 rounded-xl border cursor-pointer flex items-start gap-2.5"
                                        :class="formBackup.cakupan_unit === 'unit' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'"
                                    >
                                        <input type="radio" value="unit" v-model="formBackup.cakupan_unit" class="text-indigo-600 mt-0.5" />
                                        <div>
                                            <p class="font-bold text-slate-900">{{ unitSppg.nama || 'Unit SPPG Aktif' }}</p>
                                            <p class="text-[11px] text-slate-500">Data &amp; media lengkap unit ({{ unitSppg.id_sppg || 'SPPG' }}).</p>
                                        </div>
                                    </label>

                                    <label
                                        class="p-3 rounded-xl border cursor-pointer flex items-start gap-2.5"
                                        :class="formBackup.cakupan_unit === 'platform' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'"
                                    >
                                        <input type="radio" value="platform" v-model="formBackup.cakupan_unit" class="text-indigo-600 mt-0.5" />
                                        <div>
                                            <p class="font-bold text-slate-900">Semua SPPG</p>
                                            <p class="text-[11px] text-slate-500">Semua unit SPPG, seluruh user, &amp; pengaturan layanan.</p>
                                        </div>
                                    </label>
                                </div>

                                <!-- Daftar SPPG yang Terjaring -->
                                <div
                                    v-if="capturedUnitsForBackup.length"
                                    class="p-3 rounded-xl border text-[11px] space-y-2"
                                    :class="formBackup.cakupan_unit === 'platform' ? 'bg-indigo-50/50 border-indigo-200' : 'bg-slate-50 border-slate-200'"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="font-bold text-slate-800">
                                            Daftar SPPG yang Terjaring ({{ capturedUnitsForBackup.length }} Unit)
                                        </p>
                                        <span
                                            class="px-2 py-0.5 rounded-md font-bold text-[10px]"
                                            :class="formBackup.cakupan_unit === 'platform' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                                        >
                                            {{ formBackup.cakupan_unit === 'platform' ? 'Semua SPPG' : 'Unit Tunggal' }}
                                        </span>
                                    </div>
                                    <div class="max-h-32 overflow-y-auto space-y-1.5 pr-1">
                                        <div
                                            v-for="(u, uIdx) in capturedUnitsForBackup"
                                            :key="u.id || uIdx"
                                            class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-white border border-slate-200/80"
                                        >
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 truncate">
                                                    {{ uIdx + 1 }}. {{ u.nama }}
                                                </p>
                                                <p v-if="u.wilayah" class="text-[10px] text-slate-500 truncate">{{ u.wilayah }}</p>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <span v-if="u.id_sppg" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold text-[10px]">
                                                    {{ u.id_sppg }}
                                                </span>
                                                <span v-if="u.status" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">
                                                    {{ u.status }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Format Kompresi & Enkripsi -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                                <div class="space-y-1.5">
                                    <label class="block font-bold text-slate-800">Format Kompresi Arsip</label>
                                    <select
                                        v-model="formBackup.format_kompresi"
                                        class="w-full text-xs rounded-lg border border-slate-300 p-2 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                    >
                                        <option value="zip">ZIP Archive (.zip) - Mendukung AES-256</option>
                                        <option value="tar_gz">TAR GZ (.tar.gz) - Tanpa Password</option>
                                    </select>
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <label class="font-bold text-slate-800 flex items-center gap-1.5">
                                            <Lock class="h-3.5 w-3.5 text-slate-400" />
                                            Enkripsi Password AES-256
                                        </label>
                                        <input type="checkbox" v-model="formBackup.gunakan_enkripsi" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                    </div>
                                    <input
                                        type="password"
                                        name="backup_archive_secret"
                                        autocomplete="new-password"
                                        data-lpignore="true"
                                        data-1p-ignore="true"
                                        data-bwignore="true"
                                        readonly
                                        @focus="unlockArchivePasswordInput"
                                        v-model="formBackup.kata_sandi"
                                        :disabled="!formBackup.gunakan_enkripsi"
                                        placeholder="Minimal 4 karakter..."
                                        class="w-full text-xs rounded-lg border border-slate-300 p-2 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-100 disabled:text-slate-400"
                                    />
                                </div>
                            </div>

                            <!-- 3. Catatan -->
                            <div class="space-y-1.5 pt-2 border-t border-slate-100">
                                <label class="block font-bold text-slate-800">Catatan / Deskripsi</label>
                                <textarea
                                    v-model="formBackup.catatan"
                                    rows="2"
                                    placeholder="Contoh: Cadangan sebelum penutupan periode atau pembaruan data..."
                                    class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                ></textarea>
                            </div>
                        </div>

                        <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2.5 shrink-0 text-xs">
                            <button
                                type="button"
                                @click="closeCreateBackupModal"
                                class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="isBusy"
                                @click="createBackupNow"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isBusy" class="h-4 w-4 animate-spin" />
                                <DatabaseBackup v-else class="h-4 w-4" />
                                <span>{{ isBusy ? 'Memulai...' : 'Mulai Cadangkan' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 2: PULIHKAN DATA (UNGGAH ARSIP EKSTERNAL) -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isUploadRestoreModalOpen"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeUploadRestoreModal"
                    class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="bg-white rounded-2xl max-w-2xl w-full border border-slate-200 shadow-lg overflow-hidden my-auto flex flex-col max-h-[92vh]">
                        <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-amber-50 text-amber-600 border border-amber-100 shrink-0">
                                    <RotateCcw class="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">Pulihkan Data dari Berkas Arsip</h3>
                                    <p class="text-xs text-slate-600">Mendukung berkas .zip dan .tar.gz dengan penyesuaian skema &amp; sequence otomatis.</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeUploadRestoreModal"
                                aria-label="Tutup modal pulihkan data"
                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
                            <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-rose-900 flex items-start gap-2.5">
                                <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                                <div>
                                    <p class="font-bold text-rose-950">Perhatian Sebelum Memulihkan:</p>
                                    <p class="text-rose-800/90 mt-0.5 leading-relaxed">
                                        Mode <strong>Pemulihan Langsung</strong> berjalan di latar belakang dan menggantikan data aktif saat ini (riwayat arsip cadangan tetap dipertahankan aman).
                                    </p>
                                </div>
                            </div>

                            <input
                                ref="externalFileInputRef"
                                type="file"
                                accept=".zip,.tar.gz,.tgz,.tar"
                                class="hidden"
                                @change="onSelectExternalFile"
                            />
                            <button
                                type="button"
                                class="w-full border-2 border-dashed rounded-2xl p-6 text-center transition-all cursor-pointer"
                                :class="isDraggingArchive ? 'border-indigo-600 bg-indigo-50/40' : 'border-slate-300 hover:border-indigo-500 bg-slate-50/50 hover:bg-indigo-50/20'"
                                @click="externalFileInputRef?.click()"
                                @dragover.prevent="isDraggingArchive = true"
                                @dragleave.prevent="isDraggingArchive = false"
                                @drop.prevent="handleArchiveDrop"
                            >
                                <div class="space-y-2">
                                    <div class="h-10 w-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center mx-auto">
                                        <UploadCloud class="h-5 w-5" />
                                    </div>
                                    <p class="font-bold text-slate-800">
                                        {{ externalRestoreFile ? externalRestoreFile.name : 'Tarik & lepas atau klik untuk memilih berkas cadangan' }}
                                    </p>
                                    <p class="text-[11px] text-slate-600">Format resmi SIPEGE: .zip atau .tar.gz (Maks. 500 MB)</p>
                                    <span
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-xs font-bold text-slate-700"
                                    >
                                        <FolderKanban class="h-3.5 w-3.5 text-slate-500" />
                                        <span>{{ externalRestoreFile ? 'Ganti Berkas' : 'Jelajahi Berkas' }}</span>
                                    </span>
                                </div>
                            </button>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div
                                    class="p-3 rounded-xl border flex items-start gap-2.5 transition-colors"
                                    :class="dryRunResult?.validation_token ? 'border-emerald-300 bg-emerald-50/70' : 'border-indigo-300 bg-indigo-50/40'"
                                >
                                    <span
                                        class="h-5 w-5 rounded-md text-[11px] font-bold flex items-center justify-center shrink-0 mt-0.5"
                                        :class="dryRunResult?.validation_token ? 'bg-emerald-600 text-white' : 'bg-indigo-600 text-white'"
                                    >
                                        <CheckCircle2 v-if="dryRunResult?.validation_token" class="h-3.5 w-3.5" />
                                        <span v-else>1</span>
                                    </span>
                                    <div>
                                        <p class="font-bold text-slate-900">1. Validasi Ketat Arsip (Wajib)</p>
                                        <p class="text-[11px] text-slate-600 mt-0.5">
                                            Cek manifest, struktur JSON, jumlah baris, PK, relasi FK, simulasi skema &amp; SHA-256 seluruh media.
                                        </p>
                                    </div>
                                </div>

                                <div
                                    class="p-3 rounded-xl border flex items-start gap-2.5 transition-colors"
                                    :class="dryRunResult?.validation_token ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200 bg-slate-50 opacity-75'"
                                >
                                    <span
                                        class="h-5 w-5 rounded-md text-[11px] font-bold flex items-center justify-center shrink-0 mt-0.5"
                                        :class="dryRunResult?.validation_token ? 'bg-rose-600 text-white' : 'bg-slate-300 text-slate-600'"
                                    >
                                        2
                                    </span>
                                    <div>
                                        <p class="font-bold text-slate-900">2. Pulihkan Penuh (Latar Belakang)</p>
                                        <p class="text-[11px] text-slate-600 mt-0.5">
                                            {{ dryRunResult?.validation_token ? 'Arsip lulus validasi. Ketik PULIHKAN untuk memulai pemulihan.' : 'Terkunci hingga Langkah 1 dinyatakan valid 100%.' }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="block font-bold text-slate-800 mb-1">Kata Sandi Enkripsi (Jika arsip diproteksi):</label>
                                <input
                                    type="password"
                                    name="restore_archive_secret"
                                    autocomplete="new-password"
                                    data-lpignore="true"
                                    data-1p-ignore="true"
                                    data-bwignore="true"
                                    readonly
                                    @focus="unlockArchivePasswordInput"
                                    v-model="externalRestorePassword"
                                    placeholder="Kosongkan bila arsip tidak dienkripsi..."
                                    class="w-full text-xs rounded-lg border border-slate-300 p-2 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                />
                            </div>

                            <div v-if="dryRunError" class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1">
                                <p class="font-bold flex items-center gap-1.5 text-rose-950">
                                    <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0" />
                                    Validasi Arsip Ditolak
                                </p>
                                <p class="text-[11px] leading-relaxed">{{ dryRunError }}</p>
                            </div>

                            <div v-if="dryRunResult" class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="font-bold flex items-center gap-1.5">
                                        <CheckCircle2 class="h-4 w-4 text-emerald-600 shrink-0" />
                                        Hasil Validasi Ketat (Lulus)
                                    </p>
                                    <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-semibold text-[10px]">
                                        Siap Dipulihkan
                                    </span>
                                </div>
                                <p class="text-[11px]">{{ dryRunResult.message }}</p>
                                <ul v-if="dryRunResult.checks?.length" class="space-y-1 pt-1 border-t border-emerald-200/80 text-[11px]">
                                    <li v-for="chk in dryRunResult.checks" :key="chk.key" class="flex items-start gap-1.5">
                                        <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0 mt-0.5" />
                                        <div>
                                            <span class="font-bold">{{ chk.label }}:</span>
                                            <span class="text-emerald-800 ml-1">{{ chk.detail }}</span>
                                        </div>
                                    </li>
                                </ul>
                                <div v-if="dryRunResult.included_units?.length" class="pt-1.5 border-t border-emerald-200 space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="font-bold text-[11px] text-emerald-950">
                                            SPPG yang Terjaring di Arsip ({{ dryRunResult.included_units.length }} Unit):
                                        </p>
                                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">
                                            {{ dryRunResult.manifest?.is_full_system ? 'Semua SPPG' : 'Unit SPPG' }}
                                        </span>
                                    </div>
                                    <div class="max-h-32 overflow-y-auto space-y-1 pr-1">
                                        <div
                                            v-for="(u, uIdx) in dryRunResult.included_units"
                                            :key="u.id || uIdx"
                                            class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-white/90 border border-emerald-200 text-[11px]"
                                        >
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 truncate">{{ uIdx + 1 }}. {{ u.nama }}</p>
                                                <p v-if="u.wilayah" class="text-[10px] text-slate-500 truncate">{{ u.wilayah }}</p>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <span v-if="u.id_sppg" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold text-[10px]">
                                                    {{ u.id_sppg }}
                                                </span>
                                                <span v-if="u.status" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold">
                                                    {{ u.status }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="hasSchemaAdaptations(dryRunResult.schema_adaptations)" class="pt-1.5 border-t border-emerald-200">
                                    <p class="font-bold text-[11px]">Penyesuaian Skema Otomatis:</p>
                                    <ul class="list-disc pl-5 text-[11px] font-mono">
                                        <li v-for="(info, tblName) in dryRunResult.schema_adaptations" :key="tblName">
                                            {{ tblName }}: {{ info.new_columns?.length ? '+' + info.new_columns.join(',') : '' }} {{ info.dropped_columns?.length ? '-' + info.dropped_columns.join(',') : '' }} {{ info.status || '' }}
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <div v-if="dryRunResult?.validation_token" class="space-y-1 pt-1">
                                <label class="block font-bold text-slate-800">Ketik "PULIHKAN" untuk mengaktifkan tombol pemulihan:</label>
                                <input
                                    type="text"
                                    v-model="externalRestoreConfirmInput"
                                    placeholder="Ketik PULIHKAN..."
                                    class="w-full text-xs font-mono font-bold p-2.5 rounded-lg border border-slate-300 uppercase focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                />
                            </div>
                        </div>

                        <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex flex-wrap items-center justify-between gap-2.5 shrink-0 text-xs">
                            <button
                                type="button"
                                :disabled="isBusy || !externalRestoreFile"
                                @click="executeExternalRestore('dry_run')"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <Loader2 v-if="isBusy" class="h-4 w-4 animate-spin" />
                                <FileCheck v-else class="h-4 w-4" />
                                <span>{{ dryRunResult?.validation_token ? 'Validasi Ulang' : '1. Validasi Berkas' }}</span>
                            </button>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="closeUploadRestoreModal"
                                    class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    :disabled="isBusy || !externalRestoreFile || !dryRunResult?.validation_token || externalRestoreConfirmInput.trim().toUpperCase() !== 'PULIHKAN'"
                                    @click="executeExternalRestore('direct')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                >
                                    <Loader2 v-if="isBusy" class="h-4 w-4 animate-spin" />
                                    <RotateCcw v-else class="h-4 w-4" />
                                    <span>2. Mulai Pulihkan</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 3: PRATINJAU ISI CADANGAN -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isPreviewModalOpen"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closePreviewModal"
                    class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="bg-white rounded-2xl max-w-3xl w-full border border-slate-200 shadow-lg overflow-hidden my-auto flex flex-col max-h-[90vh]">
                        <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 shrink-0">
                                    <Eye class="h-5 w-5" />
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-slate-900 truncate">Pratinjau Isi Arsip Cadangan</h3>
                                    <p class="text-[11px] font-mono text-indigo-700 truncate">{{ selectedPreviewItem?.filename }}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closePreviewModal"
                                aria-label="Tutup modal pratinjau cadangan"
                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
                            <div v-if="previewLoading" class="py-4 space-y-4">
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                    <div v-for="i in 4" :key="i" class="p-3 rounded-xl bg-slate-100 h-16"></div>
                                </div>
                                <div class="space-y-2">
                                    <div v-for="r in 6" :key="r" class="h-9 rounded-lg bg-slate-100"></div>
                                </div>
                            </div>

                            <div v-else-if="previewError" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 space-y-2">
                                <p class="font-bold">{{ previewError }}</p>
                                <div v-if="selectedPreviewItem?.encrypted" class="flex items-center gap-2 pt-1">
                                    <input
                                        type="password"
                                        name="preview_archive_secret_err"
                                        autocomplete="new-password"
                                        data-lpignore="true"
                                        data-1p-ignore="true"
                                        data-bwignore="true"
                                        readonly
                                        @focus="unlockArchivePasswordInput"
                                        v-model="previewPasswordInput"
                                        placeholder="Masukkan kata sandi enkripsi untuk membuka isi..."
                                        class="flex-1 text-xs rounded-lg border border-rose-300 px-3 py-1.5 bg-white"
                                    />
                                    <button
                                        type="button"
                                        @click="openPreviewModal(selectedPreviewItem, previewPasswordInput)"
                                        class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-bold text-xs cursor-pointer"
                                    >
                                        Buka Isi
                                    </button>
                                </div>
                            </div>

                            <template v-else-if="previewData">
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Total Tabel</p>
                                        <p class="text-sm font-bold text-slate-900 font-mono">{{ previewData.total_tables ?? 0 }} tabel</p>
                                    </div>
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Total Baris Data</p>
                                        <p class="text-sm font-bold text-slate-900 font-mono">{{ (previewData.total_rows ?? 0).toLocaleString('id-ID') }}</p>
                                    </div>
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Berkas Media</p>
                                        <p class="text-sm font-bold text-slate-900 font-mono">{{ previewData.media_count ?? 0 }} file</p>
                                    </div>
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Ukuran Arsip</p>
                                        <p class="text-sm font-bold text-indigo-700 font-mono">{{ previewData.ukuran }}</p>
                                    </div>
                                </div>

                                <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                                    <span>Dibuat: <strong>{{ previewData.created_at }}</strong> oleh <strong>{{ previewData.dibuat_oleh }}</strong></span>
                                    <span>Cakupan: <strong>{{ previewData.is_full_system ? 'Semua SPPG' : 'Unit SPPG' }}</strong> • {{ previewData.lokasi }}</span>
                                </div>

                                <div v-if="previewData.included_units?.length" class="p-3 rounded-xl bg-indigo-50/50 border border-indigo-200 space-y-1.5 text-[11px]">
                                    <p class="font-bold text-indigo-950">
                                        SPPG yang Terjaring di Arsip ({{ previewData.included_units.length }} Unit):
                                    </p>
                                    <div class="max-h-28 overflow-y-auto space-y-1 pr-1">
                                        <div
                                            v-for="(u, uIdx) in previewData.included_units"
                                            :key="u.id || uIdx"
                                            class="flex items-center justify-between gap-2 px-2.5 py-1 rounded-lg bg-white border border-indigo-100"
                                        >
                                            <span class="font-semibold text-slate-900 truncate">{{ uIdx + 1 }}. {{ u.nama }}</span>
                                            <span v-if="u.id_sppg" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono font-bold text-[10px] shrink-0">
                                                {{ u.id_sppg }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div
                                    v-if="previewData.requires_password_for_live_inspect"
                                    class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex flex-col sm:flex-row sm:items-center gap-2"
                                >
                                    <div class="flex-1 text-[11px]">
                                        <p class="font-bold">Arsip Terenkripsi AES-256</p>
                                        <p>Menampilkan ringkasan yang tersimpan. Masukkan kata sandi bila ingin memeriksa langsung isi berkas di dalam ZIP.</p>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <input
                                            type="password"
                                            name="preview_archive_secret_live"
                                            autocomplete="new-password"
                                            data-lpignore="true"
                                            data-1p-ignore="true"
                                            data-bwignore="true"
                                            readonly
                                            @focus="unlockArchivePasswordInput"
                                            v-model="previewPasswordInput"
                                            placeholder="Kata sandi ZIP..."
                                            class="w-36 text-xs rounded-lg border border-amber-300 px-2.5 py-1.5 bg-white"
                                        />
                                        <button
                                            type="button"
                                            @click="openPreviewModal(selectedPreviewItem, previewPasswordInput)"
                                            class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs cursor-pointer"
                                        >
                                            Buka Live
                                        </button>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 border-b border-slate-200 pb-2">
                                    <button
                                        type="button"
                                        @click="previewTab = 'tables'"
                                        :class="[
                                            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer',
                                            previewTab === 'tables' ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100',
                                        ]"
                                    >
                                        <Table class="h-3.5 w-3.5" />
                                        <span>Tabel Database ({{ previewData.tables?.length ?? 0 }})</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="previewTab = 'media'"
                                        :class="[
                                            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer',
                                            previewTab === 'media' ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100',
                                        ]"
                                    >
                                        <ImageIcon class="h-3.5 w-3.5" />
                                        <span>Berkas Media ({{ previewData.media_items?.length ?? 0 }})</span>
                                    </button>
                                </div>

                                <div v-if="previewTab === 'tables'" class="space-y-2.5">
                                    <div class="relative">
                                        <Search class="h-3.5 w-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                        <input
                                            type="text"
                                            v-model="previewTableSearch"
                                            placeholder="Filter nama tabel (mis. petugas, work_orders, penerimaans)..."
                                            class="w-full pl-8 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs"
                                        />
                                    </div>
                                    <div class="border border-slate-200 rounded-xl overflow-hidden max-h-64 overflow-y-auto">
                                        <table class="w-full text-left text-xs border-collapse">
                                            <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 sticky top-0">
                                                <tr>
                                                    <th class="py-2 px-3">Nama Tabel</th>
                                                    <th class="py-2 px-3 text-right w-28">Kolom</th>
                                                    <th class="py-2 px-3 text-right w-32">Jumlah Baris</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 font-mono text-[11px]">
                                                <tr v-for="t in filteredPreviewTables" :key="t.name" class="hover:bg-slate-50">
                                                    <td class="py-1.5 px-3 font-semibold text-slate-800">{{ t.name }}</td>
                                                    <td class="py-1.5 px-3 text-right text-slate-500">{{ t.columns_count ?? '-' }}</td>
                                                    <td class="py-1.5 px-3 text-right font-bold" :class="t.rows > 0 ? 'text-indigo-700' : 'text-slate-400'">
                                                        {{ t.rows.toLocaleString('id-ID') }}
                                                    </td>
                                                </tr>
                                                <tr v-if="filteredPreviewTables.length === 0">
                                                    <td colspan="3" class="py-6 text-center font-sans text-slate-400">Tidak ada data tabel di arsip ini.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div v-if="previewTab === 'media'" class="space-y-3">
                                    <div v-if="previewData.media_by_category?.length" class="flex flex-wrap gap-2">
                                        <span
                                            v-for="cat in previewData.media_by_category"
                                            :key="cat.category"
                                            class="px-2.5 py-1 rounded-lg bg-teal-50 border border-teal-200 text-teal-900 text-[11px] font-semibold"
                                        >
                                            {{ categoryLabel(cat.category) }}: <strong>{{ cat.count }}</strong> ({{ formatBytes(cat.bytes) }})
                                        </span>
                                    </div>

                                    <div class="relative">
                                        <Search class="h-3.5 w-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                        <input
                                            type="text"
                                            v-model="previewMediaSearch"
                                            placeholder="Filter nama berkas media atau kategori..."
                                            class="w-full pl-8 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs"
                                        />
                                    </div>

                                    <div class="border border-slate-200 rounded-xl overflow-hidden max-h-60 overflow-y-auto">
                                        <table class="w-full text-left text-xs border-collapse">
                                            <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 sticky top-0">
                                                <tr>
                                                    <th class="py-2 px-3">Nama Berkas</th>
                                                    <th class="py-2 px-3 w-40">Kategori</th>
                                                    <th class="py-2 px-3 text-right w-24">Ukuran</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 text-[11px]">
                                                <tr v-for="(m, i) in filteredPreviewMedia" :key="i" class="hover:bg-slate-50">
                                                    <td class="py-1.5 px-3 font-mono truncate max-w-[260px]" :title="m.path || m.original_name">
                                                        {{ m.original_name }}
                                                    </td>
                                                    <td class="py-1.5 px-3 text-slate-600">{{ categoryLabel(m.category) }}</td>
                                                    <td class="py-1.5 px-3 text-right font-mono font-semibold text-slate-700">{{ formatBytes(m.size_bytes) }}</td>
                                                </tr>
                                                <tr v-if="filteredPreviewMedia.length === 0">
                                                    <td colspan="3" class="py-6 text-center text-slate-400">Tidak ada berkas media pada arsip ini.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-between gap-2 shrink-0 text-xs">
                            <a
                                v-if="selectedPreviewItem?.download_url"
                                :href="selectedPreviewItem.download_url"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-bold"
                            >
                                <Download class="h-3.5 w-3.5" />
                                <span>Unduh Arsip</span>
                            </a>
                            <div class="flex items-center gap-2 ml-auto">
                                <button
                                    type="button"
                                    @click="closePreviewModal"
                                    class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer"
                                >
                                    Tutup
                                </button>
                                <button
                                    type="button"
                                    @click="openRestoreFromPreview"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold cursor-pointer"
                                >
                                    <RotateCcw class="h-3.5 w-3.5" />
                                    <span>Pulihkan dari Arsip Ini</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 4: DETAIL RIWAYAT PEMULIHAN -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isRestoreLogDetailOpen"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeRestoreLogDetail"
                    class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="bg-white rounded-2xl max-w-lg w-full border border-slate-200 shadow-lg p-5 space-y-4 my-auto text-xs">
                        <div class="flex items-start justify-between border-b border-slate-100 pb-3">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-amber-50 text-amber-600 border border-amber-100">
                                    <RotateCcw class="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">Detail Riwayat Pemulihan</h3>
                                    <p class="text-[11px] font-mono text-indigo-700 truncate">{{ selectedRestoreLog?.filename }}</p>
                                </div>
                            </div>
                            <button type="button" @click="closeRestoreLogDetail" aria-label="Tutup detail riwayat pemulihan" class="p-1 text-slate-500 hover:text-slate-700 rounded-lg cursor-pointer">
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="space-y-3">
                            <div class="grid grid-cols-2 gap-2.5">
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <p class="text-[10px] text-slate-500 uppercase">Tabel Dipulihkan</p>
                                    <p class="text-sm font-bold text-slate-900 font-mono">{{ selectedRestoreLog?.restored_tables ?? 0 }} tabel</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <p class="text-[10px] text-slate-500 uppercase">Baris Data</p>
                                    <p class="text-sm font-bold text-slate-900 font-mono">{{ (selectedRestoreLog?.restored_rows ?? 0).toLocaleString('id-ID') }}</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <p class="text-[10px] text-slate-500 uppercase">Media Dipulihkan</p>
                                    <p class="text-sm font-bold text-slate-900 font-mono">{{ selectedRestoreLog?.media_restored ?? 0 }} berkas</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <p class="text-[10px] text-slate-500 uppercase">Sequence Reset</p>
                                    <p class="text-sm font-bold text-slate-900 font-mono">{{ selectedRestoreLog?.sequences_reset ?? 0 }}</p>
                                </div>
                            </div>

                            <div v-if="selectedRestoreLog?.included_units?.length" class="p-3 rounded-xl bg-amber-50/60 border border-amber-200 space-y-1.5">
                                <p class="font-bold text-amber-950">
                                    SPPG yang Dipulihkan ({{ selectedRestoreLog.included_units.length }} Unit):
                                </p>
                                <div class="max-h-28 overflow-y-auto space-y-1 pr-1">
                                    <div
                                        v-for="(u, uIdx) in selectedRestoreLog.included_units"
                                        :key="u.id || uIdx"
                                        class="flex items-center justify-between gap-2 px-2 py-1 rounded-lg bg-white border border-amber-200/70"
                                    >
                                        <span class="font-semibold text-slate-900 truncate">{{ uIdx + 1 }}. {{ u.nama }}</span>
                                        <span v-if="u.id_sppg" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono font-bold text-[10px] shrink-0">
                                            {{ u.id_sppg }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                                <p class="text-slate-500">Pelaksana:</p>
                                <p class="font-bold text-indigo-700">{{ selectedRestoreLog?.dibuat_oleh_jabatan }}</p>
                                <p class="font-semibold text-slate-900">{{ selectedRestoreLog?.dibuat_oleh }}</p>
                                <p class="text-[11px] text-slate-500 pt-1">Waktu: {{ selectedRestoreLog?.created_at }}</p>
                            </div>

                            <div v-if="hasSchemaAdaptations(selectedRestoreLog?.schema_adaptations)" class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 space-y-1">
                                <p class="font-bold text-indigo-900">Penyesuaian Skema Otomatis:</p>
                                <ul class="list-disc pl-5 text-[11px] font-mono text-slate-700">
                                    <li v-for="(info, tblName) in selectedRestoreLog.schema_adaptations" :key="tblName">
                                        {{ tblName }}: {{ info.new_columns?.length ? '+' + info.new_columns.join(',') : '' }} {{ info.dropped_columns?.length ? '-' + info.dropped_columns.join(',') : '' }} {{ info.status || '' }}
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex justify-end">
                            <button
                                type="button"
                                @click="closeRestoreLogDetail"
                                class="px-4 py-2 rounded-lg bg-slate-900 text-white font-bold cursor-pointer"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 5: VALIDASI & KONFIRMASI PULIHKAN DARI ARSIP RIWAYAT -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isRestoreModalOpen"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeRestoreModal"
                    class="fixed inset-0 z-[99999] min-h-[100dvh] w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-2.5 sm:p-5 animate-in fade-in duration-200"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="bg-white rounded-2xl max-w-lg w-full max-h-[92dvh] flex flex-col border border-slate-200 shadow-lg p-4 sm:p-5 gap-3.5 my-auto overflow-hidden">
                        <div class="flex items-start justify-between border-b border-slate-100 pb-3 shrink-0">
                            <div class="flex items-center gap-2.5 text-rose-600">
                                <div class="p-2 rounded-xl bg-rose-100">
                                    <AlertTriangle class="h-5 w-5 text-rose-600" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">Validasi &amp; Pulihkan Data</h3>
                                    <p class="text-xs text-slate-600">Pemulihan berjalan di latar belakang + adaptasi skema otomatis.</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeRestoreModal"
                                aria-label="Tutup modal validasi pemulihan"
                                class="text-slate-500 hover:text-slate-700 p-1 rounded-lg cursor-pointer"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="space-y-3 text-xs flex-1 min-h-0 overflow-y-auto pr-0.5">
                            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 font-mono space-y-1">
                                <div class="flex items-center justify-between gap-2 font-sans">
                                    <p class="font-bold text-slate-800">Berkas yang akan dipulihkan:</p>
                                    <span
                                        class="px-2 py-0.5 rounded text-[10px] font-bold"
                                        :class="selectedBackupForRestore?.is_full_system ? 'bg-violet-100 text-violet-800' : 'bg-indigo-100 text-indigo-800'"
                                    >
                                        {{ selectedBackupForRestore?.is_full_system ? 'Semua SPPG' : 'Unit SPPG' }}
                                    </span>
                                </div>
                                <p class="text-indigo-700 font-bold truncate">{{ selectedBackupForRestore?.filename }}</p>
                                <p class="text-slate-500 text-[11px]">
                                    Ukuran: {{ selectedBackupForRestore?.ukuran }} • Dibuat: {{ selectedBackupForRestore?.created_at }}
                                </p>
                            </div>

                            <div
                                v-if="(modalInspectResult?.included_units || selectedBackupForRestore?.included_units)?.length"
                                class="p-3 rounded-xl bg-indigo-50/50 border border-indigo-200 space-y-1.5 text-[11px]"
                            >
                                <p class="font-bold text-indigo-950">
                                    SPPG yang Terjaring di Arsip ({{ (modalInspectResult?.included_units || selectedBackupForRestore?.included_units).length }} Unit):
                                </p>
                                <div class="max-h-28 overflow-y-auto space-y-1 pr-1">
                                    <div
                                        v-for="(u, uIdx) in (modalInspectResult?.included_units || selectedBackupForRestore?.included_units)"
                                        :key="u.id || uIdx"
                                        class="flex items-center justify-between gap-2 px-2.5 py-1 rounded-lg bg-white border border-indigo-100"
                                    >
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900 truncate">{{ uIdx + 1 }}. {{ u.nama }}</p>
                                            <p v-if="u.wilayah" class="text-[10px] text-slate-500 truncate">{{ u.wilayah }}</p>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span v-if="u.id_sppg" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono font-bold text-[10px]">
                                                {{ u.id_sppg }}
                                            </span>
                                            <span v-if="u.status" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">
                                                {{ u.status }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-rose-900 text-xs">
                                <p class="font-bold">Alur Wajib 2 Langkah:</p>
                                <p class="mt-0.5 text-rose-800/90 leading-relaxed">
                                    Tekan <strong>1. Uji Validasi (Dry Run)</strong> terlebih dahulu untuk memeriksa keutuhan JSON, relasi FK, adaptasi kolom, &amp; SHA-256 media. Tombol <strong>2. Mulai Pulihkan</strong> terkunci hingga arsip dinyatakan valid 100%.
                                </p>
                            </div>

                            <div v-if="selectedBackupForRestore?.encrypted" class="space-y-1">
                                <label class="block font-bold text-slate-800">Kata Sandi Arsip Terenkripsi:</label>
                                <input
                                    type="password"
                                    name="history_restore_archive_secret"
                                    autocomplete="new-password"
                                    data-lpignore="true"
                                    data-1p-ignore="true"
                                    data-bwignore="true"
                                    readonly
                                    @focus="unlockArchivePasswordInput"
                                    v-model="restorePasswordInput"
                                    placeholder="Masukkan kata sandi enkripsi arsip..."
                                    class="w-full text-xs p-2.5 rounded-lg border border-slate-300 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                />
                            </div>

                            <div v-if="modalInspectError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1 text-[11px]">
                                <p class="font-bold flex items-center gap-1.5">
                                    <AlertTriangle class="h-3.5 w-3.5 text-rose-600 shrink-0" />
                                    Validasi Arsip Gagal
                                </p>
                                <p>{{ modalInspectError }}</p>
                            </div>

                            <div v-if="modalInspectResult" class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 space-y-1.5 text-[11px]">
                                <p class="font-bold flex items-center gap-1.5">
                                    <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                    {{ modalInspectResult.message }}
                                </p>
                                <ul v-if="modalInspectResult.checks?.length" class="space-y-1 pt-1 border-t border-emerald-200/80">
                                    <li v-for="chk in modalInspectResult.checks" :key="chk.key" class="flex items-start gap-1.5">
                                        <CheckCircle2 class="h-3 w-3 text-emerald-600 shrink-0 mt-0.5" />
                                        <div>
                                            <span class="font-bold">{{ chk.label }}:</span>
                                            <span class="text-emerald-800 ml-1">{{ chk.detail }}</span>
                                        </div>
                                    </li>
                                </ul>
                            </div>

                            <div v-if="modalInspectResult?.validation_token" class="space-y-1">
                                <label class="block font-bold text-slate-800">Ketik "PULIHKAN" untuk membuka tombol pulihkan:</label>
                                <input
                                    type="text"
                                    v-model="restoreConfirmationInput"
                                    placeholder="Ketik PULIHKAN..."
                                    class="w-full text-xs font-mono font-bold p-2.5 rounded-lg border border-slate-300 uppercase focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                />
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2 shrink-0">
                            <button
                                type="button"
                                :disabled="isBusy"
                                @click="executeRestoreFromHistory('dry_run')"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-40"
                            >
                                <Loader2 v-if="isBusy" class="h-3.5 w-3.5 animate-spin" />
                                <FileCheck v-else class="h-3.5 w-3.5" />
                                <span>{{ modalInspectResult?.validation_token ? 'Validasi Ulang' : '1. Uji Validasi (Dry Run)' }}</span>
                            </button>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="closeRestoreModal"
                                    class="px-4 py-2 rounded-lg border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    :disabled="isBusy || !modalInspectResult?.validation_token || restoreConfirmationInput.trim().toUpperCase() !== 'PULIHKAN'"
                                    @click="executeRestoreFromHistory('direct')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-2xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                                >
                                    <Loader2 v-if="isBusy" class="h-3.5 w-3.5 animate-spin" />
                                    <RotateCcw v-else class="h-3.5 w-3.5" />
                                    <span>2. Mulai Pulihkan</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 6: AKSI BARIS RIWAYAT CADANGAN / PEMULIHAN -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isRowActionModalOpen && selectedRowActionItem"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeRowActionModal"
                    class="fixed inset-0 z-[99998] min-h-[100dvh] w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-2.5 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <button type="button" aria-label="Tutup modal aksi" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeRowActionModal"></button>
                    <div class="relative z-10 bg-white rounded-2xl max-w-md w-full max-h-[92dvh] flex flex-col border border-slate-200 shadow-lg overflow-hidden my-auto text-xs">
                        <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="p-2 rounded-xl border shrink-0"
                                    :class="selectedRowActionItem.aktivitas === 'pemulihan'
                                        ? 'bg-amber-50 text-amber-600 border-amber-100'
                                        : 'bg-indigo-50 text-indigo-600 border-indigo-100'"
                                >
                                    <RotateCcw v-if="selectedRowActionItem.aktivitas === 'pemulihan'" class="h-5 w-5" />
                                    <DatabaseBackup v-else class="h-5 w-5" />
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            class="px-2 py-0.5 rounded text-[10px] font-bold"
                                            :class="selectedRowActionItem.aktivitas === 'pemulihan'
                                                ? 'bg-amber-100 text-amber-800'
                                                : 'bg-indigo-100 text-indigo-800'"
                                        >
                                            {{ selectedRowActionItem.aktivitas === 'pemulihan' ? 'Riwayat Pemulihan' : 'Arsip Cadangan' }}
                                        </span>
                                        <span
                                            v-if="selectedRowActionItem.is_full_system"
                                            class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-violet-100 text-violet-800"
                                        >
                                            Semua SPPG
                                        </span>
                                    </div>
                                    <h3 class="text-sm font-bold text-slate-900 truncate mt-1" :title="selectedRowActionItem.filename">
                                        {{ selectedRowActionItem.filename }}
                                    </h3>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeRowActionModal"
                                aria-label="Tutup modal aksi baris"
                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4 flex-1 min-h-0 overflow-y-auto">
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5 text-[11px]">
                                <div class="flex items-center justify-between gap-2 text-slate-600">
                                    <span>Waktu: <strong class="text-slate-900 font-mono">{{ selectedRowActionItem.created_at }}</strong></span>
                                    <span>Ukuran: <strong class="text-slate-900 font-mono">{{ selectedRowActionItem.ukuran }}</strong></span>
                                </div>
                                <p class="text-slate-600">
                                    Pelaksana: <strong class="text-indigo-700">{{ selectedRowActionItem.dibuat_oleh_jabatan }}</strong> - <strong class="text-slate-900">{{ selectedRowActionItem.dibuat_oleh }}</strong>
                                </p>
                                <div v-if="selectedRowActionItem.included_units?.length" class="pt-1 flex flex-wrap gap-1">
                                    <span
                                        v-for="(u, idx) in selectedRowActionItem.included_units"
                                        :key="u.id || idx"
                                        class="px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700 font-medium text-[10px]"
                                    >
                                        {{ u.nama }} <span v-if="u.id_sppg" class="font-mono font-bold text-indigo-700">({{ u.id_sppg }})</span>
                                    </span>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <button
                                    type="button"
                                    @click="triggerRowPreview"
                                    class="w-full flex items-center gap-3 p-3 rounded-xl border border-slate-200 hover:border-indigo-300 hover:bg-indigo-50/50 text-left transition-colors cursor-pointer group"
                                >
                                    <div class="p-2 rounded-lg bg-indigo-50 text-indigo-600 group-hover:bg-indigo-100 shrink-0">
                                        <Eye class="h-4 w-4" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-slate-900">
                                            {{ selectedRowActionItem.aktivitas === 'pemulihan' ? 'Lihat Detail Pemulihan' : 'Pratinjau Isi Cadangan' }}
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ selectedRowActionItem.aktivitas === 'pemulihan' ? 'Tampilkan jumlah tabel, baris, media, & SPPG yang dipulihkan.' : 'Periksa daftar tabel, baris data, SPPG terjaring, & berkas media.' }}
                                        </p>
                                    </div>
                                </button>

                                <a
                                    v-if="selectedRowActionItem.aktivitas !== 'pemulihan' && selectedRowActionItem.download_url"
                                    :href="selectedRowActionItem.download_url"
                                    @click="closeRowActionModal"
                                    class="w-full flex items-center gap-3 p-3 rounded-xl border border-slate-200 hover:border-indigo-300 hover:bg-indigo-50/50 text-left transition-colors cursor-pointer group"
                                >
                                    <div class="p-2 rounded-lg bg-slate-100 text-slate-700 group-hover:bg-indigo-100 group-hover:text-indigo-700 shrink-0">
                                        <Download class="h-4 w-4" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-slate-900">Unduh Berkas Arsip</p>
                                        <p class="text-[11px] text-slate-500">Simpan salinan berkas {{ selectedRowActionItem.format_kompresi === 'tar_gz' ? '.tar.gz' : '.zip' }} ke perangkat Anda.</p>
                                    </div>
                                </a>

                                <button
                                    v-if="selectedRowActionItem.aktivitas !== 'pemulihan'"
                                    type="button"
                                    @click="triggerRowRestore"
                                    class="w-full flex items-center gap-3 p-3 rounded-xl border border-amber-200 bg-amber-50/30 hover:border-amber-400 hover:bg-amber-50 text-left transition-colors cursor-pointer group"
                                >
                                    <div class="p-2 rounded-lg bg-amber-100 text-amber-700 shrink-0">
                                        <RotateCcw class="h-4 w-4" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-amber-950">Validasi &amp; Pulihkan Data</p>
                                        <p class="text-[11px] text-amber-800/80">Uji integritas arsip terlebih dahulu sebelum memulihkan data aktif.</p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    :disabled="isBusy"
                                    @click="triggerRowDelete"
                                    class="w-full flex items-center gap-3 p-3 rounded-xl border border-rose-200 bg-rose-50/30 hover:border-rose-400 hover:bg-rose-50 text-left transition-colors cursor-pointer disabled:opacity-50 group"
                                >
                                    <div class="p-2 rounded-lg bg-rose-100 text-rose-600 shrink-0">
                                        <Trash2 class="h-4 w-4" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-rose-900">
                                            {{ selectedRowActionItem.aktivitas === 'pemulihan' ? 'Hapus Catatan Pemulihan' : 'Hapus Arsip Cadangan' }}
                                        </p>
                                        <p class="text-[11px] text-rose-700/80">
                                            {{ selectedRowActionItem.aktivitas === 'pemulihan' ? 'Hapus log riwayat pemulihan ini dari daftar.' : 'Hapus permanen berkas arsip dari penyimpanan & daftar riwayat.' }}
                                        </p>
                                    </div>
                                </button>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-3 border-t border-slate-100 bg-slate-50 flex justify-end shrink-0">
                            <button
                                type="button"
                                @click="closeRowActionModal"
                                class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer text-center"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ════════════════════════════════════════════════════════════ -->
            <!-- MODAL 7: KONFIRMASI HAPUS ARSIP / RIWAYAT -->
            <!-- ════════════════════════════════════════════════════════════ -->
            <Teleport to="body">
                <div
                    v-if="isDeleteModalOpen && selectedItemToDelete"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closeDeleteConfirmModal"
                    class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <button type="button" aria-label="Tutup modal hapus" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeDeleteConfirmModal"></button>
                    <div class="relative z-10 bg-white rounded-2xl max-w-md w-full border border-slate-200 shadow-lg p-5 space-y-4 my-auto text-xs">
                        <div class="flex items-start justify-between border-b border-slate-100 pb-3">
                            <div class="flex items-center gap-2.5 text-rose-600">
                                <div class="p-2 rounded-xl bg-rose-100 shrink-0">
                                    <Trash2 class="h-5 w-5 text-rose-600" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">
                                        {{ selectedItemToDelete.aktivitas === 'pemulihan' ? 'Hapus Catatan Pemulihan?' : 'Hapus Arsip Cadangan?' }}
                                    </h3>
                                    <p class="text-[11px] text-slate-600">Tindakan ini bersifat permanen dan tidak dapat dibatalkan.</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeDeleteConfirmModal"
                                aria-label="Tutup modal hapus arsip"
                                class="p-1 text-slate-500 hover:text-slate-700 rounded-lg cursor-pointer"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1">
                            <p class="font-bold">Berkas / Riwayat yang akan dihapus:</p>
                            <p class="font-mono font-bold text-rose-950 break-all">{{ selectedItemToDelete.filename }}</p>
                            <p class="text-[11px] text-rose-800/80">
                                Ukuran: {{ selectedItemToDelete.ukuran }} • Waktu: {{ selectedItemToDelete.created_at }}
                            </p>
                        </div>

                        <div class="pt-2 border-t border-slate-100 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="closeDeleteConfirmModal"
                                class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="isBusy"
                                @click="confirmDeleteBackup"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isBusy" class="h-3.5 w-3.5 animate-spin" />
                                <Trash2 v-else class="h-3.5 w-3.5" />
                                <span>Ya, Hapus Permanen</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>
    </AppLayout>
</template>
