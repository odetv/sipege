<script setup>
import { ref, computed } from "vue";
import { Deferred, Head, router, usePage, useForm, Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import {
    Users,
    UserCheck,
    UserX,
    Shield,
    ShieldCheck,
    Search,
    RotateCcw,
    CheckCircle2,
    AlertCircle,
    Eye,
    Edit,
    Trash2,
    MailCheck,
    Building2,
    CreditCard,
    X,
    Clock,
    Phone,
    Mail,
    Check,
    Calendar,
    ExternalLink,
    Zap,
    User,
    MoreVertical,
    XCircle,
    LogIn,
    CornerDownRight,
    Send,
    AlertTriangle,
} from "lucide-vue-next";
import { clearTenantClientCaches } from "@/Services/htmlSanitizer";

const props = defineProps({
    pendingUsers: {
        type: Array,
        default: () => [],
    },
    unpaidUsers: {
        type: Array,
        default: () => [],
    },
    deactivatedUsers: {
        type: Array,
        default: () => [],
    },
    users: {
        type: Object,
        default: () => ({ data: [], links: [], from: 0, to: 0, total: 0 }),
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    daftar_paket: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();

// Current logged in user ID & privilege flag
const currentUserId = computed(() => page.props.auth?.user?.id);
const isSuperAdmin = computed(() =>
    Boolean(
        page.props.auth?.isSuperAdmin ||
            page.props.auth?.user?.role === "superadmin",
    ),
);
function isCurrentUser(u) {
    return u && u.id === currentUserId.value;
}
function canManageUser(u) {
    if (!u || isCurrentUser(u)) return false;
    if (isSuperAdmin.value) return u.role !== "superadmin";
    return u.role !== "superadmin" && u.role !== "administrator";
}

const impersonatingUserId = ref(null);
function canImpersonateUser(u) {
    return Boolean(
        isSuperAdmin.value &&
            u &&
            !isCurrentUser(u) &&
            u.role !== "superadmin" &&
            !page.props.impersonation?.active,
    );
}

function impersonateUser(u) {
    if (!canImpersonateUser(u) || impersonatingUserId.value) return;
    impersonatingUserId.value = u.id;
    closeRowActionMenu();
    closeDetail();
    clearTenantClientCaches();
    router.post(
        route("admin.pengguna.impersonate", u.id, false),
        {},
        {
            onFinish: () => {
                impersonatingUserId.value = null;
            },
        },
    );
}

// State Filter
const search = ref(props.filters.search || "");
const role = ref(props.filters.role || "");
const paket = ref(props.filters.paket || "");
const statusPembayaran = ref(props.filters.status_pembayaran || "");
const statusOnboarding = ref(props.filters.status_onboarding || "");
const emailVerified = ref(props.filters.email_verified || "");
const statusAktif = ref(props.filters.status_aktif || "");

// State Modals
const selectedUser = ref(null);
const showDetailModal = ref(false);
const showEditRoleModal = ref(false);
const activeDetailTab = ref("profil"); // 'profil' | 'unit' | 'langganan'

// Delete Modal State
const showDeleteModal = ref(false);
const userToDelete = ref(null);
const isDeleting = ref(false);

// Verify Email Modal State
const showVerifyModal = ref(false);
const userToVerify = ref(null);

// Approve / Reject Subscription Modal State
const showApproveSubModal = ref(false);
const userToApproveSub = ref(null);
const isApprovingSub = ref(false);
const isRejectingSub = ref(false);
const showRejectForm = ref(false);
const rejectReasonInput = ref("");
const approveRoleInput = ref("member");

// Row Action Dropdown State (Teleported)
const openActionUserId = ref(null);
const activeActionUser = ref(null);
const actionDropdownPos = ref({ top: 0, right: 0 });

// Toggle Status (Nonaktifkan / Aktifkan Akun) Modal State
const showStatusModal = ref(false);
const userToToggleStatus = ref(null);
const statusForm = useForm({
    is_active: false,
    alasan_nonaktif: "",
});

// Form Edit Role & Status
const editForm = useForm({
    role: "member",
    jabatan: "",
    paket_langganan: "basic",
    status_pembayaran: "lunas",
    status_onboarding: "selesai",
    tgl_pembayaran: "",
    tgl_berakhir_langganan: "",
});

const jabatanOptionsList = [
    "Kepala SPPG",
    "Pengawas Keuangan",
    "Pengawas Gizi",
    "Admin",
    "Koordinator",
    "Koordinator Lapangan",
    "Chef",
    "Persiapan",
    "Pengolahan",
    "Pemorsian",
    "Pengemudi",
    "Cuci Ompreng",
    "Kebersihan",
    "Keamanan",
];

// Debounce timer for search
let searchTimer = null;

function applyFilters() {
    router.get(
        route("admin.pengguna.index"),
        {
            search: search.value || undefined,
            role: role.value || undefined,
            paket: paket.value || undefined,
            status_pembayaran: statusPembayaran.value || undefined,
            status_onboarding: statusOnboarding.value || undefined,
            email_verified: emailVerified.value || undefined,
            status_aktif: statusAktif.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
}

function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        applyFilters();
    }, 450);
}

function resetFilters() {
    search.value = "";
    role.value = "";
    paket.value = "";
    statusPembayaran.value = "";
    statusOnboarding.value = "";
    emailVerified.value = "";
    statusAktif.value = "";
    router.get(route("admin.pengguna.index"), {}, { preserveState: false });
}

const proofPreview = ref({ open: false, url: "", title: "" });
function openProofPreview(url, userObj = null) {
    if (!url) return;
    proofPreview.value = {
        open: true,
        url,
        title: userObj ? (userObj.nama_lengkap || userObj.nama || "Pengguna") : "Bukti Transfer",
    };
}
function closeProofPreview() {
    proofPreview.value = { open: false, url: "", title: "" };
}

const resendingSetupUserId = ref(null);
function resendUserAccountSetup(u) {
    if (!u || resendingSetupUserId.value === u.id) return;
    resendingSetupUserId.value = u.id;
    router.post(
        route("admin.pengguna.resend-setup", u.id),
        { expiry_hours: 72 },
        {
            preserveScroll: true,
            onFinish: () => {
                resendingSetupUserId.value = null;
            },
        }
    );
}

// Role Formatter: Kanonik (guest, member, administrator, superadmin)
function formatRole(r) {
    if (!r) return "Guest";
    const s = String(r).toLowerCase().trim();
    if (s === "superadmin") return "Superadmin";
    if (s === "administrator") return "Administrator";
    if (s === "member") return "Member";
    return "Guest";
}

function formatHumanStatus(val, map = {}) {
    if (!val) return "-";
    const key = String(val).toLowerCase().trim();
    if (map[key]) return map[key];
    return key
        .replace(/_/g, " ")
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
}

function formatStatusPembayaran(val) {
    return formatHumanStatus(val, {
        lunas: "Lunas",
        menunggu_pembayaran: "Menunggu Pembayaran",
        belum_bayar: "Belum Bayar",
    });
}

function formatStatusOnboarding(val) {
    return formatHumanStatus(val, {
        selesai: "Selesai",
        sedang_mengisi: "Draft (Sedang Mengisi)",
        menunggu_data: "Menunggu Data",
        belum_mulai: "Belum Mengisi",
    });
}

function formatSiklusLangganan(val) {
    return formatHumanStatus(val, {
        "3_hari": "3 Hari",
        bulanan: "Bulanan",
        tahunan: "Tahunan",
    });
}

// Detail Modal Actions
function openDetail(u) {
    selectedUser.value = u;
    activeDetailTab.value = "profil";
    showDetailModal.value = true;
}

function closeDetail() {
    showDetailModal.value = false;
    selectedUser.value = null;
}

// Edit Role Modal Actions
function openEditRole(u) {
    if (isCurrentUser(u)) {
        return;
    }
    selectedUser.value = u;
    editForm.role = u.role || "guest";
    editForm.jabatan = u.jabatan || "";
    editForm.paket_langganan = u.paket_langganan || "basic";
    editForm.status_pembayaran = u.status_pembayaran || "menunggu_pembayaran";
    editForm.status_onboarding = u.status_onboarding || "belum_mulai";
    editForm.tgl_pembayaran = u.tgl_pembayaran_date || "";
    editForm.tgl_berakhir_langganan = u.tgl_berakhir_langganan_date || "";
    showEditRoleModal.value = true;
}

function closeEditRole() {
    showEditRoleModal.value = false;
    selectedUser.value = null;
    editForm.reset();
    editForm.clearErrors();
}

function resetEditChanges() {
    if (!selectedUser.value) return;
    const u = selectedUser.value;
    editForm.role = u.role || "guest";
    editForm.jabatan = u.jabatan || "";
    editForm.paket_langganan = u.paket_langganan || "basic";
    editForm.status_pembayaran = u.status_pembayaran || "menunggu_pembayaran";
    editForm.status_onboarding = u.status_onboarding || "belum_mulai";
    editForm.tgl_pembayaran = u.tgl_pembayaran_date || "";
    editForm.tgl_berakhir_langganan = u.tgl_berakhir_langganan_date || "";
    editForm.clearErrors();
}

const isTrialLocked = computed(() => {
    const u = selectedUser.value;
    if (!u) return false;
    return Boolean(
        u.has_used_trial &&
            !(
                u.paket_langganan === "free" &&
                u.status_pembayaran === "lunas" &&
                u.is_subscription_active
            ),
    );
});

const editRoleOptions = computed(() => {
    if (isSuperAdmin.value) {
        return [
            {
                value: "guest",
                label: "Guest",
                hint: "Hanya melihat halaman tunggu & pemilihan paket langganan.",
            },
            {
                value: "member",
                label: "Member",
                hint: "Akses operasional penuh untuk unit SPPG yang terhubung.",
            },
            {
                value: "administrator",
                label: "Administrator",
                hint: "Akses penuh manajemen unit SPPG dan kontrol pengguna.",
            },
        ];
    }

    return [
        {
            value: "guest",
            label: "Guest",
            hint: "Akses terbatas / menunggu aktivasi staf unit SPPG.",
        },
        {
            value: "member",
            label: "Member",
            hint: "Akses operasional staf unit SPPG sesuai jabatan & Hak Akses.",
        },
    ];
});

const editStatusPembayaranOptions = [
    { value: "belum_bayar", label: "Belum Bayar", tone: "rose" },
    { value: "menunggu_pembayaran", label: "Menunggu", tone: "amber" },
    { value: "lunas", label: "Lunas", tone: "emerald" },
];

const editStatusOnboardingOptions = [
    { value: "belum_mulai", label: "Belum Mengisi", tone: "slate" },
    { value: "sedang_mengisi", label: "Draft (Sedang Mengisi)", tone: "blue" },
    { value: "menunggu_data", label: "Menunggu Data", tone: "amber" },
    { value: "selesai", label: "Selesai", tone: "emerald" },
];

const editPaketOptions = computed(() => {
    const paketSource = props.daftar_paket || {};
    const fallback = {
        free: { nama: "Paket Free", badge: "Trial 3 Hari" },
        basic: { nama: "Paket Basic", badge: "100rb / bln" },
        standart: { nama: "Paket Standart", badge: "200rb / bln" },
        pro: { nama: "Paket Pro", badge: "350rb / bln" },
    };
    return ["free", "basic", "standart", "pro"].map((key) => {
        const info = paketSource[key] || fallback[key];
        const shortName = (info.nama || key).replace(/^Paket\s+/i, "");
        return {
            value: key,
            label: shortName,
            badge: info.badge || fallback[key].badge,
            disabled: key === "free" && isTrialLocked.value,
        };
    });
});

function formatLocalIsoDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, "0");
    const d = String(date.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function parseLocalIsoDate(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
    const [y, m, d] = str.split("-").map(Number);
    return new Date(y, m - 1, d);
}

function formatTanggalIndoRingkas(str) {
    const dt = parseLocalIsoDate(str);
    if (!dt) return "-";
    return new Intl.DateTimeFormat("id-ID", {
        day: "2-digit",
        month: "short",
        year: "numeric",
    }).format(dt);
}

function applyDurationPreset({ days = 0, months = 0, years = 0 }) {
    const existingStart = parseLocalIsoDate(editForm.tgl_pembayaran);
    const base = existingStart || new Date();
    const start = new Date(base.getFullYear(), base.getMonth(), base.getDate());
    editForm.tgl_pembayaran = formatLocalIsoDate(start);

    const end = new Date(start.getFullYear(), start.getMonth(), start.getDate());
    if (years) end.setFullYear(end.getFullYear() + years);
    if (months) end.setMonth(end.getMonth() + months);
    if (days) end.setDate(end.getDate() + days);
    editForm.tgl_berakhir_langganan = formatLocalIsoDate(end);
}

function clearEditDates() {
    editForm.tgl_pembayaran = "";
    editForm.tgl_berakhir_langganan = "";
}

function onSelectStatusPembayaran(val) {
    editForm.status_pembayaran = val;
    if (val === "lunas" && !editForm.tgl_berakhir_langganan) {
        if (editForm.paket_langganan === "free") {
            applyDurationPreset({ days: 3 });
        } else {
            applyDurationPreset({ months: 1 });
        }
    }
}

function onSelectPaketLangganan(val) {
    if (val === "free" && isTrialLocked.value) return;
    editForm.paket_langganan = val;
    if (val === "free" && editForm.status_pembayaran === "lunas" && !editForm.tgl_berakhir_langganan) {
        applyDurationPreset({ days: 3 });
    }
}

function applyQuickActivateMember() {
    if (editForm.role === "guest") {
        editForm.role = "member";
    }
    editForm.status_pembayaran = "lunas";
    if (!editForm.tgl_berakhir_langganan) {
        if (editForm.paket_langganan === "free") {
            applyDurationPreset({ days: 3 });
        } else {
            applyDurationPreset({ months: 1 });
        }
    }
}

const activeRoleHint = computed(() => {
    const found = editRoleOptions.value.find((r) => r.value === editForm.role);
    return found ? found.hint : "";
});

const editDurationPreview = computed(() => {
    const startDt = parseLocalIsoDate(editForm.tgl_pembayaran);
    const endDt = parseLocalIsoDate(editForm.tgl_berakhir_langganan);
    const now = new Date();
    const todayStart = new Date(now.getFullYear(), now.getMonth(), now.getDate());

    if (!startDt && !endDt) {
        return {
            hasDates: false,
            isInvalidRange: false,
            tone: "slate",
            statusText: "Belum ada jadwal aktif",
            detailText:
                editForm.status_pembayaran === "lunas"
                    ? "Tanggal kosong akan dihitung otomatis saat disimpan."
                    : "Pilih preset durasi atau isi tanggal secara manual.",
        };
    }

    if (startDt && endDt && endDt < startDt) {
        return {
            hasDates: true,
            isInvalidRange: true,
            tone: "rose",
            statusText: "Rentang tanggal tidak valid",
            detailText: "Tanggal berakhir lebih awal daripada tanggal mulai aktif.",
        };
    }

    const totalDays =
        startDt && endDt ? Math.round((endDt - startDt) / 86400000) : null;

    if (!endDt) {
        return {
            hasDates: true,
            isInvalidRange: false,
            tone: "slate",
            statusText: `Mulai ${formatTanggalIndoRingkas(editForm.tgl_pembayaran)}`,
            detailText: "Tanggal berakhir belum ditentukan.",
        };
    }

    const remainingDays = Math.round((endDt - todayStart) / 86400000);
    let tone = "emerald";
    let statusText = `Aktif • Sisa ${remainingDays} hari`;

    if (remainingDays < 0) {
        tone = "rose";
        statusText = `Berakhir ${Math.abs(remainingDays)} hari lalu`;
    } else if (remainingDays === 0) {
        tone = "amber";
        statusText = "Berakhir hari ini";
    } else if (remainingDays <= 7) {
        tone = "amber";
        statusText = `Hampir habis • Sisa ${remainingDays} hari`;
    }

    const rangeParts = [];
    if (startDt) rangeParts.push(formatTanggalIndoRingkas(editForm.tgl_pembayaran));
    rangeParts.push(formatTanggalIndoRingkas(editForm.tgl_berakhir_langganan));
    const rangeLabel = startDt ? rangeParts.join(" - ") : `s/d ${rangeParts[0]}`;
    const totalLabel = totalDays !== null ? ` (${totalDays} hari)` : "";

    return {
        hasDates: true,
        isInvalidRange: false,
        tone,
        statusText,
        detailText: `${rangeLabel}${totalLabel}`,
    };
});

const editChangedFields = computed(() => {
    const u = selectedUser.value;
    if (!u) return [];
    const changes = [];
    if (editForm.role !== (u.role || "guest")) changes.push("Role");
    if ((editForm.jabatan || "") !== (u.jabatan || "")) changes.push("Jabatan");
    if (!u.is_child_account && editForm.role !== "superadmin") {
        if (editForm.paket_langganan !== (u.paket_langganan || "basic")) changes.push("Paket");
        if (editForm.status_pembayaran !== (u.status_pembayaran || "menunggu_pembayaran")) changes.push("Pembayaran");
        if ((editForm.tgl_pembayaran || "") !== (u.tgl_pembayaran_date || "")) changes.push("Tgl Mulai");
        if ((editForm.tgl_berakhir_langganan || "") !== (u.tgl_berakhir_langganan_date || "")) changes.push("Tgl Berakhir");
    }
    if (editForm.status_onboarding !== (u.status_onboarding || "belum_mulai")) changes.push("Onboarding");
    return changes;
});

function submitEditRole() {
    if (!selectedUser.value || isCurrentUser(selectedUser.value)) return;
    editForm.put(route("admin.pengguna.update-role", selectedUser.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeEditRole();
        },
    });
}

// Manual Email Verification Modal Actions
function openVerifyModal(u) {
    if (u.is_email_verified || isCurrentUser(u)) return;
    userToVerify.value = u;
    showVerifyModal.value = true;
}

function closeVerifyModal() {
    showVerifyModal.value = false;
    userToVerify.value = null;
}

function submitVerifyEmail() {
    if (!userToVerify.value) return;
    router.post(
        route("admin.pengguna.verify-email", userToVerify.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                closeVerifyModal();
            },
        }
    );
}

// Delete Account Modal Actions
function openDeleteModal(u) {
    if (isCurrentUser(u)) return;
    userToDelete.value = u;
    showDeleteModal.value = true;
}

function closeDeleteModal() {
    showDeleteModal.value = false;
    userToDelete.value = null;
}

function submitDeleteUser() {
    if (!userToDelete.value) return;
    isDeleting.value = true;
    router.delete(route("admin.pengguna.destroy", userToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            closeDeleteModal();
        },
    });
}

function openApproveSubModal(u) {
    if (!u || isCurrentUser(u)) return;
    userToApproveSub.value = u;
    const isDuplicateTrial = u.paket_langganan === "free" && Boolean(u.has_used_trial);
    approveRoleInput.value =
        u.role && u.role !== "guest" && u.role !== "superadmin"
            ? u.role
            : "member";
    showRejectForm.value = isDuplicateTrial;
    rejectReasonInput.value = isDuplicateTrial
        ? "Akun ini sudah pernah mengaktifkan Free Trial 3 Hari sebelumnya."
        : "";
    showApproveSubModal.value = true;
}

function closeApproveSubModal() {
    if (isApprovingSub.value || isRejectingSub.value) return;
    showApproveSubModal.value = false;
    userToApproveSub.value = null;
    showRejectForm.value = false;
    rejectReasonInput.value = "";
    approveRoleInput.value = "member";
}

function submitApproveSub() {
    if (!userToApproveSub.value || isRejectingSub.value) return;
    isApprovingSub.value = true;
    router.post(
        route("admin.pengguna.approve-subscription", userToApproveSub.value.id),
        {
            role: approveRoleInput.value,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isApprovingSub.value = false;
                closeApproveSubModal();
            },
        }
    );
}

function submitRejectSub() {
    if (!userToApproveSub.value || isApprovingSub.value) return;
    isRejectingSub.value = true;
    router.post(
        route("admin.pengguna.reject-subscription", userToApproveSub.value.id),
        {
            alasan_penolakan: rejectReasonInput.value,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isRejectingSub.value = false;
                closeApproveSubModal();
            },
        }
    );
}

function toggleRowActionMenu(u, event) {
    if (openActionUserId.value === u.id) {
        closeRowActionMenu();
        return;
    }
    openActionUserId.value = u.id;
    activeActionUser.value = u;
    if (event?.currentTarget) {
        const rect = event.currentTarget.getBoundingClientRect();
        const estimatedHeight = 230;
        const spaceBelow = window.innerHeight - rect.bottom;
        const topPos =
            spaceBelow < estimatedHeight
                ? Math.max(12, rect.top - estimatedHeight)
                : rect.bottom + 6;
        actionDropdownPos.value = {
            top: topPos,
            right: Math.max(16, window.innerWidth - rect.right),
        };
    }
}

function closeRowActionMenu() {
    openActionUserId.value = null;
    activeActionUser.value = null;
}

// Toggle Status Aktif / Nonaktif Modal Actions
function openToggleStatusModal(u) {
    if (!u || isCurrentUser(u) || u.role === "superadmin") return;
    userToToggleStatus.value = u;
    statusForm.is_active = !u.is_active;
    statusForm.alasan_nonaktif = u.is_active ? "" : (u.alasan_nonaktif || "");
    statusForm.clearErrors();
    showStatusModal.value = true;
}

function closeToggleStatusModal() {
    if (statusForm.processing) return;
    showStatusModal.value = false;
    userToToggleStatus.value = null;
    statusForm.reset();
}

function submitToggleStatus() {
    if (!userToToggleStatus.value) return;
    statusForm.patch(route("admin.pengguna.toggle-status", userToToggleStatus.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showStatusModal.value = false;
            userToToggleStatus.value = null;
            statusForm.reset();
        },
    });
}

// Format Helpers
function getInitials(name) {
    if (!name) return "U";
    const parts = name.trim().split(" ");
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
}

function formatRp(val) {
    if (!val && val !== 0) return "Rp 0";
    return "Rp " + Number(val).toLocaleString("id-ID");
}
</script>

<template>
    <AppLayout title="Kelola Pengguna">
        <Head title="Kelola Pengguna - SIPEGE" />

        <Deferred :data="['pendingUsers', 'unpaidUsers', 'deactivatedUsers', 'users', 'stats']">
            <template #fallback>
                <DataMasterSkeleton variant="admin-pengguna" />
            </template>

            <div class="space-y-4 pb-12">
            <!-- ─── HEADER SECTION (Seragam Dengan Petugas, Supplier & Layanan) ─── -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs gap-3">
                <div class="flex items-center gap-2.5 sm:gap-3">
                    <div class="p-2 sm:p-2.5 rounded-xl bg-primary/10 text-primary border border-primary/20 shrink-0">
                        <ShieldCheck class="h-5 w-5 sm:h-6 sm:w-6" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-xl font-bold text-slate-900 tracking-tight">
                                Kelola Pengguna
                            </h1>
                            <span class="px-2 py-0.5 rounded-md text-[10px] sm:text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                Platform Admin
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Kontrol seluruh akun pengguna terdaftar, status verifikasi email, paket langganan, dan unit SPPG operasional
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="applyFilters"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 shadow-2xs transition-colors cursor-pointer"
                        title="Segarkan Data"
                    >
                        <RotateCcw class="w-3.5 h-3.5 text-slate-500" />
                        <span>Segarkan</span>
                    </button>
                </div>
            </div>

            <!-- ─── 5 STATISTIC CARDS (Seragam Dengan Format Petugas & SPPG) ─── -->
            <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-2 sm:gap-3.5">
                <!-- Card 1: Total Pengguna -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-blue-50 text-blue-600 shrink-0">
                        <Users class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider">
                            Total Akun
                        </p>
                        <p class="text-base sm:text-xl font-bold text-slate-900 leading-tight">
                            {{ stats.total_users || 0 }} <span class="text-xs font-normal text-slate-600">akun</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-emerald-700 font-semibold mt-0.5 truncate">
                            {{ stats.total_active_users ?? stats.total_users ?? 0 }} aktif
                            <span v-if="(stats.total_inactive_users || 0) > 0" class="text-rose-600">
                                • {{ stats.total_inactive_users }} nonaktif
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Card 2: Administrator -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-indigo-50 text-indigo-600 shrink-0">
                        <Shield class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider">
                            Administrator
                        </p>
                        <p class="text-base sm:text-xl font-bold text-indigo-700 leading-tight">
                            {{ stats.total_administrators || 0 }} <span class="text-xs font-normal text-slate-600">admin</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-600 mt-0.5 truncate">
                            Akses sistem
                        </p>
                    </div>
                </div>

                <!-- Card 3: Member -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-emerald-50 text-emerald-600 shrink-0">
                        <UserCheck class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider">
                            Member
                        </p>
                        <p class="text-base sm:text-xl font-bold text-emerald-700 leading-tight">
                            {{ stats.total_members || 0 }} <span class="text-xs font-normal text-slate-600">member</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-600 mt-0.5 truncate">
                            Langganan aktif
                        </p>
                    </div>
                </div>

                <!-- Card 4: Guest -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-amber-50 text-amber-600 shrink-0">
                        <Clock class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider">
                            Guest
                        </p>
                        <p class="text-base sm:text-xl font-bold text-amber-700 leading-tight">
                            {{ stats.total_guests || 0 }} <span class="text-xs font-normal text-slate-600">guest</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-600 mt-0.5 truncate">
                            Belum langganan
                        </p>
                    </div>
                </div>

                <!-- Card 5: SPPG Onboarded -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5 col-span-2 lg:col-span-1">
                    <div class="p-2 sm:p-3 rounded-lg bg-cyan-50 text-cyan-600 shrink-0">
                        <Building2 class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider">
                            SPPG Onboarded
                        </p>
                        <p class="text-base sm:text-xl font-bold text-cyan-700 leading-tight">
                            {{ stats.total_onboarded || 0 }} <span class="text-xs font-normal text-slate-600">unit</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-600 mt-0.5 truncate">
                            {{ stats.total_pending_onboarding || 0 }} proses
                        </p>
                    </div>
                </div>
            </div>

            <!-- ─── TABEL KHUSUS: PENGAJUAN PERLU DITINJAU ───────────────── -->
            <div
                v-if="pendingUsers && pendingUsers.length > 0"
                class="bg-white rounded-xl border border-amber-300 shadow-2xs overflow-hidden"
            >
                <div class="px-4 py-3.5 bg-amber-50/90 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="p-2 rounded-lg bg-amber-100 text-amber-800 border border-amber-200 shrink-0">
                            <CreditCard class="w-4 h-4" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-amber-950">
                                    Perlu Ditinjau: Pengajuan Langganan Menunggu Persetujuan
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-600 text-white tabular-nums">
                                    {{ pendingUsers.length }}
                                </span>
                            </div>
                            <p class="text-[11px] text-amber-900 mt-0.5">
                                Akun di bawah ini mengajukan Free Trial 3 Hari atau telah mengunggah bukti transfer. Periksa detail lalu setujui atau tolak.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-amber-50/50 border-b border-amber-200/80 text-[11px] font-semibold text-slate-700 uppercase tracking-wider">
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Pengguna</th>
                                <th class="py-3 px-4">Role &amp; Email</th>
                                <th class="py-3 px-4">Paket &amp; Pengajuan</th>
                                <th class="py-3 px-4">Unit SPPG</th>
                                <th class="py-3 px-4">Waktu Diajukan</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-amber-100/80 text-xs text-slate-700">
                            <tr
                                v-for="(u, idx) in pendingUsers"
                                :key="`pending-${u.id}`"
                                class="hover:bg-amber-50/40 transition-colors"
                            >
                                <td class="py-3 px-4 text-center font-semibold text-slate-500 tabular-nums">
                                    {{ idx + 1 }}
                                </td>
                                <!-- Pengguna -->
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-amber-600 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs">
                                            {{ getInitials(u.nama) }}
                                        </div>
                                        <div class="min-w-0">
                                            <button
                                                v-if="canImpersonateUser(u)"
                                                type="button"
                                                @click="impersonateUser(u)"
                                                :disabled="impersonatingUserId === u.id"
                                                title="Klik untuk masuk dan melihat tampilan akun ini"
                                                class="group font-bold text-slate-900 hover:text-blue-700 text-left inline-flex items-center gap-1.5 max-w-full cursor-pointer disabled:opacity-60"
                                            >
                                                <span class="truncate group-hover:underline">{{ u.nama_lengkap || u.nama }}</span>
                                                <LogIn class="w-3.5 h-3.5 text-blue-600 shrink-0 opacity-75 group-hover:opacity-100" aria-hidden="true" />
                                            </button>
                                            <p v-else class="font-bold text-slate-900 truncate">
                                                {{ u.nama_lengkap || u.nama }}
                                            </p>
                                            <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Mail class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.email }}</span>
                                            </p>
                                            <p v-if="u.telepon" class="text-[10.5px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Phone class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.telepon }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Email -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border"
                                                :class="
                                                    formatRole(u.role) === 'Administrator'
                                                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                                        : formatRole(u.role) === 'Member'
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                        : 'bg-amber-50 text-amber-800 border-amber-200'
                                                "
                                            >
                                                {{ formatRole(u.role) }}
                                            </span>
                                            <span
                                                v-if="u.jabatan"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"
                                            >
                                                {{ u.jabatan }}
                                            </span>
                                        </div>
                                        <div class="text-[10.5px] flex flex-wrap items-center gap-1.5">
                                            <template v-if="u.pending_password_setup">
                                                <span
                                                    :class="[
                                                        'inline-flex items-center gap-1 font-semibold',
                                                        u.is_setup_expired ? 'text-rose-700' : 'text-amber-800'
                                                    ]"
                                                    :title="u.is_setup_expired
                                                        ? `Tautan aktivasi kedaluwarsa pada ${u.password_setup_expires_at || '-'}. Klik Buat Ulang untuk mengirim tautan baru.`
                                                        : `Akun dibuat dari Daftar Petugas, menunggu pengguna membuka tautan aktivasi email & membuat kata sandi${u.password_setup_expires_at ? ' (Berlaku s/d: ' + u.password_setup_expires_at + ')' : ''}`"
                                                >
                                                    <AlertTriangle v-if="u.is_setup_expired" class="w-3 h-3" />
                                                    <Clock v-else class="w-3 h-3" />
                                                    {{ u.is_setup_expired ? 'Verifikasi Kedaluwarsa' : 'Menunggu Buat Sandi' }}
                                                </span>
                                                <button
                                                    type="button"
                                                    @click="resendUserAccountSetup(u)"
                                                    :disabled="resendingSetupUserId === u.id"
                                                    :class="[
                                                        'inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-semibold transition-colors disabled:opacity-60 cursor-pointer',
                                                        u.is_setup_expired
                                                            ? 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'
                                                            : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50'
                                                    ]"
                                                    :title="u.is_setup_expired ? 'Buat ulang tautan verifikasi' : 'Kirim ulang tautan aktivasi'"
                                                >
                                                    <Send class="w-2.5 h-2.5" />
                                                    {{ resendingSetupUserId === u.id ? 'Mengirim...' : (u.is_setup_expired ? 'Buat Ulang' : 'Kirim Ulang') }}
                                                </button>
                                                <span
                                                    v-if="u.password_setup_expires_at"
                                                    :class="[
                                                        'w-full text-[10px] font-medium',
                                                        u.is_setup_expired ? 'text-rose-600' : 'text-amber-700'
                                                    ]"
                                                >
                                                    {{ u.is_setup_expired ? 'Kedaluwarsa:' : 'Batas:' }} {{ u.password_setup_expires_at }}
                                                </span>
                                            </template>
                                            <span
                                                v-else-if="u.is_email_verified"
                                                class="text-emerald-700 inline-flex items-center gap-1 font-semibold"
                                                :title="u.email_verified_at ? `Terverifikasi: ${u.email_verified_at}` : 'Email terverifikasi'"
                                            >
                                                <CheckCircle2 class="w-3 h-3" /> Terverifikasi
                                            </span>
                                            <span
                                                v-else
                                                class="text-rose-600 inline-flex items-center gap-1 font-medium"
                                                title="Email belum terverifikasi"
                                            >
                                                <AlertCircle class="w-3 h-3" /> Belum Verifikasi
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Paket & Bukti -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-bold text-slate-900 capitalize">{{ u.paket_langganan }}</span>
                                            <span class="text-[9.5px] px-1.5 py-0.2 rounded font-semibold uppercase bg-slate-100 text-slate-700">
                                                {{ formatSiklusLangganan(u.siklus_langganan) }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] font-semibold text-slate-700">
                                            {{ formatRp(u.nominal_langganan) }}
                                        </div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-300">
                                                <Clock class="w-2.5 h-2.5" />
                                                {{ u.paket_langganan === 'free' ? 'Pengajuan Trial' : 'Menunggu Verifikasi' }}
                                            </span>
                                            <button
                                                v-if="u.bukti_pembayaran_url"
                                                type="button"
                                                @click="openProofPreview(u.bukti_pembayaran_url, u)"
                                                class="text-[10.5px] font-bold text-indigo-700 hover:underline inline-flex items-center gap-1 cursor-pointer"
                                            >
                                                <Eye class="w-3 h-3" />
                                                <span>Lihat Bukti</span>
                                            </button>
                                        </div>
                                    </div>
                                </td>

                                <!-- Unit SPPG -->
                                <td class="py-3 px-4">
                                    <div v-if="u.unit_sppg" class="max-w-[220px]">
                                        <p class="font-bold text-slate-900 truncate">{{ u.unit_sppg.nama }}</p>
                                        <p class="text-[10.5px] font-mono text-indigo-600 truncate">ID: {{ u.unit_sppg.id_sppg }}</p>
                                        <p class="text-[10.5px] font-mono text-slate-600 truncate mt-0.5">Kode: {{ u.unit_sppg.kode_sppg || '-' }}</p>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-500 italic">Belum didaftarkan</span>
                                </td>

                                <!-- Waktu Diajukan -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px] text-slate-700 font-medium">
                                    {{ u.pengajuan_langganan_at || u.created_at || '-' }}
                                </td>

                                <!-- Aksi Tinjau -->
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            v-if="canImpersonateUser(u)"
                                            type="button"
                                            @click="impersonateUser(u)"
                                            :disabled="impersonatingUserId === u.id"
                                            aria-label="Masuk ke tampilan akun ini"
                                            class="h-8 px-2.5 inline-flex items-center justify-center gap-1 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-800 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-60"
                                            title="Masuk dan lihat tampilan akun pengguna ini"
                                        >
                                            <LogIn class="w-3.5 h-3.5 shrink-0" />
                                            <span>{{ impersonatingUserId === u.id ? 'Membuka...' : 'Masuk' }}</span>
                                        </button>
                                        <button
                                            v-if="isSuperAdmin && !isCurrentUser(u)"
                                            type="button"
                                            @click="openApproveSubModal(u)"
                                            class="h-8 px-3 inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors cursor-pointer"
                                        >
                                            <CheckCircle2 class="w-3.5 h-3.5 shrink-0" />
                                            <span>Tinjau</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openDetail(u)"
                                            aria-label="Lihat detail profil dan SPPG"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer"
                                            title="Lihat Detail Profil & SPPG"
                                        >
                                            <Eye class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            @click.stop="toggleRowActionMenu(u, $event)"
                                            :aria-expanded="openActionUserId === u.id"
                                            aria-label="Menu aksi pengguna"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors cursor-pointer"
                                            title="Pilihan Aksi Pengguna"
                                        >
                                            <MoreVertical class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ─── TABEL KHUSUS: PENDAFTAR BELUM BAYAR ───────────────────── -->
            <div
                v-if="unpaidUsers && unpaidUsers.length > 0"
                class="bg-white rounded-xl border border-orange-200 shadow-2xs overflow-hidden"
            >
                <div class="px-4 py-3.5 bg-orange-50/80 border-b border-orange-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="p-2 rounded-lg bg-orange-100 text-orange-700 border border-orange-200 shrink-0">
                            <Clock class="w-4 h-4" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-orange-950">
                                    Pendaftar Belum Bayar
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-orange-600 text-white tabular-nums">
                                    {{ unpaidUsers.length }}
                                </span>
                            </div>
                            <p class="text-[11px] text-orange-900/90 mt-0.5">
                                Akun yang sudah mendaftar namun belum menyelesaikan pembayaran atau belum mengajukan aktivasi paket.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-orange-50/40 border-b border-orange-200/70 text-[11px] font-semibold text-slate-700 uppercase tracking-wider">
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Pengguna</th>
                                <th class="py-3 px-4">Role &amp; Email</th>
                                <th class="py-3 px-4">Paket Dipilih</th>
                                <th class="py-3 px-4">Status Onboarding</th>
                                <th class="py-3 px-4">Terdaftar</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-orange-100/80 text-xs text-slate-700">
                            <tr
                                v-for="(u, idx) in unpaidUsers"
                                :key="`unpaid-${u.id}`"
                                class="hover:bg-orange-50/30 transition-colors"
                            >
                                <td class="py-3 px-4 text-center font-semibold text-slate-500 tabular-nums">
                                    {{ idx + 1 }}
                                </td>
                                <!-- Pengguna -->
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-orange-500 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs">
                                            {{ getInitials(u.nama) }}
                                        </div>
                                        <div class="min-w-0">
                                            <button
                                                v-if="canImpersonateUser(u)"
                                                type="button"
                                                @click="impersonateUser(u)"
                                                :disabled="impersonatingUserId === u.id"
                                                title="Klik untuk masuk dan melihat tampilan akun ini"
                                                class="group font-bold text-slate-900 hover:text-blue-700 text-left inline-flex items-center gap-1.5 max-w-full cursor-pointer disabled:opacity-60"
                                            >
                                                <span class="truncate group-hover:underline">{{ u.nama_lengkap || u.nama }}</span>
                                                <LogIn class="w-3.5 h-3.5 text-blue-600 shrink-0 opacity-75 group-hover:opacity-100" aria-hidden="true" />
                                            </button>
                                            <p v-else class="font-bold text-slate-900 truncate">
                                                {{ u.nama_lengkap || u.nama }}
                                            </p>
                                            <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Mail class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.email }}</span>
                                            </p>
                                            <p v-if="u.telepon" class="text-[10.5px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Phone class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.telepon }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Email -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border bg-amber-50 text-amber-800 border-amber-200">
                                                {{ formatRole(u.role) }}
                                            </span>
                                            <span
                                                v-if="u.jabatan"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"
                                            >
                                                {{ u.jabatan }}
                                            </span>
                                        </div>
                                        <div class="text-[10.5px] flex flex-wrap items-center gap-1.5">
                                            <span
                                                v-if="u.is_email_verified"
                                                class="text-emerald-700 inline-flex items-center gap-1 font-semibold"
                                                :title="u.email_verified_at ? `Terverifikasi: ${u.email_verified_at}` : 'Email terverifikasi'"
                                            >
                                                <CheckCircle2 class="w-3 h-3" /> Terverifikasi
                                            </span>
                                            <span
                                                v-else
                                                class="text-rose-600 inline-flex items-center gap-1 font-medium"
                                                title="Email belum terverifikasi"
                                            >
                                                <AlertCircle class="w-3 h-3" /> Belum Verifikasi
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Paket Dipilih -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="font-bold text-slate-900 capitalize">{{ u.paket_langganan || '-' }}</span>
                                            <span
                                                v-if="u.siklus_langganan"
                                                class="px-1.5 py-0.5 rounded text-[9.5px] font-bold uppercase bg-slate-100 text-slate-700 border border-slate-200"
                                            >
                                                {{ formatSiklusLangganan(u.siklus_langganan) }}
                                            </span>
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-orange-50 text-orange-700 border border-orange-200">
                                            Belum Bayar
                                        </span>
                                    </div>
                                </td>

                                <!-- Status Onboarding -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ u.onboarding_activity_label || formatStatusOnboarding(u.status_onboarding) }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Terdaftar -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px] text-slate-600">
                                    {{ u.created_at || '-' }}
                                </td>

                                <!-- Aksi -->
                                <td class="py-3 px-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openDetail(u)"
                                            aria-label="Lihat detail profil"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer"
                                            title="Lihat Detail Profil"
                                        >
                                            <Eye class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            @click.stop="toggleRowActionMenu(u, $event)"
                                            :aria-expanded="openActionUserId === u.id"
                                            aria-label="Menu aksi pengguna"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors cursor-pointer"
                                            title="Pilihan Aksi Pengguna"
                                        >
                                            <MoreVertical class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ─── FILTER & SEARCH TOOLBAR ────────────────────────────────── -->
            <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                <!-- Search Input -->
                <div class="relative flex-1">
                    <Search class="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="search"
                        @input="onSearchInput"
                        type="text"
                        aria-label="Cari nama, email, NIK, telepon, ID SPPG, atau nama unit"
                        placeholder="Cari nama, email, NIK, telepon, ID SPPG, atau nama unit..."
                        class="w-full pl-10 pr-8 py-2 text-xs bg-slate-50 hover:bg-slate-100/70 focus:bg-white border border-slate-200 focus:border-indigo-500 rounded-lg focus-visible:outline-none transition-all placeholder:text-slate-500"
                    />
                    <button
                        v-if="search"
                        type="button"
                        @click="search = ''; applyFilters();"
                        aria-label="Bersihkan pencarian"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700 p-1 cursor-pointer"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Role Filter: Hanya Guest, Member, atau Administrator -->
                    <select
                        v-model="role"
                        @change="applyFilters"
                        class="px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:border-indigo-500 outline-hidden cursor-pointer"
                    >
                        <option value="">Semua Role</option>
                        <option value="administrator">Administrator</option>
                        <option value="member">Member</option>
                        <option value="guest">Guest</option>
                    </select>

                    <!-- Paket Filter -->
                    <select
                        v-model="paket"
                        @change="applyFilters"
                        class="px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:border-indigo-500 outline-hidden cursor-pointer"
                    >
                        <option value="">Semua Paket</option>
                        <option value="free">Free (Trial)</option>
                        <option value="basic">Basic</option>
                        <option value="standart">Standart</option>
                        <option value="pro">Pro</option>
                    </select>

                    <!-- Status Pembayaran Filter -->
                    <select
                        v-model="statusPembayaran"
                        @change="applyFilters"
                        class="px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:border-indigo-500 outline-hidden cursor-pointer"
                    >
                        <option value="">Status Bayar</option>
                        <option value="lunas">Lunas</option>
                        <option value="menunggu_pembayaran">Menunggu Bayar</option>
                        <option value="belum_bayar">Belum Bayar</option>
                    </select>

                    <!-- Email Verified Filter -->
                    <select
                        v-model="emailVerified"
                        @change="applyFilters"
                        class="px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:border-indigo-500 outline-hidden cursor-pointer"
                    >
                        <option value="">Status Email</option>
                        <option value="verified">Terverifikasi</option>
                        <option value="unverified">Belum Verifikasi</option>
                    </select>

                    <!-- Status Aktif Akun Filter -->
                    <select
                        v-model="statusAktif"
                        @change="applyFilters"
                        class="px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:border-indigo-500 outline-hidden cursor-pointer"
                    >
                        <option value="">Status Akun</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Dinonaktifkan</option>
                    </select>

                    <!-- Reset Button -->
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-3 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer flex items-center justify-center gap-1.5 shrink-0"
                        title="Reset Filter"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- ─── TABLE CONTAINER (Seragam Dengan Petugas & KPM) ───────────── -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Pengguna</th>
                                <th class="py-3 px-4">Role & Email</th>
                                <th class="py-3 px-4">Paket Langganan</th>
                                <th class="py-3 px-4">Mulai</th>
                                <th class="py-3 px-4">Berakhir</th>
                                <th class="py-3 px-4">Diperpanjang</th>
                                <th class="py-3 px-4">Unit SPPG</th>
                                <th class="py-3 px-4">Status Onboarding</th>
                                <th class="py-3 px-4">Terdaftar</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                            <tr
                                v-for="(u, idx) in users.data"
                                :key="u.id"
                                :class="[
                                    'transition-colors',
                                    !u.is_active
                                        ? 'bg-rose-50/40 hover:bg-rose-50/70'
                                        : isCurrentUser(u)
                                        ? 'bg-indigo-50/30 hover:bg-indigo-50/50'
                                        : 'hover:bg-slate-50/80',
                                ]"
                            >
                                <td class="py-3 px-4 text-center font-semibold text-slate-500 tabular-nums">
                                    {{ (users.from || 1) + idx }}
                                </td>
                                <!-- Pengguna Info (Nama, Email, NIK, Telepon) -->
                                <td class="py-3 px-4">
                                    <div
                                        class="flex items-center gap-2.5"
                                        :style="(u.tree_level || (u.is_child_account ? 1 : 0)) > 0 ? { paddingLeft: `${Math.min(u.tree_level || 1, 3) * 20}px` } : undefined"
                                    >
                                        <span
                                            v-if="(u.tree_level || (u.is_child_account ? 1 : 0)) > 0"
                                            class="w-3.5 h-5 border-l-2 border-b-2 border-slate-300 rounded-bl-md shrink-0 -mt-2.5"
                                            aria-hidden="true"
                                        ></span>
                                        <div
                                            class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs text-white shrink-0 shadow-2xs"
                                            :class="
                                                !u.is_active
                                                    ? 'bg-rose-600'
                                                    : u.role === 'administrator' || u.role === 'superadmin'
                                                    ? 'bg-indigo-600'
                                                    : u.role === 'member'
                                                    ? 'bg-emerald-600'
                                                    : 'bg-amber-600'
                                            "
                                        >
                                            {{ getInitials(u.nama) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 flex items-center gap-1.5 flex-wrap">
                                                <button
                                                    v-if="canImpersonateUser(u)"
                                                    type="button"
                                                    @click="impersonateUser(u)"
                                                    :disabled="impersonatingUserId === u.id"
                                                    title="Klik untuk masuk dan melihat tampilan akun ini"
                                                    class="group inline-flex items-center gap-1.5 text-left hover:text-blue-700 cursor-pointer disabled:opacity-60 max-w-full"
                                                >
                                                    <span :class="['truncate group-hover:underline', { 'text-rose-950 line-through decoration-rose-400': !u.is_active }]">
                                                        {{ u.nama_lengkap || u.nama }}
                                                    </span>
                                                    <LogIn class="w-3.5 h-3.5 text-blue-600 shrink-0 opacity-75 group-hover:opacity-100" aria-hidden="true" />
                                                </button>
                                                <span v-else :class="{ 'text-rose-950 line-through decoration-rose-400': !u.is_active }">
                                                    {{ u.nama_lengkap || u.nama }}
                                                </span>
                                                <span
                                                    v-if="isCurrentUser(u)"
                                                    class="text-[9.5px] bg-indigo-100 text-indigo-700 font-semibold px-1.5 py-0.2 rounded"
                                                >
                                                    Anda
                                                </span>
                                                <span
                                                    v-if="!u.is_active"
                                                    :title="u.alasan_nonaktif || 'Akun dinonaktifkan'"
                                                    class="text-[9.5px] bg-rose-100 text-rose-800 border border-rose-200 font-bold px-1.5 py-0.5 rounded uppercase"
                                                >
                                                    Nonaktif
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Mail class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.email }}</span>
                                            </p>
                                            <p v-if="u.telepon" class="text-[10.5px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Phone class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.telepon }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Status Email (Role Bersih: Guest, Member, atau Administrator) -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <!-- Role Badge Murni: Guest, Member, atau Administrator -->
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span
                                                v-if="formatRole(u.role) === 'Superadmin' || formatRole(u.role) === 'Administrator'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                            >
                                                <Shield class="w-3 h-3" />
                                                {{ formatRole(u.role) }}
                                            </span>
                                            <span
                                                v-else-if="formatRole(u.role) === 'Member'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                            >
                                                <UserCheck class="w-3 h-3" />
                                                Member
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                            >
                                                <Clock class="w-3 h-3" />
                                                Guest
                                            </span>

                                            <span
                                                v-if="u.jabatan && u.role !== 'superadmin'"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"
                                            >
                                                {{ u.jabatan }}
                                            </span>
                                        </div>

                                        <!-- Email Verified Badge -->
                                        <div class="flex flex-wrap items-center gap-1.5 text-[10.5px]">
                                            <template v-if="u.pending_password_setup">
                                                <span
                                                    :class="[
                                                        'flex items-center gap-1 font-semibold',
                                                        u.is_setup_expired ? 'text-rose-700' : 'text-amber-800'
                                                    ]"
                                                    :title="u.is_setup_expired
                                                        ? `Tautan aktivasi kedaluwarsa pada ${u.password_setup_expires_at || '-'}. Klik Buat Ulang untuk mengirim tautan baru.`
                                                        : `Akun dibuat dari Daftar Petugas, belum klik tautan aktivasi email & buat kata sandi${u.password_setup_expires_at ? ' (Berlaku s/d: ' + u.password_setup_expires_at + ')' : ''}`"
                                                >
                                                    <AlertTriangle v-if="u.is_setup_expired" class="w-3 h-3" />
                                                    <Clock v-else class="w-3 h-3" />
                                                    {{ u.is_setup_expired ? 'Verifikasi Kedaluwarsa' : 'Menunggu Buat Sandi' }}
                                                </span>
                                                <button
                                                    type="button"
                                                    @click="resendUserAccountSetup(u)"
                                                    :disabled="resendingSetupUserId === u.id"
                                                    :class="[
                                                        'inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-semibold transition-colors disabled:opacity-60 cursor-pointer',
                                                        u.is_setup_expired
                                                            ? 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'
                                                            : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50'
                                                    ]"
                                                    :title="u.is_setup_expired ? 'Buat ulang tautan verifikasi' : 'Kirim ulang tautan aktivasi'"
                                                >
                                                    <Send class="w-2.5 h-2.5" />
                                                    {{ resendingSetupUserId === u.id ? 'Mengirim...' : (u.is_setup_expired ? 'Buat Ulang' : 'Kirim Ulang') }}
                                                </button>
                                                <span
                                                    v-if="u.password_setup_expires_at"
                                                    :class="[
                                                        'w-full text-[10px] font-medium',
                                                        u.is_setup_expired ? 'text-rose-600' : 'text-amber-700'
                                                    ]"
                                                >
                                                    {{ u.is_setup_expired ? 'Kedaluwarsa:' : 'Batas:' }} {{ u.password_setup_expires_at }}
                                                </span>
                                            </template>
                                            <span
                                                v-else-if="u.is_email_verified"
                                                class="text-emerald-600 flex items-center gap-1 font-semibold"
                                                :title="u.email_verified_at ? `Terverifikasi: ${u.email_verified_at}` : 'Email terverifikasi'"
                                            >
                                                <CheckCircle2 class="w-3 h-3" />
                                                Terverifikasi
                                            </span>
                                            <span
                                                v-else
                                                class="text-rose-500 flex items-center gap-1 font-medium"
                                                title="Belum verifikasi email"
                                            >
                                                <AlertCircle class="w-3 h-3" />
                                                Belum Verifikasi
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Paket Langganan & Pembayaran -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div v-if="u.role === 'superadmin'" class="text-xs text-slate-600 font-medium">
                                        -
                                    </div>
                                    <div v-else class="space-y-1">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-bold text-slate-800 capitalize">
                                                {{ u.paket_langganan }}
                                            </span>
                                            <span
                                                class="text-[9.5px] px-1.5 py-0.2 rounded font-semibold uppercase"
                                                :class="
                                                    u.siklus_langganan === 'tahunan'
                                                        ? 'bg-purple-50 text-purple-700 border border-purple-200'
                                                        : 'bg-slate-100 text-slate-600'
                                                "
                                            >
                                                {{ formatSiklusLangganan(u.siklus_langganan) }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] font-semibold text-slate-600 flex items-center gap-1.5 flex-wrap">
                                            <template v-if="u.is_child_account">
                                                <span
                                                    v-if="u.parent_user"
                                                    class="inline-flex items-center gap-1 text-[10.5px] font-medium text-slate-600"
                                                    :title="`Langganan terhubung ke ${u.parent_user.nama}`"
                                                >
                                                    <CornerDownRight class="w-3 h-3 text-blue-600 shrink-0" aria-hidden="true" />
                                                    <span>{{ u.parent_user.nama }}</span>
                                                </span>
                                            </template>
                                            <template v-else>
                                                {{ formatRp(u.nominal_langganan) }}
                                            </template>
                                        </div>
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span
                                                v-if="u.status_pembayaran === 'lunas'"
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200"
                                            >
                                                <Check class="w-2.5 h-2.5" /> Lunas
                                            </span>
                                            <span
                                                v-else-if="u.status_pembayaran === 'menunggu_pembayaran'"
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-300"
                                            >
                                                <Clock class="w-2.5 h-2.5" />
                                                {{ u.paket_langganan === 'free' ? 'Pengajuan Trial' : 'Menunggu Verifikasi' }}
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 text-[10px] font-medium text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md"
                                            >
                                                Belum Bayar
                                            </span>
                                            <span
                                                v-if="u.has_used_trial"
                                                class="inline-flex items-center text-[9.5px] font-semibold text-slate-600 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded"
                                                :title="u.trial_activated_at ? `Trial digunakan pada: ${u.trial_activated_at}` : 'Akun sudah pernah memakai Free Trial'"
                                            >
                                                Trial Terpakai
                                            </span>
                                        </div>
                                        <div
                                            v-if="u.status_pembayaran === 'menunggu_pembayaran' && (u.pengajuan_langganan_at || u.bukti_pembayaran_url)"
                                            class="flex items-center gap-2 flex-wrap text-[10px] pt-0.5"
                                        >
                                            <span v-if="u.pengajuan_langganan_at" class="text-amber-800 font-medium">
                                                Diajukan: {{ u.pengajuan_langganan_at }}
                                            </span>
                                            <button
                                                v-if="u.bukti_pembayaran_url"
                                                type="button"
                                                @click="openProofPreview(u.bukti_pembayaran_url, u)"
                                                class="font-bold text-indigo-700 hover:underline cursor-pointer"
                                            >
                                                Lihat Bukti
                                            </button>
                                        </div>
                                    </div>
                                </td>

                                <!-- Kolom Mulai -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px] text-slate-700">
                                    <span v-if="u.role === 'superadmin' || !u.tgl_pembayaran" class="text-slate-400">-</span>
                                    <span v-else class="font-medium text-slate-800">{{ u.tgl_pembayaran }}</span>
                                </td>

                                <!-- Kolom Berakhir -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px]">
                                    <span v-if="u.role === 'superadmin' || !u.tgl_berakhir_langganan" class="text-slate-400">-</span>
                                    <div v-else class="space-y-0.5">
                                        <span
                                            class="font-semibold block"
                                            :class="
                                                u.sisa_hari_langganan !== null && u.sisa_hari_langganan < 0
                                                    ? 'text-rose-700'
                                                    : u.sisa_hari_langganan !== null && u.sisa_hari_langganan <= 7
                                                    ? 'text-amber-700'
                                                    : 'text-slate-800'
                                            "
                                        >
                                            {{ u.tgl_berakhir_langganan }}
                                        </span>
                                        <span
                                            v-if="u.sisa_hari_langganan !== null && u.sisa_hari_langganan < 0"
                                            class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-50 border border-rose-200 text-rose-700 text-[9.5px] font-bold"
                                        >
                                            Berakhir
                                        </span>
                                        <span
                                            v-else-if="u.sisa_hari_langganan !== null"
                                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-semibold"
                                            :class="
                                                u.sisa_hari_langganan <= 7
                                                    ? 'bg-amber-50 border border-amber-200 text-amber-800'
                                                    : 'bg-emerald-50 border border-emerald-200 text-emerald-700'
                                            "
                                        >
                                            Sisa {{ u.sisa_hari_langganan }} hari
                                        </span>
                                    </div>
                                </td>

                                <!-- Kolom Diperpanjang -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px] text-slate-700">
                                    <span v-if="u.role === 'superadmin' || !u.tgl_diperpanjang" class="text-slate-400">-</span>
                                    <span v-else class="font-medium text-blue-700">{{ u.tgl_diperpanjang }}</span>
                                </td>

                                <!-- Unit SPPG -->
                                <td class="py-3 px-4">
                                    <div v-if="u.unit_sppg" class="max-w-[220px]">
                                        <p class="font-bold text-slate-900 truncate">
                                            {{ u.unit_sppg.nama }}
                                        </p>
                                        <p class="text-[10.5px] font-mono text-indigo-600 truncate">
                                            ID: {{ u.unit_sppg.id_sppg }}
                                        </p>
                                        <p class="text-[10.5px] font-mono text-slate-600 truncate mt-0.5">
                                            Kode: {{ u.unit_sppg.kode_sppg || '-' }}
                                        </p>
                                    </div>
                                    <div v-else-if="u.role === 'superadmin'" class="text-xs text-slate-600 font-medium">
                                        -
                                    </div>
                                    <div v-else class="text-[11px] text-slate-500 italic">
                                        Belum didaftarkan
                                    </div>
                                </td>

                                <!-- Status Onboarding -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div v-if="u.status_onboarding === 'selesai' || u.is_onboarding_completed">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <CheckCircle2 class="w-3 h-3 text-emerald-600" />
                                            Selesai
                                        </span>
                                    </div>
                                    <div v-else-if="u.status_onboarding === 'sedang_mengisi' || u.onboarding_step" class="space-y-1 min-w-[175px]">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            <Clock class="w-3 h-3 text-amber-600" />
                                            Draft • Tahap {{ u.onboarding_step || 1 }}/3 ({{ u.onboarding_progress || 0 }}%)
                                        </span>
                                        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                            <div
                                                class="h-full bg-amber-500 rounded-full transition-all"
                                                :style="{ width: `${u.onboarding_progress || 0}%` }"
                                            ></div>
                                        </div>
                                        <p v-if="u.onboarding_draft_saved_at" class="text-[10px] text-slate-500">
                                            Disimpan: {{ u.onboarding_draft_saved_at }}
                                        </p>
                                    </div>
                                    <div v-else-if="u.status_onboarding === 'menunggu_data'">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10.5px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            <Clock class="w-3 h-3 text-amber-600" />
                                            Menunggu Data
                                        </span>
                                    </div>
                                    <div v-else class="space-y-0.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ u.onboarding_activity_label || 'Belum Mulai' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Tanggal Terdaftar -->
                                <td class="py-3 px-4 whitespace-nowrap text-[11px] text-slate-600">
                                    {{ u.created_at || '-' }}
                                </td>

                                <!-- Aksi Buttons -->
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <!-- Tombol Masuk ke Tampilan Akun (Khusus Superadmin) -->
                                        <button
                                            v-if="canImpersonateUser(u)"
                                            type="button"
                                            @click="impersonateUser(u)"
                                            :disabled="impersonatingUserId === u.id"
                                            aria-label="Masuk ke tampilan akun pengguna ini"
                                            class="h-8 px-2.5 inline-flex items-center justify-center gap-1 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-800 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-2 focus-visible:outline-blue-600"
                                            title="Masuk dan lihat tampilan keseluruhan akun pengguna ini"
                                        >
                                            <LogIn class="w-3.5 h-3.5 shrink-0" />
                                            <span>{{ impersonatingUserId === u.id ? 'Membuka...' : 'Masuk' }}</span>
                                        </button>

                                        <!-- Tombol Tinjau Pengajuan (Muncul hanya jika Menunggu Persetujuan, bukan cabang, & Superadmin) -->
                                        <button
                                            v-if="isSuperAdmin && !isCurrentUser(u) && !u.is_child_account && u.status_pembayaran === 'menunggu_pembayaran'"
                                            type="button"
                                            @click="openApproveSubModal(u)"
                                            aria-label="Tinjau pengajuan langganan"
                                            class="h-8 px-2.5 inline-flex items-center justify-center gap-1 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                            title="Tinjau, Setujui, atau Tolak Pengajuan Langganan"
                                        >
                                            <CheckCircle2 class="w-3.5 h-3.5 shrink-0" />
                                            <span>Tinjau</span>
                                        </button>

                                        <!-- Tombol Detail (Selalu Tersedia) -->
                                        <button
                                            type="button"
                                            @click="openDetail(u)"
                                            aria-label="Lihat detail profil dan SPPG"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-blue-600"
                                            title="Lihat Detail Profil & SPPG"
                                        >
                                            <Eye class="w-4 h-4" />
                                        </button>

                                        <!-- Proteksi: Jika Akun Diri Sendiri -->
                                        <template v-if="isCurrentUser(u)">
                                            <span
                                                class="h-8 px-2.5 inline-flex items-center gap-1 text-[11px] font-semibold text-blue-800 bg-blue-50 border border-blue-200 rounded-lg select-none"
                                                title="Anda tidak dapat mengubah akun Anda sendiri di panel ini"
                                            >
                                                <ShieldCheck class="w-3.5 h-3.5 shrink-0" />
                                                <span>Akun Anda</span>
                                            </span>
                                        </template>

                                        <!-- Menu Dropdown Aksi Lainnya (Untuk Pengguna Lain) -->
                                        <button
                                            v-else
                                            type="button"
                                            @click.stop="toggleRowActionMenu(u, $event)"
                                            :aria-expanded="openActionUserId === u.id"
                                            aria-label="Menu aksi pengguna"
                                            :class="[
                                                'h-8 w-8 inline-flex items-center justify-center rounded-lg border transition-colors cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-blue-600',
                                                openActionUserId === u.id
                                                    ? 'border-blue-600 bg-blue-50 text-blue-700'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300',
                                            ]"
                                            title="Pilihan Aksi Pengguna"
                                        >
                                            <MoreVertical class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!users.data || users.data.length === 0">
                                <td colspan="11" class="py-12 text-center text-slate-600">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <Users class="w-10 h-10 text-slate-400 stroke-1" />
                                        <p class="font-medium text-sm text-slate-600">Tidak ada data pengguna yang sesuai kriteria pencarian.</p>
                                        <button
                                            type="button"
                                            @click="resetFilters"
                                            class="mt-1 text-xs text-indigo-600 font-semibold hover:underline cursor-pointer"
                                        >
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION BAR -->
                <div
                    v-if="users.total > 0"
                    class="p-3.5 sm:p-4 border-t border-slate-200 bg-slate-50/60 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600"
                >
                    <div>
                        Menampilkan
                        <span class="font-bold text-slate-800">{{ users.from || 0 }}</span>
                        sampai
                        <span class="font-bold text-slate-800">{{ users.to || 0 }}</span>
                        dari
                        <span class="font-bold text-slate-800">{{ users.total || 0 }}</span>
                        total pengguna
                    </div>

                    <div class="flex flex-wrap items-center gap-1">
                        <template v-for="(link, idx) in users.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                :class="[
                                    'px-3 py-1.5 rounded-lg font-medium transition-colors cursor-pointer',
                                    link.active
                                        ? 'bg-primary text-white font-bold shadow-2xs'
                                        : 'hover:bg-slate-200 text-slate-600',
                                ]"
                                v-html="link.label"
                                preserve-scroll
                            />
                            <span
                                v-else
                                class="px-2 py-1.5 text-slate-300 select-none"
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </div>

            <!-- ─── TABEL KHUSUS: PENGGUNA DINONAKTIFKAN ──────────────────── -->
            <div
                v-if="deactivatedUsers && deactivatedUsers.length > 0"
                class="bg-white rounded-xl border border-rose-200 shadow-2xs overflow-hidden"
            >
                <div class="px-4 py-3.5 bg-rose-50/80 border-b border-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="p-2 rounded-lg bg-rose-100 text-rose-700 border border-rose-200 shrink-0">
                            <UserX class="w-4 h-4" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-rose-950">
                                    Pengguna Dinonaktifkan
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-600 text-white tabular-nums">
                                    {{ deactivatedUsers.length }}
                                </span>
                            </div>
                            <p class="text-[11px] text-rose-900/90 mt-0.5">
                                Akun yang aksesnya sedang ditangguhkan oleh Administrator. Gunakan menu aksi untuk mengaktifkan kembali jika diperlukan.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-rose-50/40 border-b border-rose-200/70 text-[11px] font-semibold text-slate-700 uppercase tracking-wider">
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Pengguna</th>
                                <th class="py-3 px-4">Role &amp; Email</th>
                                <th class="py-3 px-4">Unit SPPG</th>
                                <th class="py-3 px-4">Keterangan Nonaktif</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-100/80 text-xs text-slate-700">
                            <tr
                                v-for="(u, idx) in deactivatedUsers"
                                :key="`deactivated-${u.id}`"
                                class="hover:bg-rose-50/30 transition-colors"
                            >
                                <td class="py-3 px-4 text-center font-semibold text-slate-500 tabular-nums">
                                    {{ idx + 1 }}
                                </td>
                                <!-- Pengguna -->
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-rose-600 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs">
                                            {{ getInitials(u.nama) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <p class="font-bold text-slate-900 truncate">
                                                    {{ u.nama_lengkap || u.nama }}
                                                </p>
                                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-extrabold bg-rose-100 text-rose-800 border border-rose-200 uppercase">
                                                    Nonaktif
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Mail class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.email }}</span>
                                            </p>
                                            <p v-if="u.telepon" class="text-[10.5px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Phone class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.telepon }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Email -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border bg-slate-100 text-slate-700 border-slate-200">
                                                {{ formatRole(u.role) }}
                                            </span>
                                            <span
                                                v-if="u.jabatan"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"
                                            >
                                                {{ u.jabatan }}
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Unit SPPG -->
                                <td class="py-3 px-4">
                                    <div v-if="u.unit_sppg" class="max-w-[220px]">
                                        <p class="font-bold text-slate-900 truncate">{{ u.unit_sppg.nama }}</p>
                                        <p class="text-[10.5px] font-mono text-indigo-600 truncate">ID: {{ u.unit_sppg.id_sppg }}</p>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-400 italic">Belum didaftarkan</span>
                                </td>

                                <!-- Keterangan Nonaktif -->
                                <td class="py-3 px-4 max-w-[260px]">
                                    <p class="text-[11px] text-rose-800 font-medium break-words">
                                        {{ u.alasan_nonaktif || "Dinonaktifkan oleh Administrator" }}
                                    </p>
                                    <p v-if="u.dinonaktifkan_pada" class="text-[10px] text-slate-500 mt-0.5">
                                        Sejak: {{ u.dinonaktifkan_pada }}
                                    </p>
                                </td>

                                <!-- Aksi -->
                                <td class="py-3 px-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openDetail(u)"
                                            aria-label="Lihat detail profil"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer"
                                            title="Lihat Detail Profil"
                                        >
                                            <Eye class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            @click.stop="toggleRowActionMenu(u, $event)"
                                            :aria-expanded="openActionUserId === u.id"
                                            aria-label="Menu aksi pengguna"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors cursor-pointer"
                                            title="Pilihan Aksi Pengguna"
                                        >
                                            <MoreVertical class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ─── TABEL KHUSUS: PENGGUNA DINONAKTIFKAN ──────────────────── -->
            <div
                v-if="deactivatedUsers && deactivatedUsers.length > 0"
                class="bg-white rounded-xl border border-rose-200 shadow-2xs overflow-hidden"
            >
                <div class="px-4 py-3.5 bg-rose-50/80 border-b border-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="p-2 rounded-lg bg-rose-100 text-rose-700 border border-rose-200 shrink-0">
                            <UserX class="w-4 h-4" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-rose-950">
                                    Pengguna Dinonaktifkan
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-600 text-white tabular-nums">
                                    {{ deactivatedUsers.length }}
                                </span>
                            </div>
                            <p class="text-[11px] text-rose-900/90 mt-0.5">
                                Akun yang aksesnya sedang ditangguhkan oleh Administrator. Gunakan menu aksi untuk mengaktifkan kembali jika diperlukan.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-rose-50/40 border-b border-rose-200/70 text-[11px] font-semibold text-slate-700 uppercase tracking-wider">
                                <th class="py-3 px-4">Pengguna</th>
                                <th class="py-3 px-4">Role &amp; Email</th>
                                <th class="py-3 px-4">Unit SPPG</th>
                                <th class="py-3 px-4">Keterangan Nonaktif</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-100/80 text-xs text-slate-700">
                            <tr
                                v-for="(u, idx) in deactivatedUsers"
                                :key="`deactivated-${u.id}`"
                                class="hover:bg-rose-50/30 transition-colors"
                            >
                                <td class="py-3 px-4 text-center font-semibold text-slate-500 tabular-nums">
                                    {{ idx + 1 }}
                                </td>
                                <!-- Pengguna -->
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-rose-600 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs">
                                            {{ getInitials(u.nama) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <p class="font-bold text-slate-900 truncate">
                                                    {{ u.nama_lengkap || u.nama }}
                                                </p>
                                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-extrabold bg-rose-100 text-rose-800 border border-rose-200 uppercase">
                                                    Nonaktif
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Mail class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.email }}</span>
                                            </p>
                                            <p v-if="u.telepon" class="text-[10.5px] text-slate-600 truncate flex items-center gap-1 mt-0.5">
                                                <Phone class="w-3 h-3 text-slate-500 shrink-0" />
                                                <span>{{ u.telepon }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Email -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border bg-slate-100 text-slate-700 border-slate-200">
                                                {{ formatRole(u.role) }}
                                            </span>
                                            <span
                                                v-if="u.jabatan"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"
                                            >
                                                {{ u.jabatan }}
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Unit SPPG -->
                                <td class="py-3 px-4">
                                    <div v-if="u.unit_sppg" class="max-w-[220px]">
                                        <p class="font-bold text-slate-900 truncate">{{ u.unit_sppg.nama }}</p>
                                        <p class="text-[10.5px] font-mono text-indigo-600 truncate">ID: {{ u.unit_sppg.id_sppg }}</p>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-400 italic">Belum didaftarkan</span>
                                </td>

                                <!-- Keterangan Nonaktif -->
                                <td class="py-3 px-4 max-w-[260px]">
                                    <p class="text-[11px] text-rose-800 font-medium break-words">
                                        {{ u.alasan_nonaktif || "Dinonaktifkan oleh Administrator" }}
                                    </p>
                                    <p v-if="u.dinonaktifkan_pada" class="text-[10px] text-slate-500 mt-0.5">
                                        Sejak: {{ u.dinonaktifkan_pada }}
                                    </p>
                                </td>

                                <!-- Aksi -->
                                <td class="py-3 px-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openDetail(u)"
                                            aria-label="Lihat detail profil"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer"
                                            title="Lihat Detail Profil"
                                        >
                                            <Eye class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            @click.stop="toggleRowActionMenu(u, $event)"
                                            :aria-expanded="openActionUserId === u.id"
                                            aria-label="Menu aksi pengguna"
                                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors cursor-pointer"
                                            title="Pilihan Aksi Pengguna"
                                        >
                                            <MoreVertical class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        </Deferred>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL DETAIL PENGGUNA & SPPG (TELEPORT KE BODY) ───────────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showDetailModal && selectedUser"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeDetail"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal detail pengguna"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeDetail"
                ></button>

                <!-- Modal Dialog -->
                <div
                    class="relative z-10 bg-white rounded-2xl shadow-lg max-w-3xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-200 my-8 animate-in zoom-in-95 duration-200"
                >
                    <!-- Modal Header -->
                    <div class="p-4 sm:p-5 border-b border-slate-100 flex items-start sm:items-center justify-between gap-3 bg-slate-50/80">
                        <div class="flex items-start sm:items-center gap-3 min-w-0 flex-1">
                            <div
                                class="w-10 h-10 rounded-xl flex items-center justify-center font-bold text-sm text-white shadow-xs shrink-0"
                                :class="
                                    selectedUser.role === 'administrator'
                                        ? 'bg-indigo-600'
                                        : 'bg-emerald-600'
                                "
                            >
                                {{ getInitials(selectedUser.nama) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm sm:text-base font-bold text-slate-900 leading-tight break-words">
                                    {{ selectedUser.nama_lengkap || selectedUser.nama }}
                                </h3>
                                <p class="text-xs text-slate-600 mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                    <span class="break-all">{{ selectedUser.email }}</span>
                                    <span>|</span>
                                    <span class="font-semibold text-indigo-600">{{ formatRole(selectedUser.role) }}</span>
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="closeDetail"
                            aria-label="Tutup modal detail"
                            class="p-2 text-slate-500 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer shrink-0"
                        >
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Tab Nav -->
                    <div class="grid grid-cols-3 sm:flex sm:items-center gap-1.5 px-3.5 sm:px-5 py-2.5 border-b border-slate-100 bg-slate-50/70 shrink-0">
                        <button
                            type="button"
                            @click="activeDetailTab = 'profil'"
                            :class="[
                                'px-2 sm:px-3.5 py-2 rounded-lg text-[11px] sm:text-xs font-bold transition-all cursor-pointer flex items-center justify-center gap-1.5 text-center',
                                activeDetailTab === 'profil'
                                    ? 'bg-white text-indigo-700 border border-indigo-200 shadow-2xs'
                                    : 'border border-transparent text-slate-600 hover:text-slate-900 hover:bg-white/70',
                            ]"
                        >
                            <Users class="w-3.5 h-3.5 shrink-0" />
                            <span class="truncate">Profil</span>
                        </button>
                        <button
                            type="button"
                            @click="activeDetailTab = 'unit'"
                            :class="[
                                'px-2 sm:px-3.5 py-2 rounded-lg text-[11px] sm:text-xs font-bold transition-all cursor-pointer flex items-center justify-center gap-1.5 text-center',
                                activeDetailTab === 'unit'
                                    ? 'bg-white text-indigo-700 border border-indigo-200 shadow-2xs'
                                    : 'border border-transparent text-slate-600 hover:text-slate-900 hover:bg-white/70',
                            ]"
                        >
                            <Building2 class="w-3.5 h-3.5 shrink-0" />
                            <span class="truncate">Unit SPPG</span>
                        </button>
                        <button
                            type="button"
                            @click="activeDetailTab = 'langganan'"
                            :class="[
                                'px-2 sm:px-3.5 py-2 rounded-lg text-[11px] sm:text-xs font-bold transition-all cursor-pointer flex items-center justify-center gap-1.5 text-center',
                                activeDetailTab === 'langganan'
                                    ? 'bg-white text-indigo-700 border border-indigo-200 shadow-2xs'
                                    : 'border border-transparent text-slate-600 hover:text-slate-900 hover:bg-white/70',
                            ]"
                        >
                            <CreditCard class="w-3.5 h-3.5 shrink-0" />
                            <span class="truncate">Langganan</span>
                        </button>
                    </div>

                    <!-- Modal Body Scrollable -->
                    <div class="p-5 sm:p-6 overflow-y-auto space-y-4 text-xs text-slate-700 flex-1">
                        <!-- TAB 1: PROFIL PENGGUNA -->
                        <div v-if="activeDetailTab === 'profil'" class="space-y-3.5">
                            <div
                                v-if="!selectedUser.is_active"
                                class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1"
                            >
                                <div class="flex items-center justify-between gap-2 font-bold text-rose-800">
                                    <span>Status Akun: Dinonaktifkan</span>
                                    <span v-if="selectedUser.dinonaktifkan_pada" class="text-[11px] font-normal text-rose-700">
                                        {{ selectedUser.dinonaktifkan_pada }}
                                    </span>
                                </div>
                                <p class="text-[11.5px]">
                                    Alasan: {{ selectedUser.alasan_nonaktif || "Akun dinonaktifkan sementara oleh Administrator." }}
                                </p>
                            </div>
                            <div v-if="selectedUser.role === 'superadmin'" class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Nama Lengkap</span>
                                    <p class="font-bold text-slate-900 text-sm">
                                        {{ selectedUser.nama }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Email Akun</span>
                                    <p class="font-bold text-slate-900 text-sm">
                                        {{ selectedUser.email }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Peran Platform</span>
                                    <p class="font-semibold text-slate-900">
                                        Superadmin (Akses Penuh Platform)
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Terdaftar Pada</span>
                                    <p class="font-semibold text-slate-900">
                                        {{ selectedUser.created_at || '-' }}
                                    </p>
                                </div>
                            </div>

                            <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Nama Lengkap & Gelar</span>
                                    <p class="font-bold text-slate-900 text-sm">
                                        {{ selectedUser.nama_lengkap || selectedUser.nama }}
                                    </p>
                                    <p class="text-[11px] text-slate-600">
                                        Gelar Depan: {{ selectedUser.gelar_depan || '-' }} | Gelar Belakang: {{ selectedUser.gelar_belakang || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Identitas NIK & NIP</span>
                                    <p class="font-bold text-slate-900 text-sm">
                                        NIK: {{ selectedUser.nik || '-' }}
                                    </p>
                                    <p class="text-[11px] text-slate-600">
                                        NIP: {{ selectedUser.nip || 'Belum diisi' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Tempat & Tanggal Lahir</span>
                                    <p class="font-bold text-slate-900">
                                        {{ selectedUser.tempat_lahir || '-' }}, {{ selectedUser.tanggal_lahir || '-' }}
                                    </p>
                                    <p class="text-[11px] text-slate-600">
                                        Jenis Kelamin: {{ selectedUser.jenis_kelamin || '-' }} | Agama: {{ selectedUser.agama || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Kontak Pengguna</span>
                                    <p class="font-bold text-slate-900">
                                        Telepon / WA: {{ selectedUser.telepon || '-' }}
                                    </p>
                                    <p class="text-[11px] text-slate-600">
                                        Email: {{ selectedUser.email }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Pendidikan Terakhir</span>
                                    <p class="font-semibold text-slate-800">
                                        Jenjang: {{ selectedUser.jenjang_pendidikan || '-' }} - Bidang: {{ selectedUser.bidang_pendidikan || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Alamat KTP</span>
                                    <p class="font-medium text-slate-800">
                                        {{ selectedUser.alamat_lengkap_ktp || 'Belum diisi' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Alamat Domisili</span>
                                    <p class="font-medium text-slate-800">
                                        {{ selectedUser.alamat_lengkap_domisili || 'Belum diisi' }}
                                    </p>
                                    <p v-if="selectedUser.latitude_domisili" class="text-[11px] text-indigo-600 font-mono mt-1">
                                        Koordinat: {{ selectedUser.latitude_domisili }}, {{ selectedUser.longitude_domisili }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: DATA UNIT SPPG -->
                        <div v-if="activeDetailTab === 'unit'" class="space-y-3.5">
                            <div v-if="selectedUser.unit_sppg" class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <div class="p-3.5 bg-indigo-50/60 rounded-xl border border-indigo-100 space-y-1 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-indigo-500">Nama Unit SPPG</span>
                                    <p class="font-black text-slate-900 text-base">
                                        {{ selectedUser.unit_sppg.nama }}
                                    </p>
                                    <p class="text-xs font-mono font-bold text-indigo-700">
                                        ID SPPG: {{ selectedUser.unit_sppg.id_sppg }} | Kode: {{ selectedUser.unit_sppg.kode_sppg || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Status & Operasional</span>
                                    <p class="font-bold text-slate-900 capitalize">
                                        {{ selectedUser.unit_sppg.status || 'Aktif' }}
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        Tgl Operasional: {{ selectedUser.unit_sppg.tanggal_operasional || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Wilayah Administratif</span>
                                    <p class="font-bold text-slate-900">
                                        {{ selectedUser.unit_sppg.kabupaten || '-' }}, {{ selectedUser.unit_sppg.provinsi || '-' }}
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        Kec: {{ selectedUser.unit_sppg.kecamatan || '-' }} | Desa: {{ selectedUser.unit_sppg.desa_kelurahan || '-' }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Alamat Lengkap Unit SPPG</span>
                                    <p class="font-medium text-slate-800">
                                        {{ selectedUser.unit_sppg.alamat_lengkap || 'Belum diisi' }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 mt-1">
                                        Kode Pos: {{ selectedUser.unit_sppg.kode_pos || '-' }}
                                    </p>
                                    <p v-if="selectedUser.unit_sppg.latitude" class="text-[11px] text-indigo-600 font-mono mt-0.5">
                                        Titik Koordinat: {{ selectedUser.unit_sppg.latitude }}, {{ selectedUser.unit_sppg.longitude }}
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="selectedUser.role === 'superadmin'" class="text-center py-10 text-slate-600 space-y-2">
                                <Building2 class="w-10 h-10 text-slate-400 mx-auto stroke-1" />
                                <p class="font-semibold text-slate-800">Akun Khusus Superadmin</p>
                                <p class="text-xs text-slate-600">Akun Superadmin beroperasi pada level platform dan tidak terikat pada Unit SPPG.</p>
                            </div>
                            <div v-else class="text-center py-10 text-slate-400 space-y-2">
                                <Building2 class="w-12 h-12 text-slate-300 mx-auto stroke-1" />
                                <p class="font-semibold text-slate-600">Pengguna belum mendaftarkan unit SPPG operasional.</p>
                                <p class="text-xs text-slate-400">Unit SPPG akan muncul setelah pengguna menyelesaikan tahap Onboarding.</p>
                            </div>
                        </div>

                        <!-- TAB 3: STATUS AKUN & LANGGANAN -->
                        <div v-if="activeDetailTab === 'langganan'" class="space-y-3.5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Hak Akses Role</span>
                                    <p class="font-bold text-slate-900 text-sm">
                                        {{ formatRole(selectedUser.role) }}
                                    </p>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Verifikasi Email</span>
                                    <template v-if="selectedUser.pending_password_setup">
                                        <p :class="['font-bold text-sm', selectedUser.is_setup_expired ? 'text-rose-700' : 'text-amber-700']">
                                            {{ selectedUser.is_setup_expired ? 'Verifikasi Kedaluwarsa' : 'Menunggu Buat Sandi' }}
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{
                                                selectedUser.is_setup_expired
                                                    ? `Tautan kedaluwarsa pada: ${selectedUser.password_setup_expires_at || '-'}`
                                                    : `Batas waktu verifikasi: ${selectedUser.password_setup_expires_at || '-'}`
                                            }}
                                        </p>
                                        <button
                                            type="button"
                                            @click="resendUserAccountSetup(selectedUser)"
                                            :disabled="resendingSetupUserId === selectedUser.id"
                                            :class="[
                                                'mt-1 inline-flex items-center gap-1 px-2 py-1 rounded-md border text-[11px] font-semibold transition-colors disabled:opacity-60 cursor-pointer',
                                                selectedUser.is_setup_expired
                                                    ? 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'
                                                    : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50'
                                            ]"
                                        >
                                            <Send class="w-3 h-3" />
                                            {{ resendingSetupUserId === selectedUser.id ? 'Mengirim...' : (selectedUser.is_setup_expired ? 'Buat Ulang Tautan' : 'Kirim Ulang Tautan') }}
                                        </button>
                                    </template>
                                    <template v-else>
                                        <p class="font-bold text-slate-900 text-sm">
                                            {{ selectedUser.is_email_verified ? 'Terverifikasi' : 'Belum Terverifikasi' }}
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ selectedUser.email_verified_at || 'Pengguna belum mengklik tautan verifikasi' }}
                                        </p>
                                    </template>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Paket &amp; Siklus Langganan</span>
                                    <template v-if="selectedUser.role === 'superadmin'">
                                        <p class="font-bold text-slate-900 text-sm">-</p>
                                        <p class="text-[11px] text-slate-600">Tidak berlaku untuk akun Superadmin</p>
                                    </template>
                                    <template v-else>
                                        <p class="font-bold text-slate-900 text-sm capitalize">
                                            {{ selectedUser.paket_langganan }} ({{ formatSiklusLangganan(selectedUser.siklus_langganan) }})
                                        </p>
                                        <p class="text-[11px] font-semibold text-indigo-600 flex items-center gap-1">
                                            <template v-if="selectedUser.is_child_account">
                                                <CornerDownRight class="w-3 h-3 text-blue-600 shrink-0" aria-hidden="true" />
                                                <span>{{ selectedUser.parent_user?.nama || '-' }}</span>
                                            </template>
                                            <template v-else>
                                                Tarif: {{ formatRp(selectedUser.nominal_langganan) }}
                                            </template>
                                        </p>
                                        <p v-if="selectedUser.has_used_trial" class="text-[10.5px] font-semibold text-amber-800 pt-0.5">
                                            Free Trial: Sudah Pernah Digunakan{{ selectedUser.trial_activated_at ? ` (${selectedUser.trial_activated_at})` : '' }}
                                        </p>
                                    </template>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Status Pembayaran</span>
                                    <template v-if="selectedUser.role === 'superadmin'">
                                        <p class="font-bold text-slate-900">-</p>
                                    </template>
                                    <template v-else>
                                        <p class="font-bold text-slate-900">
                                            {{ formatStatusPembayaran(selectedUser.status_pembayaran) }}
                                        </p>
                                        <p class="text-[11px] text-slate-600">
                                            Tgl Bayar: {{ selectedUser.tgl_pembayaran || '-' }}
                                        </p>
                                    </template>
                                </div>

                                <div v-if="selectedUser.role !== 'superadmin'" class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1.5 md:col-span-2">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span class="text-[10px] font-bold uppercase text-slate-600">Periode Mulai Aktif &amp; Masa Langganan</span>
                                        <span
                                            v-if="selectedUser.role === 'superadmin' || selectedUser.role === 'administrator'"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                        >
                                            {{ selectedUser.tgl_berakhir_langganan ? 'Aktif Terjadwal' : 'Akses Administrator' }}
                                        </span>
                                        <span
                                            v-else-if="selectedUser.tgl_berakhir_langganan && selectedUser.sisa_hari_langganan !== null && selectedUser.sisa_hari_langganan < 0"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                        >
                                            Masa Aktif Berakhir
                                        </span>
                                        <span
                                            v-else-if="selectedUser.is_subscription_active && selectedUser.tgl_berakhir_langganan"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        >
                                            Aktif (Sisa {{ selectedUser.sisa_hari_langganan }} Hari)
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600"
                                        >
                                            Belum Aktif
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                                        <div class="p-2 bg-white rounded-lg border border-slate-200/80">
                                            <span class="block text-[10px] text-slate-500">Tanggal Mulai Aktif</span>
                                            <span class="font-bold text-slate-900">{{ selectedUser.tgl_pembayaran || '-' }}</span>
                                        </div>
                                        <div class="p-2 bg-white rounded-lg border border-slate-200/80">
                                            <span class="block text-[10px] text-slate-500">Tanggal Berakhir Langganan</span>
                                            <span class="font-bold text-slate-900">{{ selectedUser.tgl_berakhir_langganan || '-' }}</span>
                                        </div>
                                        <div class="p-2 bg-white rounded-lg border border-slate-200/80">
                                            <span class="block text-[10px] text-slate-500">Terakhir Diperpanjang</span>
                                            <span class="font-bold text-blue-700">{{ selectedUser.tgl_diperpanjang || '-' }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1.5 md:col-span-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Status Alur Onboarding &amp; Aktivitas Terkini</span>
                                    <p class="font-bold text-slate-900">
                                        {{ selectedUser.onboarding_activity_label || formatStatusOnboarding(selectedUser.status_onboarding) }}
                                    </p>
                                    <div v-if="!selectedUser.is_onboarding_completed && (selectedUser.status_onboarding === 'sedang_mengisi' || selectedUser.onboarding_step)" class="space-y-1 pt-0.5">
                                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                                            <div
                                                class="h-full bg-blue-600 rounded-full"
                                                :style="{ width: `${selectedUser.onboarding_progress || 0}%` }"
                                            ></div>
                                        </div>
                                        <p v-if="selectedUser.onboarding_draft_saved_at" class="text-[11px] text-slate-500">
                                            Draft terakhir disimpan: {{ selectedUser.onboarding_draft_saved_at }}
                                        </p>
                                    </div>
                                    <p v-else class="text-[11px] text-slate-600">
                                        Kelengkapan Profil &amp; Unit: {{ selectedUser.is_onboarding_completed ? 'Lengkap & Siap Operasional' : 'Masih dalam proses' }}
                                    </p>
                                </div>

                                <div
                                    v-if="selectedUser.bukti_pembayaran_url || selectedUser.catatan_pembayaran"
                                    class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-2 md:col-span-2"
                                >
                                    <span class="text-[10px] font-bold uppercase text-slate-600">Bukti &amp; Catatan Transfer</span>
                                    <p v-if="selectedUser.catatan_pembayaran" class="text-[11.5px] text-slate-700">
                                        {{ selectedUser.catatan_pembayaran }}
                                    </p>
                                    <div v-if="selectedUser.bukti_pembayaran_url" class="flex items-center gap-3 pt-1">
                                        <button
                                            type="button"
                                            @click="openProofPreview(selectedUser.bukti_pembayaran_url, selectedUser)"
                                            class="inline-flex items-center gap-2 p-1.5 rounded-lg bg-white border border-slate-200 hover:border-indigo-300 transition-colors cursor-pointer"
                                        >
                                            <img
                                                :src="selectedUser.bukti_pembayaran_url"
                                                alt="Bukti Transfer"
                                                class="h-14 w-14 object-cover rounded-md"
                                            />
                                            <span class="text-xs font-bold text-indigo-700 pr-2">Lihat Bukti Transfer</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="p-3.5 sm:p-4 bg-slate-50 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 shrink-0">
                        <button
                            type="button"
                            @click="closeDetail"
                            class="w-full sm:w-auto px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold rounded-lg text-xs transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                        <button
                            v-if="canImpersonateUser(selectedUser)"
                            type="button"
                            @click="impersonateUser(selectedUser)"
                            :disabled="impersonatingUserId === selectedUser.id"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-xs transition-colors cursor-pointer disabled:opacity-60"
                        >
                            <LogIn class="w-3.5 h-3.5 shrink-0" />
                            <span>{{ impersonatingUserId === selectedUser.id ? 'Membuka...' : 'Masuk ke Tampilan Akun' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL UBAH ROLE & STATUS (TELEPORT KE BODY) ───────────────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showEditRoleModal && selectedUser"
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-role-modal-title"
                tabindex="-1"
                @keydown.esc="closeEditRole"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <button
                    type="button"
                    aria-label="Tutup modal ubah role"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/60 transition-opacity cursor-default"
                    @click="closeEditRole"
                ></button>

                <div
                    class="relative z-10 bg-white rounded-2xl shadow-lg max-w-xl w-full max-h-[92dvh] flex flex-col overflow-hidden border border-slate-200 my-auto"
                >
                    <form @submit.prevent="submitEditRole" class="flex flex-col flex-1 min-h-0">
                        <!-- Modal Header -->
                        <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-200 bg-slate-50/90 flex items-start justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">
                                    {{ getInitials(selectedUser.nama) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 id="edit-role-modal-title" class="text-sm sm:text-base font-bold text-slate-900 leading-tight">
                                            Ubah Role &amp; Status Akun
                                        </h3>
                                        <span
                                            :class="[
                                                'px-2 py-0.5 rounded-md text-[10px] font-bold border',
                                                selectedUser.is_active
                                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                    : 'bg-rose-50 text-rose-800 border-rose-200',
                                            ]"
                                        >
                                            {{ selectedUser.is_active ? "Akun Aktif" : "Dinonaktifkan" }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-600 truncate mt-0.5">
                                        <span class="font-semibold text-slate-800">{{ selectedUser.nama }}</span>
                                        <span class="mx-1 text-slate-400">&bull;</span>
                                        <span>{{ selectedUser.email }}</span>
                                    </p>
                                    <div v-if="selectedUser.unit_sppg || selectedUser.bukti_pembayaran_url" class="flex items-center gap-2 flex-wrap mt-1 text-[11px]">
                                        <span v-if="selectedUser.unit_sppg" class="inline-flex items-center gap-1 text-slate-600 font-medium">
                                            <Building2 class="w-3 h-3 text-slate-500 shrink-0" />
                                            <span class="truncate max-w-[200px]">{{ selectedUser.unit_sppg.nama }}</span>
                                        </span>
                                        <button
                                            v-if="selectedUser.bukti_pembayaran_url"
                                            type="button"
                                            @click="openProofPreview(selectedUser.bukti_pembayaran_url, selectedUser)"
                                            class="inline-flex items-center gap-1 font-bold text-blue-600 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600 rounded cursor-pointer"
                                        >
                                            <Eye class="w-3 h-3 shrink-0" />
                                            <span>Lihat Bukti Transfer</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="closeEditRole"
                                aria-label="Tutup modal ubah role"
                                class="h-9 w-9 flex items-center justify-center text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 rounded-lg cursor-pointer shrink-0 focus-visible:outline-2 focus-visible:outline-blue-600"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Modal Body -->
                        <div class="p-4 sm:p-5 space-y-5 text-xs flex-1 min-h-0 overflow-y-auto">
                            <!-- 1. Role Pengguna (Segmented Control + Quick Action) -->
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <label class="font-bold text-slate-900 flex items-center gap-1.5">
                                        <Shield class="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                        <span>Hak Akses (Role Pengguna)</span>
                                    </label>
                                    <button
                                        v-if="isSuperAdmin"
                                        type="button"
                                        @click="applyQuickActivateMember"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        <Zap class="w-3 h-3 shrink-0" />
                                        <span>Aktifkan &amp; Set Lunas</span>
                                    </button>
                                </div>

                                <div
                                    :class="[
                                        'grid gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200',
                                        isSuperAdmin ? 'grid-cols-3' : 'grid-cols-2',
                                    ]"
                                    role="radiogroup"
                                    aria-label="Role Pengguna"
                                >
                                    <button
                                        v-for="opt in editRoleOptions"
                                        :key="opt.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="editForm.role === opt.value"
                                        @click="editForm.role = opt.value"
                                        :class="[
                                            'flex items-center justify-center gap-1.5 py-2 px-2 rounded-lg text-xs font-bold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                            editForm.role === opt.value
                                                ? 'bg-blue-600 text-white shadow-2xs'
                                                : 'text-slate-700 hover:bg-white/80 hover:text-slate-900',
                                        ]"
                                    >
                                        <User v-if="opt.value === 'guest'" class="w-3.5 h-3.5 shrink-0" />
                                        <UserCheck v-else-if="opt.value === 'member'" class="w-3.5 h-3.5 shrink-0" />
                                        <ShieldCheck v-else class="w-3.5 h-3.5 shrink-0" />
                                        <span class="truncate">{{ opt.label }}</span>
                                    </button>
                                </div>
                                <p class="text-[11px] text-slate-600 leading-snug">
                                    {{ activeRoleHint }}
                                </p>

                                <div class="pt-1 space-y-1">
                                    <label
                                        for="edit-user-jabatan"
                                        class="block text-[11px] font-bold text-slate-700"
                                    >
                                        Jabatan Operasional
                                    </label>
                                    <select
                                        id="edit-user-jabatan"
                                        v-model="editForm.jabatan"
                                        class="w-full h-9 px-3 rounded-lg border border-slate-200 bg-white text-xs text-slate-900 font-medium focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600"
                                    >
                                        <option value="">-- Sesuai Data Petugas / Default --</option>
                                        <option
                                            v-for="jab in jabatanOptionsList"
                                            :key="jab"
                                            :value="jab"
                                        >
                                            {{ jab }}
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <template v-if="isSuperAdmin">
                            <div class="border-t border-slate-100"></div>

                            <div
                                v-if="selectedUser?.is_child_account && editForm.role !== 'superadmin'"
                                class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 space-y-1"
                            >
                                <p class="font-bold">Status Langganan Terhubung ke Pengelola Unit</p>
                                <p class="text-[11px] text-blue-800 leading-relaxed">
                                    Akun ini terhubung dalam satu unit SPPG bersama <strong>{{ selectedUser.parent_user?.nama }}</strong>. Paket, status pembayaran, dan masa aktif otomatis mengikuti akun pengelola tersebut.
                                </p>
                            </div>

                            <!-- 2. Paket Langganan (Interactive Cards - Hanya untuk Akun Induk / Mandiri) -->
                            <div v-if="!selectedUser?.is_child_account || editForm.role === 'superadmin'" class="space-y-2">
                                <label class="font-bold text-slate-900 flex items-center gap-1.5">
                                    <CreditCard class="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                    <span>Paket Langganan</span>
                                </label>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" role="radiogroup" aria-label="Paket Langganan">
                                    <button
                                        v-for="pkg in editPaketOptions"
                                        :key="pkg.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="editForm.paket_langganan === pkg.value"
                                        :disabled="pkg.disabled"
                                        @click="onSelectPaketLangganan(pkg.value)"
                                        :class="[
                                            'p-2.5 rounded-xl border text-left transition-colors focus-visible:outline-2 focus-visible:outline-blue-600',
                                            pkg.disabled
                                                ? 'bg-slate-50 border-slate-200 text-slate-400 cursor-not-allowed opacity-70'
                                                : editForm.paket_langganan === pkg.value
                                                  ? 'bg-blue-50 border-blue-600 text-slate-900 cursor-pointer ring-1 ring-blue-600'
                                                  : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-800 cursor-pointer',
                                        ]"
                                    >
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="font-bold text-xs">{{ pkg.label }}</span>
                                            <Check
                                                v-if="editForm.paket_langganan === pkg.value"
                                                class="w-3.5 h-3.5 text-blue-600 shrink-0"
                                            />
                                        </div>
                                        <div
                                            class="text-[11px] font-medium mt-0.5 tabular-nums"
                                            :class="pkg.disabled ? 'text-slate-500' : editForm.paket_langganan === pkg.value ? 'text-blue-700 font-semibold' : 'text-slate-600'"
                                        >
                                            {{ pkg.disabled ? "Sudah terpakai" : pkg.badge }}
                                        </div>
                                    </button>
                                </div>
                                <p v-if="isTrialLocked" class="text-[11px] text-amber-800 font-medium flex items-center gap-1.5">
                                    <AlertCircle class="w-3.5 h-3.5 shrink-0 text-amber-700" />
                                    <span>Free Trial 3 Hari sudah pernah digunakan pada akun ini dan hanya berlaku 1 kali.</span>
                                </p>
                            </div>

                            <div v-if="!selectedUser?.is_child_account || editForm.role === 'superadmin'" class="border-t border-slate-100"></div>

                            <!-- 3. Status Pembayaran & Onboarding -->
                            <div :class="['grid gap-4', (!selectedUser?.is_child_account || editForm.role === 'superadmin') ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1']">
                                <!-- Status Pembayaran -->
                                <div v-if="!selectedUser?.is_child_account || editForm.role === 'superadmin'" class="space-y-2">
                                    <label class="block font-bold text-slate-900">Status Pembayaran</label>
                                    <div class="grid grid-cols-3 sm:grid-cols-1 gap-1.5" role="radiogroup" aria-label="Status Pembayaran">
                                        <button
                                            v-for="st in editStatusPembayaranOptions"
                                            :key="st.value"
                                            type="button"
                                            role="radio"
                                            :aria-checked="editForm.status_pembayaran === st.value"
                                            @click="onSelectStatusPembayaran(st.value)"
                                            :class="[
                                                'px-2.5 py-2 rounded-lg border text-xs font-semibold flex items-center justify-between gap-1.5 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                                editForm.status_pembayaran === st.value
                                                    ? st.tone === 'emerald'
                                                        ? 'bg-emerald-50 border-emerald-600 text-emerald-900'
                                                        : st.tone === 'amber'
                                                          ? 'bg-amber-50 border-amber-600 text-amber-900'
                                                          : 'bg-rose-50 border-rose-600 text-rose-900'
                                                    : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50',
                                            ]"
                                        >
                                            <span class="truncate">{{ st.label }}</span>
                                            <Check
                                                v-if="editForm.status_pembayaran === st.value"
                                                class="w-3.5 h-3.5 shrink-0"
                                            />
                                        </button>
                                    </div>
                                </div>

                                <!-- Status Onboarding -->
                                <div class="space-y-2">
                                    <label class="block font-bold text-slate-900">Status Onboarding Data</label>
                                    <div class="grid grid-cols-3 sm:grid-cols-1 gap-1.5" role="radiogroup" aria-label="Status Onboarding Data">
                                        <button
                                            v-for="ob in editStatusOnboardingOptions"
                                            :key="ob.value"
                                            type="button"
                                            role="radio"
                                            :aria-checked="editForm.status_onboarding === ob.value"
                                            @click="editForm.status_onboarding = ob.value"
                                            :class="[
                                                'px-2.5 py-2 rounded-lg border text-xs font-semibold flex items-center justify-between gap-1.5 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                                editForm.status_onboarding === ob.value
                                                    ? ob.tone === 'emerald'
                                                        ? 'bg-emerald-50 border-emerald-600 text-emerald-900'
                                                        : ob.tone === 'amber'
                                                          ? 'bg-amber-50 border-amber-600 text-amber-900'
                                                          : 'bg-slate-100 border-slate-600 text-slate-900'
                                                    : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50',
                                            ]"
                                        >
                                            <span class="truncate">{{ ob.label }}</span>
                                            <Check
                                                v-if="editForm.status_onboarding === ob.value"
                                                class="w-3.5 h-3.5 shrink-0"
                                            />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div v-if="!selectedUser?.is_child_account || editForm.role === 'superadmin'" class="border-t border-slate-100"></div>

                            <!-- 4. Masa Aktif Langganan + Preset Cepat + Indikator Live -->
                            <div v-if="!selectedUser?.is_child_account || editForm.role === 'superadmin'" class="space-y-2.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <label class="font-bold text-slate-900 flex items-center gap-1.5">
                                        <Calendar class="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                        <span>Masa Aktif Langganan</span>
                                    </label>
                                    <button
                                        v-if="editForm.tgl_pembayaran || editForm.tgl_berakhir_langganan"
                                        type="button"
                                        @click="clearEditDates"
                                        class="text-[11px] font-semibold text-slate-600 hover:text-rose-700 hover:underline cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600 rounded"
                                    >
                                        Kosongkan tanggal
                                    </button>
                                </div>

                                <!-- Quick Duration Chips -->
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[11px] font-medium text-slate-600 mr-0.5">Durasi cepat:</span>
                                    <button
                                        type="button"
                                        @click="applyDurationPreset({ days: 3 })"
                                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 border border-slate-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        +3 Hari
                                    </button>
                                    <button
                                        type="button"
                                        @click="applyDurationPreset({ months: 1 })"
                                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 border border-slate-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        +1 Bulan
                                    </button>
                                    <button
                                        type="button"
                                        @click="applyDurationPreset({ months: 3 })"
                                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 border border-slate-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        +3 Bulan
                                    </button>
                                    <button
                                        type="button"
                                        @click="applyDurationPreset({ months: 6 })"
                                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 border border-slate-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        +6 Bulan
                                    </button>
                                    <button
                                        type="button"
                                        @click="applyDurationPreset({ years: 1 })"
                                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 border border-slate-200 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600"
                                    >
                                        +1 Tahun
                                    </button>
                                </div>

                                <!-- Tanggal Input -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="space-y-1">
                                        <label for="edit-tgl-mulai" class="block text-[11px] font-semibold text-slate-700">Tanggal Mulai Aktif</label>
                                        <input
                                            id="edit-tgl-mulai"
                                            v-model="editForm.tgl_pembayaran"
                                            type="date"
                                            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600 font-semibold text-slate-900 tabular-nums"
                                        />
                                    </div>
                                    <div class="space-y-1">
                                        <label for="edit-tgl-berakhir" class="block text-[11px] font-semibold text-slate-700">Tanggal Berakhir Langganan</label>
                                        <input
                                            id="edit-tgl-berakhir"
                                            v-model="editForm.tgl_berakhir_langganan"
                                            type="date"
                                            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg focus:border-blue-600 focus-visible:outline-2 focus-visible:outline-blue-600 font-semibold text-slate-900 tabular-nums"
                                        />
                                    </div>
                                </div>

                                <!-- Indikator Status Masa Aktif Live -->
                                <div
                                    :class="[
                                        'px-3 py-2 rounded-lg border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 text-[11px]',
                                        editDurationPreview.tone === 'emerald'
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                            : editDurationPreview.tone === 'amber'
                                              ? 'bg-amber-50 border-amber-200 text-amber-900'
                                              : editDurationPreview.tone === 'rose'
                                                ? 'bg-rose-50 border-rose-200 text-rose-900'
                                                : 'bg-slate-50 border-slate-200 text-slate-700',
                                    ]"
                                >
                                    <div class="flex items-center gap-1.5 font-bold">
                                        <Clock class="w-3.5 h-3.5 shrink-0" />
                                        <span>{{ editDurationPreview.statusText }}</span>
                                    </div>
                                    <span class="font-medium tabular-nums">
                                        {{ editDurationPreview.detailText }}
                                    </span>
                                </div>

                                <p v-if="editForm.errors.tgl_berakhir_langganan" class="text-[11px] text-rose-700 font-semibold">
                                    {{ editForm.errors.tgl_berakhir_langganan }}
                                </p>
                            </div>
                            </template>
                        </div>

                        <!-- Modal Footer -->
                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 shrink-0">
                            <div class="flex items-center justify-between sm:justify-start gap-2 text-[11px] text-slate-600">
                                <span v-if="editChangedFields.length > 0" class="font-semibold text-slate-800">
                                    Diubah: {{ editChangedFields.join(", ") }}
                                </span>
                                <span v-else>Belum ada perubahan</span>
                                <button
                                    v-if="editChangedFields.length > 0"
                                    type="button"
                                    @click="resetEditChanges"
                                    class="font-bold text-blue-600 hover:underline cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600 rounded"
                                >
                                    Reset
                                </button>
                            </div>

                            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2">
                                <button
                                    type="button"
                                    @click="closeEditRole"
                                    class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer text-center focus-visible:outline-2 focus-visible:outline-blue-600"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    :disabled="editForm.processing || ((!selectedUser?.is_child_account || editForm.role === 'superadmin') && editDurationPreview.isInvalidRange)"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-blue-600"
                                >
                                    <Check class="w-4 h-4 shrink-0" />
                                    <span>{{ editForm.processing ? "Menyimpan..." : "Simpan Perubahan" }}</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL KONFIRMASI HAPUS PENGGUNA (TELEPORT KE BODY) ───────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showDeleteModal && userToDelete"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeDeleteModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal hapus akun"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeDeleteModal"
                ></button>

                <div class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-4 animate-in zoom-in-95 duration-200 my-8">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                            <Trash2 class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 leading-tight">
                                Hapus Akun Pengguna
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Tindakan ini tidak dapat dibatalkan
                            </p>
                        </div>
                    </div>

                    <p class="text-xs text-slate-600 leading-relaxed">
                        Apakah Anda yakin ingin menghapus akun <span class="font-bold text-slate-900">{{ userToDelete.nama }}</span> (<span class="font-mono text-slate-800">{{ userToDelete.email }}</span>) beserta seluruh data operasional SPPG terkait?
                    </p>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeDeleteModal"
                            :disabled="isDeleting"
                            class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="submitDeleteUser"
                            :disabled="isDeleting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Trash2 class="w-3.5 h-3.5" />
                            <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Akun' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL VERIFIKASI EMAIL MANUAL (TELEPORT KE BODY) ─────────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showVerifyModal && userToVerify"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeVerifyModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal verifikasi email"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeVerifyModal"
                ></button>

                <div class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-4 animate-in zoom-in-95 duration-200 my-8">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-emerald-100 text-emerald-700 shrink-0">
                            <MailCheck class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 leading-tight">
                                Verifikasi Email Manual
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Tandai email pengguna sebagai terverifikasi
                            </p>
                        </div>
                    </div>

                    <p class="text-xs text-slate-600 leading-relaxed">
                        Tandai email <span class="font-mono font-semibold text-slate-900">{{ userToVerify.email }}</span> milik <span class="font-bold text-slate-900">{{ userToVerify.nama }}</span> sebagai terverifikasi tanpa menunggu pengguna mengklik tautan email?
                    </p>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeVerifyModal"
                            class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="submitVerifyEmail"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer"
                        >
                            <Check class="w-3.5 h-3.5" />
                            <span>Verifikasi Sekarang</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL NONAKTIFKAN / AKTIFKAN AKUN PENGGUNA ────────────────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showStatusModal && userToToggleStatus"
                role="dialog"
                aria-modal="true"
                aria-labelledby="toggle-status-title"
                tabindex="-1"
                @keydown.esc="closeToggleStatusModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal ubah status akun"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeToggleStatusModal"
                ></button>

                <form
                    @submit.prevent="submitToggleStatus"
                    class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-4 animate-in zoom-in-95 duration-200 my-8"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="p-2.5 rounded-xl shrink-0"
                            :class="
                                userToToggleStatus.is_active
                                    ? 'bg-amber-100 text-amber-800'
                                    : 'bg-emerald-100 text-emerald-700'
                            "
                        >
                            <UserX v-if="userToToggleStatus.is_active" class="h-5 w-5" />
                            <UserCheck v-else class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="toggle-status-title" class="text-sm font-bold text-slate-900 leading-tight">
                                {{ userToToggleStatus.is_active ? 'Nonaktifkan Akun Pengguna' : 'Aktifkan Kembali Akun Pengguna' }}
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                {{ userToToggleStatus.nama }} ({{ userToToggleStatus.email }})
                            </p>
                        </div>
                    </div>

                    <p v-if="userToToggleStatus.is_active" class="text-xs text-slate-600 leading-relaxed">
                        Pengguna ini tidak akan dapat membuka halaman operasional maupun melakukan aktivitas di akunnya, dan akan langsung melihat peringatan penonaktifan setiap kali mengakses sistem.
                    </p>
                    <p v-else class="text-xs text-slate-600 leading-relaxed">
                        Akun ini akan diaktifkan kembali sehingga pengguna dapat mengakses seluruh fitur SIPEGE seperti semula.
                    </p>

                    <div v-if="userToToggleStatus.is_active" class="space-y-1.5">
                        <label for="alasan-nonaktif" class="block text-xs font-bold text-slate-700">
                            Alasan Penonaktifan (Opsional)
                        </label>
                        <textarea
                            id="alasan-nonaktif"
                            v-model="statusForm.alasan_nonaktif"
                            rows="3"
                            maxlength="500"
                            placeholder="Contoh: Masa langganan belum diperpanjang atau pelanggaran ketentuan penggunaan..."
                            class="w-full rounded-xl border border-slate-300 bg-slate-50 focus:bg-white px-3 py-2 text-xs text-slate-900 focus:border-amber-500 focus:ring-amber-500/20"
                        ></textarea>
                        <p v-if="statusForm.errors.alasan_nonaktif" class="text-xs text-rose-600 font-medium">
                            {{ statusForm.errors.alasan_nonaktif }}
                        </p>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeToggleStatusModal"
                            :disabled="statusForm.processing"
                            class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="statusForm.processing"
                            :class="[
                                'w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50',
                                userToToggleStatus.is_active
                                    ? 'bg-amber-600 hover:bg-amber-700'
                                    : 'bg-emerald-600 hover:bg-emerald-700',
                            ]"
                        >
                            <UserX v-if="userToToggleStatus.is_active" class="w-3.5 h-3.5" />
                            <UserCheck v-else class="w-3.5 h-3.5" />
                            <span>
                                {{
                                    statusForm.processing
                                        ? 'Memproses...'
                                        : userToToggleStatus.is_active
                                        ? 'Ya, Nonaktifkan'
                                        : 'Ya, Aktifkan Kembali'
                                }}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </Teleport>
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── FLOATING DROPDOWN AKSI PENGGUNA (TELEPORT KE BODY) ───────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <template v-if="openActionUserId && activeActionUser">
                <button
                    type="button"
                    aria-label="Tutup menu aksi pengguna"
                    tabindex="-1"
                    class="fixed inset-0 z-[99990] cursor-default"
                    @click="closeRowActionMenu"
                ></button>

                <div
                    role="menu"
                    class="fixed z-[99991] w-56 bg-white rounded-xl border border-slate-200 shadow-lg overflow-hidden text-left"
                    :style="{
                        top: `${actionDropdownPos.top}px`,
                        right: `${actionDropdownPos.right}px`,
                    }"
                >
                    <div class="px-3 py-2 bg-slate-50 border-b border-slate-100">
                        <p class="text-[11px] font-bold text-slate-900 truncate">
                            {{ activeActionUser.nama }}
                        </p>
                        <p class="text-[10px] text-slate-600 truncate">
                            {{ activeActionUser.email }}
                        </p>
                    </div>

                    <div class="py-1 text-xs">
                        <button
                            v-if="canImpersonateUser(activeActionUser)"
                            type="button"
                            role="menuitem"
                            @click="impersonateUser(activeActionUser)"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer text-left"
                        >
                            <LogIn class="w-4 h-4 shrink-0 text-blue-600" />
                            <span>Masuk ke Tampilan Akun</span>
                        </button>

                        <button
                            v-if="isSuperAdmin && !activeActionUser.is_child_account && activeActionUser.status_pembayaran === 'menunggu_pembayaran'"
                            type="button"
                            role="menuitem"
                            @click="openApproveSubModal(activeActionUser); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-emerald-800 hover:bg-emerald-50 transition-colors cursor-pointer text-left"
                        >
                            <CheckCircle2 class="w-4 h-4 shrink-0 text-emerald-700" />
                            <span>Tinjau Pengajuan Paket</span>
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            @click="openDetail(activeActionUser); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition-colors cursor-pointer text-left"
                        >
                            <Eye class="w-4 h-4 shrink-0 text-slate-600" />
                            <span>Lihat Detail Profil &amp; SPPG</span>
                        </button>

                        <button
                            v-if="canManageUser(activeActionUser)"
                            type="button"
                            role="menuitem"
                            @click="openEditRole(activeActionUser); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer text-left"
                        >
                            <Edit class="w-4 h-4 shrink-0 text-blue-600" />
                            <span>Ubah Role &amp; Status</span>
                        </button>

                        <button
                            v-if="isSuperAdmin && !activeActionUser.is_email_verified"
                            type="button"
                            role="menuitem"
                            @click="openVerifyModal(activeActionUser); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-amber-800 hover:bg-amber-50 transition-colors cursor-pointer text-left"
                        >
                            <MailCheck class="w-4 h-4 shrink-0 text-amber-700" />
                            <span>Verifikasi Email Manual</span>
                        </button>

                        <button
                            v-if="canManageUser(activeActionUser)"
                            type="button"
                            role="menuitem"
                            @click="openToggleStatusModal(activeActionUser); closeRowActionMenu()"
                            :class="[
                                'w-full flex items-center gap-2.5 px-3 py-2 font-semibold transition-colors cursor-pointer text-left',
                                activeActionUser.is_active
                                    ? 'text-amber-800 hover:bg-amber-50'
                                    : 'text-emerald-800 hover:bg-emerald-50',
                            ]"
                        >
                            <UserX v-if="activeActionUser.is_active" class="w-4 h-4 shrink-0 text-amber-700" />
                            <UserCheck v-else class="w-4 h-4 shrink-0 text-emerald-700" />
                            <span>{{ activeActionUser.is_active ? 'Nonaktifkan Akun' : 'Aktifkan Kembali Akun' }}</span>
                        </button>

                        <div v-if="canManageUser(activeActionUser)" class="my-1 border-t border-slate-100"></div>

                        <button
                            v-if="canManageUser(activeActionUser)"
                            type="button"
                            role="menuitem"
                            @click="openDeleteModal(activeActionUser); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer text-left"
                        >
                            <Trash2 class="w-4 h-4 shrink-0 text-rose-700" />
                            <span>Hapus Akun Pengguna</span>
                        </button>
                    </div>
                </div>
            </template>
        </Teleport>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- ─── MODAL TINJAU PENGAJUAN LANGGANAN (SETUJUI / TOLAK) ─────────── -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="showApproveSubModal && userToApproveSub"
                role="dialog"
                aria-modal="true"
                aria-labelledby="approve-sub-title"
                tabindex="-1"
                @keydown.esc="closeApproveSubModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <button
                    type="button"
                    aria-label="Tutup modal tinjau pengajuan langganan"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/60 transition-opacity cursor-default"
                    @click="closeApproveSubModal"
                ></button>

                <div class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 max-h-[92dvh] flex flex-col overflow-hidden my-auto">
                    <!-- Header -->
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-200 bg-slate-50/90 flex items-start justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="p-2 rounded-xl bg-emerald-100 text-emerald-800 shrink-0">
                                <CheckCircle2 class="h-5 w-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 id="approve-sub-title" class="text-sm font-bold text-slate-900 leading-tight">
                                    Tinjau Pengajuan Langganan
                                </h3>
                                <p class="text-xs text-slate-600 truncate mt-0.5">
                                    {{ userToApproveSub.nama }} ({{ userToApproveSub.email }})
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeApproveSubModal"
                            :disabled="isApprovingSub || isRejectingSub"
                            aria-label="Tutup modal tinjau pengajuan"
                            class="h-8 w-8 flex items-center justify-center rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 cursor-pointer shrink-0 disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="p-4 sm:p-5 space-y-4 flex-1 min-h-0 overflow-y-auto text-xs">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                            <div v-if="userToApproveSub.pengajuan_detail?.is_renewal" class="mb-2 px-2.5 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-[11px] text-blue-900 font-semibold">
                                Pengajuan Perpanjangan Paket Aktif (Paket saat ini: <span class="uppercase">{{ userToApproveSub.pengajuan_detail.active_paket }}</span> &rarr; Berakhir saat ini: {{ userToApproveSub.tgl_berakhir_langganan || '-' }})
                            </div>
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-600">Paket Diajukan:</span>
                                <span class="font-bold text-slate-900 capitalize">
                                    {{ userToApproveSub.paket_langganan }} ({{ formatSiklusLangganan(userToApproveSub.siklus_langganan) }})
                                </span>
                            </div>
                            <div v-if="userToApproveSub.pengajuan_detail?.estimasi_berakhir_at" class="flex justify-between gap-2">
                                <span class="text-slate-600">Masa Berlaku Baru:</span>
                                <span class="font-bold text-emerald-700">{{ userToApproveSub.pengajuan_detail.estimasi_berakhir_at }}</span>
                            </div>
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-600">Nominal:</span>
                                <span class="font-bold text-blue-700 tabular-nums">{{ formatRp(userToApproveSub.nominal_langganan) }}</span>
                            </div>
                            <div v-if="userToApproveSub.pengajuan_langganan_at" class="flex justify-between gap-2">
                                <span class="text-slate-600">Waktu Pengajuan:</span>
                                <span class="font-semibold text-slate-800">{{ userToApproveSub.pengajuan_langganan_at }}</span>
                            </div>
                            <div v-if="userToApproveSub.catatan_pembayaran" class="pt-1.5 border-t border-slate-200 text-slate-700">
                                <span class="block text-[10.5px] font-bold text-slate-600">Keterangan / Catatan:</span>
                                <p class="mt-0.5">{{ userToApproveSub.catatan_pembayaran }}</p>
                            </div>
                        </div>

                        <div v-if="userToApproveSub.bukti_pembayaran_url" class="space-y-1.5">
                            <span class="block text-xs font-bold text-slate-800">Foto Bukti Transfer:</span>
                            <button
                                type="button"
                                @click="openProofPreview(userToApproveSub.bukti_pembayaran_url, userToApproveSub)"
                                class="block w-full rounded-xl overflow-hidden border border-slate-200 hover:border-blue-400 transition-colors bg-slate-50 cursor-pointer"
                            >
                                <img
                                    :src="userToApproveSub.bukti_pembayaran_url"
                                    alt="Bukti Transfer Pengguna"
                                    width="400"
                                    height="224"
                                    class="w-full max-h-56 object-contain mx-auto"
                                />
                            </button>
                        </div>

                        <div
                            v-if="userToApproveSub.paket_langganan === 'free' && userToApproveSub.has_used_trial"
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 font-semibold flex items-start gap-2"
                        >
                            <AlertCircle class="w-4 h-4 text-rose-700 shrink-0 mt-0.5" />
                            <span>
                                Akun ini sudah pernah mengaktifkan Free Trial 3 Hari sebelumnya dan tidak dapat disetujui ulang untuk paket Free. Anda dapat menolak pengajuan ini agar pengguna memilih paket berbayar.
                            </span>
                        </div>

                        <!-- Opsi Role Setelah Disetujui -->
                        <div
                            v-if="!(userToApproveSub.paket_langganan === 'free' && userToApproveSub.has_used_trial)"
                            class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5"
                        >
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="font-bold text-slate-900">Tentukan Role Akun Setelah Disetujui</span>
                                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-semibold text-slate-600">
                                    {{
                                        userToApproveSub.role && userToApproveSub.role !== 'guest'
                                            ? `Role sebelumnya: ${formatRole(userToApproveSub.role)}`
                                            : 'Default: Member'
                                    }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" role="radiogroup" aria-label="Role Akun Setelah Disetujui">
                                <button
                                    v-for="opt in [
                                        {
                                            value: 'member',
                                            label: 'Member',
                                            desc: 'Akses operasional unit sesuai jabatan & hak akses.',
                                        },
                                        {
                                            value: 'administrator',
                                            label: 'Administrator',
                                            desc: 'Pengelola & penanggung jawab utama Unit SPPG.',
                                        },
                                    ]"
                                    :key="opt.value"
                                    type="button"
                                    role="radio"
                                    :aria-checked="approveRoleInput === opt.value"
                                    @click="approveRoleInput = opt.value"
                                    :class="[
                                        'p-2.5 rounded-xl border text-left transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-blue-600',
                                        approveRoleInput === opt.value
                                            ? 'bg-blue-50 border-blue-600 text-slate-900 ring-1 ring-blue-600'
                                            : 'bg-white border-slate-200 hover:border-slate-300 text-slate-700',
                                    ]"
                                >
                                    <div class="flex items-center justify-between gap-1.5">
                                        <span class="font-bold text-xs">{{ opt.label }}</span>
                                        <Check
                                            v-if="approveRoleInput === opt.value"
                                            class="w-3.5 h-3.5 text-blue-600 shrink-0"
                                        />
                                    </div>
                                    <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                        {{ opt.desc }}
                                    </p>
                                </button>
                            </div>
                        </div>

                        <!-- Form Alasan Penolakan -->
                        <div v-if="showRejectForm" class="p-3.5 rounded-xl bg-rose-50/70 border border-rose-200 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <label for="reject-sub-reason" class="font-bold text-rose-900">
                                    Alasan Penolakan (Ditampilkan ke Pengguna)
                                </label>
                                <button
                                    v-if="!(userToApproveSub.paket_langganan === 'free' && userToApproveSub.has_used_trial)"
                                    type="button"
                                    @click="showRejectForm = false"
                                    class="text-[11px] font-semibold text-slate-600 hover:text-slate-900 cursor-pointer"
                                >
                                    Tutup
                                </button>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="preset in [
                                        'Akun sudah pernah memakai Free Trial 3 Hari.',
                                        'Bukti transfer tidak valid atau buram.',
                                        'Nominal transfer belum sesuai invoice.',
                                    ]"
                                    :key="preset"
                                    type="button"
                                    @click="rejectReasonInput = preset"
                                    class="px-2 py-1 rounded-md bg-white border border-rose-200 hover:border-rose-400 text-[10.5px] font-semibold text-rose-900 cursor-pointer"
                                >
                                    {{ preset }}
                                </button>
                            </div>
                            <textarea
                                id="reject-sub-reason"
                                v-model="rejectReasonInput"
                                rows="2"
                                maxlength="500"
                                placeholder="Tulis catatan penolakan untuk pengguna (opsional)..."
                                class="w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-rose-600 focus-visible:outline-2 focus-visible:outline-rose-600"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 shrink-0">
                        <button
                            type="button"
                            @click="closeApproveSubModal"
                            :disabled="isApprovingSub || isRejectingSub"
                            class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer text-center"
                        >
                            Batal
                        </button>

                        <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2">
                            <button
                                v-if="!showRejectForm"
                                type="button"
                                @click="showRejectForm = true"
                                :disabled="isApprovingSub || isRejectingSub"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 text-rose-800 text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <XCircle class="w-3.5 h-3.5 shrink-0" />
                                <span>Tolak Pengajuan</span>
                            </button>
                            <button
                                v-else
                                type="button"
                                @click="submitRejectSub"
                                :disabled="isRejectingSub || isApprovingSub"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-rose-700 hover:bg-rose-800 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <XCircle class="w-3.5 h-3.5 shrink-0" />
                                <span>{{ isRejectingSub ? 'Menolak...' : 'Konfirmasi Tolak' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="submitApproveSub"
                                :disabled="isApprovingSub || isRejectingSub || (userToApproveSub.paket_langganan === 'free' && userToApproveSub.has_used_trial)"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <Check class="w-3.5 h-3.5 shrink-0" />
                                <span>{{ isApprovingSub ? 'Menyetujui...' : 'Setujui & Aktifkan' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
        <!-- ─── MODAL PREVIEW BUKTI TRANSFER ───────────────────────────── -->
        <Teleport to="body">
            <div
                v-if="proofPreview.open"
                class="fixed inset-0 z-[999999] bg-slate-950/75 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Preview Bukti Transfer"
                @click.self="closeProofPreview"
            >
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col max-h-[90dvh]">
                    <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50 shrink-0">
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-slate-900 truncate">
                                Bukti Transfer — {{ proofPreview.title }}
                            </h3>
                        </div>
                        <button
                            type="button"
                            @click="closeProofPreview"
                            aria-label="Tutup preview bukti transfer"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-200/70 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                    <div class="p-4 bg-slate-100/70 overflow-auto flex items-center justify-center flex-1 min-h-0">
                        <img
                            :src="proofPreview.url"
                            alt="Bukti Transfer"
                            class="max-w-full max-h-[70dvh] object-contain rounded-lg shadow-xs bg-white"
                        />
                    </div>
                    <div class="px-4 py-3 border-t border-slate-100 bg-white flex justify-end shrink-0">
                        <button
                            type="button"
                            @click="closeProofPreview"
                            class="px-4 py-2 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
