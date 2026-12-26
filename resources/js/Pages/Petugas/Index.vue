<script setup>
import { ref, computed, watch } from "vue";
import { Deferred, Head, useForm, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useToast } from "@/Services/toast";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import MasterEffectiveDateBox from "@/Components/MasterEffectiveDateBox.vue";
import MasterHistoryTimelineModal from "@/Components/MasterHistoryTimelineModal.vue";
import MasterAsOfDateBar from "@/Components/MasterAsOfDateBar.vue";
import DataMasterExcelModal from "@/Components/DataMasterExcelModal.vue";
import DataMasterExportDropdown from "@/Components/DataMasterExportDropdown.vue";
import { exportPetugasPdf } from "@/Services/exportDataMasterPdfHelper";
import {
    UserCheck,
    Users,
    Plus,
    Pencil,
    Trash2,
    Search,
    Phone,
    Mail,
    Clock,
    DollarSign,
    Shield,
    X,
    Check,
    AlertCircle,
    CheckCircle2,
    Eye,
    Briefcase,
    BadgePercent,
    AlertTriangle,
    RefreshCw,
    MapPin,
    Calendar,
    CreditCard,
    Copy,
    Lock,
    History,
    MoreVertical,
    UserPlus,
    Send,
    Download,
    Upload,
} from "lucide-vue-next";

// ─── Props ────────────────────────────────────────────────────────────────────
const props = defineProps({
    petugas: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    daftarJabatan: { type: Array, default: () => [] },
    historyDates: { type: Object, default: () => ({}) },
    unitSppg: { type: Object, default: null },
    asOfDate: { type: String, default: null },
});

function todayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function handleAsOfDateChange(tgl) {
    router.get(
        route("petugas.index"),
        tgl ? { tanggal: tgl } : {},
        { preserveState: true, preserveScroll: true }
    );
}

const historyModalTarget = ref(null);
function openHistoryModal(p) {
    historyModalTarget.value = p;
}

const openActionPetugasId = ref(null);
const activeActionPetugas = ref(null);
const actionDropdownPos = ref({ top: 0, right: 0 });

function toggleRowActionMenu(p, event) {
    if (openActionPetugasId.value === p.id) {
        closeRowActionMenu();
        return;
    }
    openActionPetugasId.value = p.id;
    activeActionPetugas.value = p;
    if (event?.currentTarget) {
        const rect = event.currentTarget.getBoundingClientRect();
        const estimatedHeight = 255;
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
    openActionPetugasId.value = null;
    activeActionPetugas.value = null;
}

const page = usePage();

// ─── Preset Jam Kerja per Divisi (Mendukung Normal 1 Rentang & Kustom Multi-Shift) ──
const presetJamDivisi = {
    "Kepala SPPG": { type: "normal", mulai: "07:00", selesai: "16:00" },
    "Pengawas Gizi": { type: "normal", mulai: "03:00", selesai: "12:00" },
    "Pengawas Keuangan": { type: "normal", mulai: "07:00", selesai: "16:00" },
    "PLOG": { type: "normal", mulai: "03:00", selesai: "12:00" },
    "PLOK": { type: "normal", mulai: "07:00", selesai: "16:00" },
    "Koordinator Lapangan": {
        type: "kustom",
        shifts: [
            { mulai: "06:00", selesai: "15:00" },
            { mulai: "17:00", selesai: "19:00" },
            { mulai: "02:00", selesai: "03:00" },
        ],
    },
    "Kepala Lapangan": {
        type: "kustom",
        shifts: [
            { mulai: "06:00", selesai: "15:00" },
            { mulai: "17:00", selesai: "19:00" },
            { mulai: "02:00", selesai: "03:00" },
        ],
    },
    "Chef": {
        type: "kustom",
        shifts: [
            { mulai: "01:00", selesai: "11:00" },
            { mulai: "17:00", selesai: "19:00" },
        ],
    },
    "Kepala Juru Masak (Chef)": {
        type: "kustom",
        shifts: [
            { mulai: "01:00", selesai: "11:00" },
            { mulai: "17:00", selesai: "19:00" },
        ],
    },
    "Pengolahan (Koordinator)": { type: "normal", mulai: "01:00", selesai: "09:00" },
    "Pengolahan": { type: "normal", mulai: "01:00", selesai: "09:00" },
    "Juru Masak": { type: "normal", mulai: "01:00", selesai: "09:00" },
    "Persiapan (Koordinator)": { type: "normal", mulai: "19:00", selesai: "03:00" },
    "Persiapan": { type: "normal", mulai: "19:00", selesai: "03:00" },
    "Pemorsian (Koordinator)": { type: "normal", mulai: "04:00", selesai: "12:00" },
    "Pemorsian": { type: "normal", mulai: "04:00", selesai: "12:00" },
    "Pengemudi (Koordinator)": { type: "normal", mulai: "06:00", selesai: "14:00" },
    "Pengemudi": { type: "normal", mulai: "06:00", selesai: "14:00" },
    "Distribusi": { type: "normal", mulai: "06:00", selesai: "14:00" },
    "Cuci Ompreng (Koordinator)": { type: "normal", mulai: "12:00", selesai: "20:00" },
    "Cuci Ompreng": { type: "normal", mulai: "12:00", selesai: "20:00" },
    "Cuci Ompreng (a.k.a Admin)": { type: "normal", mulai: "12:00", selesai: "20:00" },
    "Admin": { type: "normal", mulai: "07:00", selesai: "16:00" },
    "Kebersihan": {
        type: "kustom",
        shifts: [
            { mulai: "05:00", selesai: "13:00" },
            { mulai: "13:00", selesai: "21:00" },
        ],
    },
    "Petugas Kebersihan": {
        type: "kustom",
        shifts: [
            { mulai: "05:00", selesai: "13:00" },
            { mulai: "13:00", selesai: "21:00" },
        ],
    },
    "Keamanan": {
        type: "kustom",
        shifts: [
            { mulai: "06:00", selesai: "18:00" },
            { mulai: "18:00", selesai: "06:00" },
        ],
    },
    "Petugas Keamanan": {
        type: "kustom",
        shifts: [
            { mulai: "06:00", selesai: "18:00" },
            { mulai: "18:00", selesai: "06:00" },
        ],
    },
};

// Preset Jabatan Options Dropdown (14 Jabatan Kanonik SIPEGE)
const listOpsiJabatan = [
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

// Helper Parser Multi-Jabatan
function parseJabatanList(str) {
    if (!str) return [];
    const normalized = str
        .replace(/\(a\.k\.a\.?\s*([^)]+)\)/gi, ", $1")
        .replace(/\ba\.k\.a\.?\s+/gi, ", ")
        .replace(/\((Koordinator[^)]*)\)/gi, ", $1")
        .replace(/\bKoordinator\s*[12]\b/gi, "Koordinator");
    const parts = normalized.split(/[,&/]/);
    return parts
        .map((s) => s.trim().replace(/^[\s()]+|[\s()]+$/g, ""))
        .filter(Boolean);
}

// Helper Filter Multi-Jabatan
function matchJabatan(petugasJabatan, filterVal) {
    if (!filterVal || filterVal === "all") return true;
    const list = parseJabatanList(petugasJabatan);
    return (
        list.some((j) => j.toLowerCase() === filterVal.toLowerCase()) ||
        (petugasJabatan || "").toLowerCase().includes(filterVal.toLowerCase())
    );
}

// Preset Bank Options Dropdown
// Preset Bank Options Dropdown (Langsung nama bank tanpa kata 'Bank')
const listOpsiBank = [
    "BNI",
    "BRI",
    "BCA",
    "Mandiri",
    "BSI",
    "BTN",
    "BPD Bali",
    "CIMB Niaga",
    "Danamon",
    "Permata",
    "Lainnya",
];

// State pilihan bank & bank kustom jika memilih 'Lainnya'
const selectedBankOption = ref("");
const customBankName = ref("");

function onSelectBankOptionChange() {
    if (selectedBankOption.value === "Lainnya") {
        form.jenis_bank = customBankName.value.trim();
        if (!form.jenis_bank) {
            clientErrors.value.jenis_bank = "Nama bank lainnya wajib diketik.";
        } else {
            delete clientErrors.value.jenis_bank;
        }
    } else {
        form.jenis_bank = selectedBankOption.value;
        customBankName.value = "";
        if (!form.jenis_bank) {
            clientErrors.value.jenis_bank = "Jenis bank payroll wajib dipilih.";
        } else {
            delete clientErrors.value.jenis_bank;
        }
    }
}

function onCustomBankInput(e) {
    customBankName.value = e.target.value;
    form.jenis_bank = customBankName.value.trim();
    if (!form.jenis_bank) {
        clientErrors.value.jenis_bank = "Nama bank lainnya wajib diketik.";
    } else {
        delete clientErrors.value.jenis_bank;
    }
}

// Helper Badge Divisi
function getJabatanBadgeClass(jabatan) {
    if (!jabatan) return "bg-slate-100 text-slate-700 border-slate-200";
    const j = jabatan.toLowerCase();
    if (j.includes("kepala sppg")) return "bg-emerald-50 text-emerald-700 border-emerald-200 font-semibold";
    if (j.includes("pengawas gizi") || j.includes("pengawas keuangan") || j.includes("plog") || j.includes("plok")) return "bg-teal-50 text-teal-700 border-teal-200 font-semibold";
    if (j.includes("lapangan")) return "bg-blue-50 text-blue-700 border-blue-200";
    if (j === "koordinator" || j.startsWith("koordinator ")) return "bg-sky-100 text-sky-800 border-sky-300 font-semibold";
    if (j.includes("chef")) return "bg-amber-50 text-amber-700 border-amber-200";
    if (j.includes("pengolahan") || j.includes("masak")) return "bg-orange-50 text-orange-700 border-orange-200";
    if (j.includes("persiapan")) return "bg-yellow-50 text-yellow-800 border-yellow-200";
    if (j.includes("pemorsian")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("pengemudi") || j.includes("distribusi")) return "bg-cyan-50 text-cyan-800 border-cyan-200";
    if (j.includes("cuci")) return "bg-teal-50 text-teal-700 border-teal-200";
    if (j.includes("admin")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("kebersihan")) return "bg-purple-50 text-purple-700 border-purple-200";
    if (j.includes("keamanan")) return "bg-rose-50 text-rose-700 border-rose-200";
    return "bg-slate-50 text-slate-700 border-slate-200";
}

// ─── Formatters ───────────────────────────────────────────────────────────────
function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return "Rp 0";
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val);
}

function formatRibuan(num) {
    if (num === null || num === undefined || isNaN(num) || num === "") return "0";
    return new Intl.NumberFormat("id-ID").format(num);
}

function formatDateIndo(dateStr) {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
    } catch {
        return dateStr;
    }
}

// ─── Filter & Search State ───────────────────────────────────────────────────
const searchQuery = ref("");
const selectedJabatanFilter = ref("all");
const selectedJkFilter = ref("all");
const selectedStatusFilter = ref("all"); // hanya all, Aktif, Nonaktif

const filteredPetugas = computed(() => {
    const list = props.petugas.filter((p) => {
        // Search text
        if (searchQuery.value.trim()) {
            const q = searchQuery.value.toLowerCase().trim();
            const matchNama = (p.nama || "").toLowerCase().includes(q);
            const matchNik = (p.nik || "").toLowerCase().includes(q);
            const matchTelp = (p.no_telp || "").toLowerCase().includes(q);
            const matchEmail = (p.email || "").toLowerCase().includes(q);
            const matchAlamat = (p.alamat || "").toLowerCase().includes(q);
            const matchJabatan = (p.jabatan || "").toLowerCase().includes(q);
            const matchBank = (p.jenis_bank || "").toLowerCase().includes(q);
            const matchRek = (p.nomor_rekening || "").toLowerCase().includes(q);
            if (!matchNama && !matchNik && !matchTelp && !matchEmail && !matchAlamat && !matchJabatan && !matchBank && !matchRek) {
                return false;
            }
        }

        // Filter Jabatan (Mendukung Multi-Jabatan)
        if (selectedJabatanFilter.value !== "all") {
            if (!matchJabatan(p.jabatan, selectedJabatanFilter.value)) {
                return false;
            }
        }

        // Filter Jenis Kelamin
        if (selectedJkFilter.value !== "all") {
            if (p.jenis_kelamin !== selectedJkFilter.value) {
                return false;
            }
        }

        // Filter Status (Hanya Aktif / Nonaktif)
        if (selectedStatusFilter.value !== "all") {
            if (p.status !== selectedStatusFilter.value) {
                return false;
            }
        }

        return true;
    });

    // Otomatis posisikan status Nonaktif di urutan paling bawah
    return list.slice().sort((a, b) => {
        const aNon = a.status === "Nonaktif" ? 1 : 0;
        const bNon = b.status === "Nonaktif" ? 1 : 0;
        if (aNon !== bNon) {
            return aNon - bNon;
        }
        return (a.urutan ?? 0) - (b.urutan ?? 0) || (a.id ?? 0) - (b.id ?? 0);
    });
});

function resetFilter() {
    searchQuery.value = "";
    selectedJabatanFilter.value = "all";
    selectedJkFilter.value = "all";
    selectedStatusFilter.value = "all";
}

const hasActiveFilter = computed(() =>
    Boolean(
        searchQuery.value.trim() ||
            selectedJabatanFilter.value !== "all" ||
            selectedJkFilter.value !== "all" ||
            selectedStatusFilter.value !== "all",
    ),
);

function isPimpinanPengawasPetugas(p) {
    if (!p || !p.jabatan) return false;
    const roles = parseJabatanList(p.jabatan);
    const checkRole = (roleName) => {
        const j = roleName.toLowerCase();
        return (
            j.includes("kepala sppg") ||
            j.includes("pengawas gizi") ||
            j.includes("pengawas keuangan")
        );
    };
    return roles.length > 0
        ? roles.some(checkRole)
        : checkRole(String(p.jabatan));
}

const aktifPetugas = computed(() =>
    filteredPetugas.value.filter((p) => p.status !== "Nonaktif"),
);

const pimpinanPengawasPetugas = computed(() =>
    aktifPetugas.value.filter((p) => isPimpinanPengawasPetugas(p)),
);

const relawanPetugas = computed(() =>
    aktifPetugas.value.filter((p) => !isPimpinanPengawasPetugas(p)),
);

const nonaktifPetugas = computed(() =>
    filteredPetugas.value.filter((p) => p.status === "Nonaktif"),
);

const petugasTableSections = computed(() => {
    const activeSections = [
        {
            key: "pimpinan",
            title: "Kepala SPPG & Pengawas",
            subtitle: "Kepala SPPG, Pengawas Gizi, dan Pengawas Keuangan berstatus aktif",
            badgeClass: "bg-blue-50 text-blue-700 border-blue-200",
            emptyMessage: "Belum ada data Kepala SPPG atau Pengawas aktif.",
            isNonaktifSection: false,
            rows: pimpinanPengawasPetugas.value,
        },
        {
            key: "relawan",
            title: "Relawan SPPG",
            subtitle: "Personil operasional dan pelaksana lapangan SPPG berstatus aktif",
            badgeClass: "bg-blue-50 text-blue-700 border-blue-200",
            emptyMessage: "Belum ada data relawan SPPG aktif.",
            isNonaktifSection: false,
            rows: relawanPetugas.value,
        },
    ];

    const nonaktifSection = {
        key: "nonaktif",
        title: "Petugas Nonaktif",
        subtitle: "Personil yang sudah dinonaktifkan atau tidak lagi bertugas aktif pada unit ini",
        badgeClass: "bg-slate-100 text-slate-700 border-slate-200",
        emptyMessage: "Tidak ada data petugas nonaktif.",
        isNonaktifSection: true,
        rows: nonaktifPetugas.value,
    };

    const rawSections =
        selectedStatusFilter.value === "Nonaktif"
            ? [nonaktifSection]
            : nonaktifPetugas.value.length > 0 && selectedStatusFilter.value !== "Aktif"
            ? [...activeSections, nonaktifSection]
            : activeSections;

    const sections = rawSections.map((section) => {
        const aktifCount = section.rows.filter((p) => p.status !== "Nonaktif").length;
        const totalCount = section.rows.length;
        return {
            ...section,
            aktifCount,
            nonaktifCount: totalCount - aktifCount,
            totalCount,
        };
    });

    if (hasActiveFilter.value && filteredPetugas.value.length > 0) {
        return sections.filter((section) => section.rows.length > 0);
    }

    return sections;
});

// ─── Modal State: Form (Tambah/Edit) ──────────────────────────────────────────
const isFormModalOpen = ref(false);
const isEditing = ref(false);
const currentPetugasId = ref(null);
const isOriginalKepalaSppg = ref(false);

function isKepalaSppgPetugas(p) {
    if (!p || !p.jabatan) return false;
    return p.jabatan.toLowerCase().includes("kepala sppg");
}

// Input rupiah display (dengan titik pemisah ribuan)
const displayGajiBgn = ref("");
const displayBonusMitra = ref("");
const displayBpjsTk = ref("");

// State validasi lokal real-time
const clientErrors = ref({});
const selectedJabatans = ref([]);

const form = useForm({
    nama: "",
    nik: "",
    jenis_kelamin: "",
    tempat_lahir: "",
    tanggal_lahir: "",
    alamat: "",
    no_telp: "",
    email: "",
    jabatan: "",
    jenis_bank: "",
    nomor_rekening: "",
    jam_kerja: "",
    gaji_harian_bgn: null,
    bonus_harian_mitra: null,
    iuran_bpjs_tk: null,
    status: "", // hanya Aktif atau Nonaktif
    keterangan: "",
    history_mode: "versioned",
    berlaku_mulai: todayIso(),
    alasan_perubahan: "",
});

// ─── State Jam Kerja (Hanya 2 Pilihan: Normal & Kustom) ──────────────────────
const tipeJamKerja = ref("normal"); // 'normal' | 'kustom'

// Normal (1 Rentang Jadwal berformat waktu)
const jamMulai = ref("");
const jamSelesai = ref("");

// Kustom (Multi-Shift Dinamis berformat waktu)
const customShifts = ref([
    { mulai: "", selesai: "" },
]);

// Helper jam berformat titik (05.00) sesuai data excel / database
function toDotTime(str) {
    if (!str) return "";
    return str.replace(":", ".");
}

// Update string form.jam_kerja otomatis
function syncJamKerja() {
    if (tipeJamKerja.value === "kustom") {
        const valid = (customShifts.value || []).filter((s) => s.mulai && s.selesai);
        if (valid.length > 0) {
            form.jam_kerja = valid
                .map((s) => `${toDotTime(s.mulai)} - ${toDotTime(s.selesai)}`)
                .join(" & ");
        } else {
            form.jam_kerja = "";
        }
    } else {
        if (jamMulai.value && jamSelesai.value) {
            form.jam_kerja = `${toDotTime(jamMulai.value)} - ${toDotTime(jamSelesai.value)}`;
        } else {
            form.jam_kerja = "";
        }
    }

    if (form.jam_kerja && clientErrors.value.jam_kerja) {
        delete clientErrors.value.jam_kerja;
    }
}

function addCustomShift() {
    customShifts.value.push({ mulai: "08:00", selesai: "16:00" });
    syncJamKerja();
}

function removeCustomShift(idx) {
    if (customShifts.value.length > 1) {
        customShifts.value.splice(idx, 1);
        syncJamKerja();
    }
}

function switchTipeJamKerja(tipe) {
    tipeJamKerja.value = tipe;
    if (tipe === "kustom") {
        if (!customShifts.value || customShifts.value.length === 0) {
            customShifts.value = [
                { mulai: jamMulai.value || "07:00", selesai: jamSelesai.value || "16:00" },
                { mulai: "17:00", selesai: "19:00" },
            ];
        }
    }
    syncJamKerja();
}

// Helper ekstraksi waktu HH:mm atau HH.mm
function parseTimes(str, cb) {
    if (!str) return;
    const matches = str.match(/\b([01]?\d|2[0-3])[:.]([0-5]\d)\b/g);
    if (matches && matches.length >= 2) {
        cb(
            matches[0].replace(".", ":").padStart(5, "0"),
            matches[1].replace(".", ":").padStart(5, "0")
        );
    }
}

// Parsing string jam kerja ke input form (Normal vs Kustom)
function parseJamKerjaToInputs(str) {
    if (!str || str.toLowerCase().includes("menyesuaikan")) {
        tipeJamKerja.value = "normal";
        jamMulai.value = "07:00";
        jamSelesai.value = "16:00";
        customShifts.value = [
            { mulai: "07:00", selesai: "16:00" },
            { mulai: "17:00", selesai: "19:00" },
        ];
        return;
    }

    // Cek apakah multi-shift (mengandung '&' atau '/')
    if (str.includes("&") || str.includes("/") || str.toLowerCase().includes("shift")) {
        tipeJamKerja.value = "kustom";
        const delimiter = str.includes("&") ? "&" : (str.includes("/") ? "/" : "&");
        const parts = str.split(delimiter).map((p) => p.trim()).filter(Boolean);
        const parsedShifts = [];

        parts.forEach((part) => {
            const matches = part.match(/\b([01]?\d|2[0-3])[:.]([0-5]\d)\b/g);
            if (matches && matches.length >= 2) {
                parsedShifts.push({
                    mulai: matches[0].replace(".", ":").padStart(5, "0"),
                    selesai: matches[1].replace(".", ":").padStart(5, "0"),
                });
            }
        });

        if (parsedShifts.length > 0) {
            customShifts.value = parsedShifts;
        } else {
            customShifts.value = [
                { mulai: "07:00", selesai: "16:00" },
                { mulai: "17:00", selesai: "19:00" },
            ];
        }
    } else {
        // Mode Normal (1 rentang)
        tipeJamKerja.value = "normal";
        const matches = str.match(/\b([01]?\d|2[0-3])[:.]([0-5]\d)\b/g);
        if (matches && matches.length >= 2) {
            jamMulai.value = matches[0].replace(".", ":").padStart(5, "0");
            jamSelesai.value = matches[1].replace(".", ":").padStart(5, "0");
        } else {
            jamMulai.value = "07:00";
            jamSelesai.value = "16:00";
        }
        customShifts.value = [
            { mulai: jamMulai.value, selesai: jamSelesai.value },
            { mulai: "17:00", selesai: "19:00" },
        ];
    }
}

// ─── Multi-Jabatan Handlers ──────────────────────────────────────────────────
function syncSelectedJabatans() {
    form.jabatan = selectedJabatans.value.join(", ");
    if (selectedJabatans.value.length > 0) {
        delete clientErrors.value.jabatan;
        delete form.errors.jabatan;
    }

    // Auto preset jam kerja jika ada jabatan yang punya preset
    for (const jab of selectedJabatans.value) {
        const preset = presetJamDivisi[jab];
        if (preset) {
            if (preset.type === "kustom") {
                tipeJamKerja.value = "kustom";
                customShifts.value = JSON.parse(JSON.stringify(preset.shifts));
            } else {
                tipeJamKerja.value = "normal";
                jamMulai.value = preset.mulai;
                jamSelesai.value = preset.selesai;
            }
            syncJamKerja();
            break;
        }
    }
}

const toast = useToast();

const SINGLE_SLOT_JABATAN_RULES = [
    { key: "kepala_sppg", label: "Kepala SPPG", aliases: ["kepala sppg", "kepala_sppg"] },
    { key: "pengawas_gizi", label: "Pengawas Gizi", aliases: ["pengawas gizi", "pengawas_gizi"] },
    { key: "pengawas_keuangan", label: "Pengawas Keuangan", aliases: ["pengawas keuangan", "pengawas_keuangan"] },
];

function getSingleSlotRule(jab) {
    const lower = String(jab || "").trim().toLowerCase();
    return (
        SINGLE_SLOT_JABATAN_RULES.find((rule) =>
            rule.aliases.some((alias) => lower === alias || lower.includes(alias))
        ) || null
    );
}

function getOccupiedSingleSlotHolder(jab) {
    const rule = getSingleSlotRule(jab);
    if (!rule) return null;

    const excludeId = isEditing.value ? currentPetugasId.value : null;
    return (
        (props.petugas || []).find((p) => {
            if (excludeId && Number(p.id) === Number(excludeId)) return false;
            if ((p.status || "Aktif") !== "Aktif") return false;
            return parseJabatanList(p.jabatan).some((j) => getSingleSlotRule(j)?.key === rule.key);
        }) || null
    );
}

function isSingleSlotTakenForForm(jab) {
    if (selectedJabatans.value.includes(jab)) return false;
    return Boolean(getOccupiedSingleSlotHolder(jab));
}

function toggleJabatan(jab) {
    if (!jab) return;
    if (selectedJabatans.value.includes(jab)) {
        if (isEditing.value && isOriginalKepalaSppg.value && jab.toLowerCase().includes("kepala sppg")) {
            toast.warning("Jabatan Kepala SPPG tidak bisa dihapus karena merupakan pemilik utama.");
            return;
        }
        selectedJabatans.value = selectedJabatans.value.filter((j) => j !== jab);
    } else {
        const holder = getOccupiedSingleSlotHolder(jab);
        if (holder && (!isEditing.value || (form.status || "Aktif") === "Aktif")) {
            toast.warning(`Jabatan ${jab} sudah diisi oleh ${holder.nama}. Hanya boleh 1 orang yang mengisi jabatan ini.`);
            return;
        }
        selectedJabatans.value.push(jab);
    }
    syncSelectedJabatans();
}

function addJabatan(jab) {
    if (!jab) return;
    const holder = getOccupiedSingleSlotHolder(jab);
    if (holder && (!isEditing.value || (form.status || "Aktif") === "Aktif")) {
        toast.warning(`Jabatan ${jab} sudah diisi oleh ${holder.nama}. Hanya boleh 1 orang yang mengisi jabatan ini.`);
        return;
    }
    if (!selectedJabatans.value.includes(jab)) {
        selectedJabatans.value.push(jab);
    }
    syncSelectedJabatans();
}

function removeJabatan(jab) {
    if (isEditing.value && isOriginalKepalaSppg.value && jab.toLowerCase().includes("kepala sppg")) {
        toast.warning("Jabatan Kepala SPPG tidak bisa dihapus karena merupakan pemilik utama.");
        return;
    }
    selectedJabatans.value = selectedJabatans.value.filter((j) => j !== jab);
    syncSelectedJabatans();
}

// Handler Nomor HP (Prefix default +62 selalu aktif, input hanya menampilkan digit setelah 62, form.no_telp disimpan 628xxxxxxxx)
const inputNoTelp = ref("");

function handleNoTelpInput(e) {
    let val = e.target.value.replace(/\D/g, ""); // hanya angka
    // Jika user copy-paste nomor yang masih ada awalan 62 atau 0, bersihkan awalan tersebut
    if (val.startsWith("62")) {
        val = val.slice(2);
    } else if (val.startsWith("0")) {
        val = val.slice(1);
    }
    inputNoTelp.value = val;
    form.no_telp = val ? "62" + val : "";

    if (!val) {
        clientErrors.value.no_telp = "Nomor WhatsApp / HP wajib diisi.";
    } else if (!val.startsWith("8")) {
        clientErrors.value.no_telp = "Nomor HP Indonesia diawali angka 8 setelah +62.";
    } else if (val.length < 8 || val.length > 13) {
        clientErrors.value.no_telp = "Panjang nomor HP tidak valid (antara 8-13 digit angka setelah +62).";
    } else {
        delete clientErrors.value.no_telp;
    }
}

// Handler NIK (hanya angka & harus 16 digit)
function handleNikInput(e) {
    const val = e.target.value.replace(/\D/g, "").slice(0, 16);
    form.nik = val;
    if (val.length !== 16) {
        clientErrors.value.nik = `NIK harus tepat 16 digit angka (saat ini: ${val.length} digit).`;
    } else {
        delete clientErrors.value.nik;
    }
}

// Handler Nomor Rekening (hanya angka)
function handleNomorRekeningInput(e) {
    const val = e.target.value.replace(/\D/g, "");
    form.nomor_rekening = val;
    if (val.length < 5) {
        clientErrors.value.nomor_rekening = "Nomor rekening minimal 5 digit angka.";
    } else {
        delete clientErrors.value.nomor_rekening;
    }
}

// Handler Input Nominal Rupiah (Otomatis titik ribuan)
function handleRupiahInput(field, rawString) {
    const cleanDigits = String(rawString).replace(/\D/g, "");
    if (cleanDigits === "") {
        form[field] = null;
        if (field === "gaji_harian_bgn") displayGajiBgn.value = "";
        if (field === "bonus_harian_mitra") displayBonusMitra.value = "";
        if (field === "iuran_bpjs_tk") displayBpjsTk.value = "";
    } else {
        const intVal = parseInt(cleanDigits, 10);
        form[field] = intVal;

        const formatted = formatRibuan(intVal);
        if (field === "gaji_harian_bgn") displayGajiBgn.value = formatted;
        if (field === "bonus_harian_mitra") displayBonusMitra.value = formatted;
        if (field === "iuran_bpjs_tk") displayBpjsTk.value = formatted;
    }

    delete clientErrors.value[field];
}

// Validasi menyeluruh frontend sebelum submit
function validateForm() {
    const errors = {};

    if (!form.nama || form.nama.trim().length < 3) {
        errors.nama = "Nama lengkap sesuai KTP wajib diisi (minimal 3 karakter).";
    }

    if (!form.nik || form.nik.length !== 16) {
        errors.nik = "NIK wajib diisi tepat 16 digit angka.";
    }

    if (!form.jenis_kelamin) {
        errors.jenis_kelamin = "Jenis kelamin wajib dipilih.";
    }

    if (!form.tempat_lahir || form.tempat_lahir.trim().length === 0) {
        errors.tempat_lahir = "Tempat lahir wajib diisi.";
    }

    if (!form.tanggal_lahir) {
        errors.tanggal_lahir = "Tanggal lahir wajib diisi.";
    }

    if (!form.alamat || form.alamat.trim().length === 0) {
        errors.alamat = "Alamat lengkap sesuai KTP wajib diisi.";
    }

    if (!form.no_telp || !form.no_telp.startsWith("62") || form.no_telp.length < 10) {
        errors.no_telp = "Nomor WhatsApp / HP wajib diisi lengkap diawali angka 8.";
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!form.email || !emailRegex.test(form.email)) {
        errors.email = "Email aktif wajib diisi dengan format valid.";
    }

    if (!form.jabatan || selectedJabatans.value.length === 0) {
        errors.jabatan = "Jabatan / Divisi wajib dipilih (minimal 1 jabatan).";
    } else if (isEditing.value && isOriginalKepalaSppg.value && !selectedJabatans.value.some((j) => j.toLowerCase().includes("kepala sppg"))) {
        errors.jabatan = "Jabatan Kepala SPPG tidak boleh dihapus karena merupakan pemilik utama.";
    } else if (!isEditing.value || form.status === "Aktif") {
        const conflictedJab = selectedJabatans.value.find((j) => Boolean(getOccupiedSingleSlotHolder(j)));
        if (conflictedJab) {
            const holder = getOccupiedSingleSlotHolder(conflictedJab);
            errors.jabatan = `Jabatan ${conflictedJab} sudah diisi oleh ${holder.nama}. Hanya boleh 1 orang yang mengisi jabatan tersebut.`;
        }
    }

    if (selectedBankOption.value === "Lainnya") {
        if (!customBankName.value || !customBankName.value.trim()) {
            errors.jenis_bank = "Nama bank lainnya wajib diketik.";
        }
    } else if (!form.jenis_bank || form.jenis_bank.trim().length === 0) {
        errors.jenis_bank = "Jenis bank payroll wajib dipilih.";
    }

    if (!form.nomor_rekening || form.nomor_rekening.trim().length === 0) {
        errors.nomor_rekening = "Nomor rekening bank wajib diisi (hanya angka).";
    }

    if (tipeJamKerja.value === "normal") {
        if (!jamMulai.value || !jamSelesai.value) {
            errors.jam_kerja = "Jam mulai dan jam selesai kerja wajib diisi.";
        }
    } else if (tipeJamKerja.value === "kustom") {
        if (!customShifts.value || customShifts.value.length === 0) {
            errors.jam_kerja = "Minimal 1 rentang waktu / shift harus diisi.";
        } else {
            const hasEmpty = customShifts.value.some((s) => !s.mulai || !s.selesai);
            if (hasEmpty) {
                errors.jam_kerja = "Semua jam mulai dan jam selesai shift wajib diisi lengkap.";
            }
        }
    }

    if (form.gaji_harian_bgn === null || form.gaji_harian_bgn === undefined || form.gaji_harian_bgn === "" || isNaN(form.gaji_harian_bgn)) {
        errors.gaji_harian_bgn = "Gaji harian BGN wajib diisi (hanya angka, bisa 0).";
    }

    if (form.bonus_harian_mitra === null || form.bonus_harian_mitra === undefined || form.bonus_harian_mitra === "" || isNaN(form.bonus_harian_mitra)) {
        errors.bonus_harian_mitra = "Bonus harian wajib diisi (hanya angka, bisa 0).";
    }

    if (form.iuran_bpjs_tk === null || form.iuran_bpjs_tk === undefined || form.iuran_bpjs_tk === "" || isNaN(form.iuran_bpjs_tk)) {
        errors.iuran_bpjs_tk = "Iuran BPJS TK wajib diisi (hanya angka, bisa 0).";
    }

    if (!form.status || !["Aktif", "Nonaktif"].includes(form.status)) {
        errors.status = "Status wajib dipilih (Aktif atau Nonaktif).";
    }

    if (!form.keterangan || form.keterangan.trim().length === 0) {
        errors.keterangan = "Keterangan wajib diisi (ketik '-' jika tidak ada keterangan).";
    }

    clientErrors.value = errors;
    return Object.keys(errors).length === 0;
}

function openCreateModal() {
    isEditing.value = false;
    currentPetugasId.value = null;
    isOriginalKepalaSppg.value = false;
    clientErrors.value = {};
    form.reset();
    form.clearErrors();
    selectedJabatans.value = [];
    inputNoTelp.value = "";
    form.no_telp = "";

    form.nama = "";
    form.nik = "";
    form.jenis_kelamin = "";
    form.tempat_lahir = "";
    form.tanggal_lahir = "";
    form.alamat = "";
    form.email = "";
    form.jabatan = "";
    form.status = "";
    form.keterangan = "";
    form.history_mode = "versioned";
    form.berlaku_mulai = todayIso();
    form.alasan_perubahan = "";

    tipeJamKerja.value = "normal";
    jamMulai.value = "";
    jamSelesai.value = "";
    customShifts.value = [
        { mulai: "", selesai: "" },
    ];
    form.jam_kerja = "";

    form.gaji_harian_bgn = null;
    form.bonus_harian_mitra = null;
    form.iuran_bpjs_tk = null;

    form.jenis_bank = "";
    selectedBankOption.value = "";
    customBankName.value = "";
    form.nomor_rekening = "";
    displayGajiBgn.value = "";
    displayBonusMitra.value = "";
    displayBpjsTk.value = "";

    isFormModalOpen.value = true;
}

function openEditModal(p) {
    isEditing.value = true;
    currentPetugasId.value = p.id;
    isOriginalKepalaSppg.value = isKepalaSppgPetugas(p);
    clientErrors.value = {};
    form.clearErrors();

    let tgl = p.tanggal_lahir;
    if (tgl && tgl.includes("T")) {
        tgl = tgl.split("T")[0];
    }

    form.nama = p.nama || "";
    form.nik = p.nik || "";
    form.jenis_kelamin = p.jenis_kelamin || "";
    form.tempat_lahir = p.tempat_lahir || "";
    form.tanggal_lahir = tgl || "";
    form.alamat = p.alamat || "";
    
    // Normalisasi input nomor telp (tampilkan angka setelah 62)
    const rawNoTelp = (p.no_telp || "").replace(/\D/g, "");
    if (rawNoTelp.startsWith("62")) {
        inputNoTelp.value = rawNoTelp.slice(2);
    } else if (rawNoTelp.startsWith("0")) {
        inputNoTelp.value = rawNoTelp.slice(1);
    } else {
        inputNoTelp.value = rawNoTelp;
    }
    form.no_telp = inputNoTelp.value ? "62" + inputNoTelp.value : "";
    form.email = p.email || "";

    selectedJabatans.value = parseJabatanList(p.jabatan);
    form.jabatan = selectedJabatans.value.join(", ") || p.jabatan || "";

    const knownBanks = ["BNI", "BRI", "BCA", "Mandiri", "BSI", "BTN", "BPD Bali", "CIMB Niaga", "Danamon", "Permata"];
    const rawBank = (p.jenis_bank || "BNI").trim();
    const cleanBank = rawBank.replace(/^Bank\s+/i, "").trim();

    if (knownBanks.includes(cleanBank)) {
        selectedBankOption.value = cleanBank;
        customBankName.value = "";
        form.jenis_bank = cleanBank;
    } else if (cleanBank === "Lainnya" || cleanBank === "") {
        selectedBankOption.value = "Lainnya";
        customBankName.value = "";
        form.jenis_bank = "";
    } else {
        selectedBankOption.value = "Lainnya";
        customBankName.value = cleanBank;
        form.jenis_bank = cleanBank;
    }
    form.nomor_rekening = p.nomor_rekening || "";
    form.jam_kerja = p.jam_kerja || "";
    form.gaji_harian_bgn = p.gaji_harian_bgn ?? null;
    form.bonus_harian_mitra = p.bonus_harian_mitra ?? null;
    form.iuran_bpjs_tk = p.iuran_bpjs_tk ?? null;
    form.status = p.status === "Nonaktif" ? "Nonaktif" : (p.status === "Aktif" ? "Aktif" : "");
    form.keterangan = p.keterangan || "";
    form.history_mode = "versioned";
    form.berlaku_mulai = todayIso();
    form.alasan_perubahan = "";

    // parsing jam kerja
    parseJamKerjaToInputs(p.jam_kerja);
    syncJamKerja();

    // formatting display rupiah
    displayGajiBgn.value = form.gaji_harian_bgn !== null ? formatRibuan(form.gaji_harian_bgn) : "";
    displayBonusMitra.value = form.bonus_harian_mitra !== null ? formatRibuan(form.bonus_harian_mitra) : "";
    displayBpjsTk.value = form.iuran_bpjs_tk !== null ? formatRibuan(form.iuran_bpjs_tk) : "";

    isFormModalOpen.value = true;
}

function closeFormModal() {
    isFormModalOpen.value = false;
    form.reset();
    form.clearErrors();
    clientErrors.value = {};
    selectedJabatans.value = [];
    inputNoTelp.value = "";
}

function submitForm() {
    syncJamKerja();
    if (!validateForm()) {
        return;
    }

    if (isEditing.value) {
        form.put(route("petugas.update", currentPetugasId.value), {
            preserveScroll: true,
            onSuccess: () => {
                closeFormModal();
            },
        });
    } else {
        form.post(route("petugas.store"), {
            preserveScroll: true,
            onSuccess: () => {
                closeFormModal();
            },
        });
    }
}

// ─── Modal State: Detail Profil Petugas ───────────────────────────────────────
const isDetailModalOpen = ref(false);
const detailPetugas = ref(null);

function openDetailModal(p) {
    detailPetugas.value = p;
    isDetailModalOpen.value = true;
}

function closeDetailModal() {
    isDetailModalOpen.value = false;
    detailPetugas.value = null;
}

// Salin nomor rekening ke clipboard
const copiedRekening = ref(false);
function copyRekening(text) {
    if (!text) return;
    navigator.clipboard.writeText(text);
    copiedRekening.value = true;
    setTimeout(() => {
        copiedRekening.value = false;
    }, 2000);
}

// ─── Modal State: Konfirmasi Hapus ────────────────────────────────────────────
const isDeleteModalOpen = ref(false);
const deletePetugas = ref(null);
const isDeleting = ref(false);

function confirmDelete(p) {
    if (isKepalaSppgPetugas(p)) {
        toast.warning("Petugas dengan jabatan Kepala SPPG tidak dapat dihapus karena merupakan pemilik utama.");
        return;
    }
    deletePetugas.value = p;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal() {
    isDeleteModalOpen.value = false;
    deletePetugas.value = null;
}

function executeDelete() {
    if (!deletePetugas.value) return;
    isDeleting.value = true;
    router.delete(route("petugas.destroy", deletePetugas.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            closeDeleteModal();
        },
    });
}

// ─── Modal Buat Akun Login Petugas (Pengawas, Admin, & Koordinator) ──
const isAccountModalOpen = ref(false);
const isImportExcelOpen = ref(false);
const accountTargetPetugas = ref(null);
const isResendingId = ref(null);

const petugasPage = usePage();
const isSuperAdminUser = computed(() => Boolean(petugasPage.props.auth?.isSuperAdmin));
const canCreateAccount = computed(() =>
    isSuperAdminUser.value || Boolean(petugasPage.props.auth?.permissions?.data_master?.actions?.create_account)
);
const canExportExcel = computed(() =>
    isSuperAdminUser.value || Boolean(petugasPage.props.auth?.permissions?.data_master?.actions?.export ?? true)
);
const canImportExcel = computed(() =>
    isSuperAdminUser.value || Boolean(petugasPage.props.auth?.permissions?.data_master?.actions?.import ?? true)
);
const exportPetugasUrl = computed(() =>
    route("petugas.export-excel", props.asOfDate ? { tanggal: props.asOfDate } : {})
);
const isExportingPdf = ref(false);
async function handleExportPetugasPdf() {
    if (isExportingPdf.value) return;
    isExportingPdf.value = true;
    try {
        await exportPetugasPdf(props.petugas, props.unitSppg, props.asOfDate);
    } finally {
        isExportingPdf.value = false;
    }
}

const accountForm = useForm({
    expiry_hours: 72,
});

function isEligibleStaffAccount(p) {
    if (!p) return false;
    if (typeof p.is_account_eligible_role === "boolean") {
        return p.is_account_eligible_role;
    }
    return parseJabatanList(p.jabatan).length > 0;
}

function openCreateAccountModal(p) {
    if (!p || !isEligibleStaffAccount(p)) {
        toast.warning("Lengkapi jabatan petugas terlebih dahulu untuk membuat akun login.");
        return;
    }
    if ((p.status || "Aktif") !== "Aktif") {
        toast.warning("Hanya petugas berstatus Aktif yang dapat dibuatkan akun login.");
        return;
    }
    accountTargetPetugas.value = p;
    accountForm.expiry_hours = 72;
    accountForm.clearErrors();
    isAccountModalOpen.value = true;
}

function closeCreateAccountModal() {
    isAccountModalOpen.value = false;
    accountTargetPetugas.value = null;
    accountForm.clearErrors();
}

function submitCreateAccount() {
    if (!accountTargetPetugas.value) return;
    accountForm.post(route("petugas.create-account", accountTargetPetugas.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeCreateAccountModal();
        },
    });
}

function resendAccountSetupEmail(p) {
    if (!p || isResendingId.value === p.id) return;
    isResendingId.value = p.id;
    router.post(
        route("petugas.resend-account-setup", p.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isResendingId.value = null;
            },
        }
    );
}

function openEditEmailForAccount() {
    const target = accountTargetPetugas.value;
    closeCreateAccountModal();
    if (target) {
        openEditModal(target);
    }
}

// Kunci scroll body dan pastikan backdrop gelap menyelimuti seluruh layar saat modal aktif
watch(
    [isFormModalOpen, isDetailModalOpen, isDeleteModalOpen, isAccountModalOpen],
    ([formOpen, detailOpen, delOpen, accOpen]) => {
        if (formOpen || detailOpen || delOpen || accOpen) {
            document.body.style.overflow = "hidden";
        } else {
            document.body.style.overflow = "";
        }
    }
);
</script>

<template>
    <Head title="Petugas - SIPEGE" />

    <AppLayout title="Petugas">
        <Deferred :data="['petugas', 'summary', 'daftarJabatan', 'historyDates']">
            <template #fallback>
                <DataMasterSkeleton variant="petugas" />
            </template>

            <div class="space-y-6 pb-12">
            <!-- ─── Page Header ───────────────────────────────────────────── -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <div class="p-2 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 shadow-2xs">
                            <UserCheck class="h-5 w-5" />
                        </div>
                        <div>
                            <h1 class="text-xl font-bold text-slate-900 tracking-tight">
                                Data Petugas SPPG
                            </h1>
                            <p class="text-xs text-slate-500">
                                Manajemen personil operasional, rentang jam kerja, kontak resmi, dan rincian kompensasi
                            </p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                    <DataMasterExportDropdown
                        v-if="canExportExcel"
                        :excel-url="exportPetugasUrl"
                        :is-exporting-pdf="isExportingPdf"
                        @export-pdf="handleExportPetugasPdf"
                    />
                    <button
                        v-if="!asOfDate && canImportExcel"
                        type="button"
                        @click="isImportExcelOpen = true"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold shadow-2xs transition-colors cursor-pointer whitespace-nowrap"
                    >
                        <Upload class="h-3.5 w-3.5 shrink-0" />
                        <span>Import Excel</span>
                    </button>
                    <button
                        v-if="!asOfDate"
                        type="button"
                        @click="openCreateModal"
                        class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg bg-primary hover:bg-primary-hover text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                    >
                        <Plus class="h-4 w-4 shrink-0" />
                        <span>Tambah Petugas</span>
                    </button>
                </div>
            </div>

            <MasterAsOfDateBar
                :as-of-date="asOfDate"
                :history-dates="historyDates"
                entity-label="Petugas SPPG"
                @change="handleAsOfDateChange"
                @reset="handleAsOfDateChange('')"
            />

            <!-- ─── KPI / Summary Cards (Responsive 2 Kolom di HP) ───────────── -->
            <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-2 sm:gap-3.5">
                <!-- Card 1: Total Petugas -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-emerald-50 text-emerald-600 shrink-0">
                        <Users class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 w-full flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Total Personil
                        </p>
                        <p class="text-base sm:text-xl font-bold text-slate-900 leading-tight">
                            {{ summary.total_petugas ?? 0 }} <span class="text-xs font-normal text-slate-500">orang</span>
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 leading-snug break-words">
                            {{ summary.total_laki ?? 0 }} L • {{ summary.total_perempuan ?? 0 }} P Aktif<span v-if="summary.total_petugas_nonaktif" class="text-slate-400"> ({{ summary.total_petugas_nonaktif }} Nonaktif)</span>
                        </p>
                    </div>
                </div>

                <!-- Card 2: Gaji Harian BGN -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-blue-50 text-blue-600 shrink-0">
                        <DollarSign class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Gaji Harian BGN
                        </p>
                        <p class="text-xs sm:text-base font-bold text-slate-900 leading-tight truncate">
                            {{ formatRupiah(summary.total_gaji_harian_bgn) }}
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate">
                            Per hari kerja
                        </p>
                    </div>
                </div>

                <!-- Card 3: Bonus Harian -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-amber-50 text-amber-600 shrink-0">
                        <BadgePercent class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Bonus
                        </p>
                        <p class="text-xs sm:text-base font-bold text-slate-900 leading-tight truncate">
                            {{ formatRupiah(summary.total_bonus_harian_mitra) }}
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate">
                            Subsidi insentif
                        </p>
                    </div>
                </div>

                <!-- Card 4: Iuran BPJS TK -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-violet-50 text-violet-600 shrink-0">
                        <Shield class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Iuran BPJS TK
                        </p>
                        <p class="text-xs sm:text-base font-bold text-slate-900 leading-tight truncate">
                            {{ formatRupiah(summary.total_bpjs_tk) }}
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate">
                            Total iuran premi
                        </p>
                    </div>
                </div>

                <!-- Card 5: Estimasi Periodik (10 Hari) -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-teal-50 text-teal-600 shrink-0">
                        <Calendar class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Gaji Periodik
                        </p>
                        <p class="text-xs sm:text-base font-bold text-teal-700 leading-tight truncate">
                            {{ formatRupiah(summary.total_pengeluaran_periodik) }}
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate">
                            Standar 10 hari
                        </p>
                    </div>
                </div>

                <!-- Card 6: Estimasi Biaya Bulanan Standar BGN (20 Hari) -->
                <div class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5">
                    <div class="p-2 sm:p-3 rounded-lg bg-emerald-50 text-emerald-600 shrink-0">
                        <Clock class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                            Gaji Bulanan
                        </p>
                        <p class="text-xs sm:text-base font-bold text-emerald-700 leading-tight truncate">
                            {{ formatRupiah(summary.total_pengeluaran_bulanan_20 || (summary.total_pengeluaran_harian * 20)) }}
                        </p>
                        <p class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate">
                            Standar 20 hari
                        </p>
                    </div>
                </div>
            </div>

            <!-- ─── Search & Filter Bar ───────────────────────────────────── -->
            <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <!-- Search Input -->
                    <div class="relative">
                        <Search class="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama, NIK, telp, email..."
                            class="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-200 text-xs focus:ring-1 focus:ring-primary focus:border-primary placeholder:text-slate-400"
                        />
                    </div>

                    <!-- Filter Jabatan -->
                    <div>
                        <select
                            v-model="selectedJabatanFilter"
                            class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs text-slate-700 focus:ring-1 focus:ring-primary focus:border-primary"
                        >
                            <option value="all">Semua Jabatan / Divisi</option>
                            <option
                                v-for="jab in listOpsiJabatan"
                                :key="jab"
                                :value="jab"
                            >
                                {{ jab }}
                            </option>
                        </select>
                    </div>

                    <!-- Filter Jenis Kelamin -->
                    <div>
                        <select
                            v-model="selectedJkFilter"
                            class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs text-slate-700 focus:ring-1 focus:ring-primary focus:border-primary"
                        >
                            <option value="all">Semua Jenis Kelamin</option>
                            <option value="L">Laki-Laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>

                    <!-- Filter Status (Hanya 2: Aktif & Nonaktif) -->
                    <div class="flex items-center gap-2">
                        <select
                            v-model="selectedStatusFilter"
                            class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs text-slate-700 focus:ring-1 focus:ring-primary focus:border-primary"
                        >
                            <option value="all">Semua Status</option>
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                        </select>

                        <button
                            v-if="searchQuery || selectedJabatanFilter !== 'all' || selectedJkFilter !== 'all' || selectedStatusFilter !== 'all'"
                            type="button"
                            @click="resetFilter"
                            aria-label="Reset filter petugas"
                            title="Reset Filter"
                            class="p-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600 hover:text-slate-800 transition-colors cursor-pointer shrink-0"
                        >
                            <RefreshCw class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                    <span>
                        Menampilkan <b>{{ filteredPetugas.length }}</b> dari total <b>{{ petugas.length }}</b> petugas
                        ({{ pimpinanPengawasPetugas.length }} pimpinan & pengawas, {{ relawanPetugas.length }} relawan)
                    </span>
                    <span v-if="unitSppg" class="text-slate-400">
                        Unit SPPG: <span class="font-semibold text-slate-600">{{ unitSppg.nama_sppg }}</span> ({{ unitSppg.id_sppg }})
                    </span>
                </div>
            </div>

            <!-- ─── Data Tables (Terpisah: Kepala & Pengawas, dan Relawan) ─── -->
            <div
                v-if="hasActiveFilter && filteredPetugas.length === 0"
                class="bg-white rounded-xl border border-slate-200 shadow-2xs px-4 py-12 text-center text-slate-400"
            >
                <div class="flex flex-col items-center justify-center gap-2">
                    <Users class="h-8 w-8 text-slate-300 stroke-[1.5]" />
                    <p class="text-sm font-medium text-slate-600">
                        Tidak ada data petugas yang cocok
                    </p>
                    <p class="text-xs text-slate-400">
                        Coba ubah kata kunci pencarian atau reset filter.
                    </p>
                    <button
                        type="button"
                        @click="resetFilter"
                        class="mt-2 px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                    >
                        Reset Filter
                    </button>
                </div>
            </div>

            <div v-else class="space-y-6">
                <div
                    v-for="section in petugasTableSections"
                    :key="section.key"
                    class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden"
                >
                    <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex items-center justify-between gap-3 flex-wrap">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                {{ section.title }}
                            </h2>
                            <p class="text-[11px] text-slate-600">
                                {{ section.subtitle }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap tabular-nums">
                            <span
                                v-if="!section.isNonaktifSection"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-semibold"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                <span>Aktif: {{ section.aktifCount }} orang</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-slate-300 bg-white text-slate-700 text-xs font-semibold"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-500"></span>
                                <span>Nonaktif: {{ section.nonaktifCount }} orang</span>
                            </span>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50/75 border-b border-slate-200 text-slate-600 font-semibold text-xs">
                                <tr>
                                    <th class="px-3.5 py-3 w-12 text-center">No</th>
                                    <th class="px-4 py-3 min-w-[200px]">Personil & NIK</th>
                                    <th class="px-4 py-3 min-w-[190px]">Jabatan & Jam Kerja</th>
                                    <th class="px-4 py-3 min-w-[170px]">Kontak Resmi</th>
                                    <th class="px-4 py-3 min-w-[150px]">Kompensasi Harian</th>
                                    <th class="px-3.5 py-3 w-24 text-center">Status</th>
                                    <th class="px-4 py-3 w-28 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr
                                    v-for="(p, idx) in section.rows"
                                    :key="p.id"
                                    :class="[
                                        'transition-all duration-150 group',
                                        p.status === 'Nonaktif'
                                            ? 'bg-slate-50/50 hover:bg-slate-100/70'
                                            : 'bg-white hover:bg-slate-50/80'
                                    ]"
                                >
                                    <!-- No -->
                                    <td class="px-3.5 py-3.5 text-center text-slate-400 font-medium text-[11px]">
                                        {{ idx + 1 }}
                                    </td>

                                    <!-- Personil & NIK -->
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-start gap-2.5">
                                            <div
                                                :class="[
                                                    'h-8 w-8 rounded-full flex items-center justify-center text-xs font-bold shrink-0 mt-0.5',
                                                    p.status === 'Nonaktif'
                                                        ? 'bg-slate-100 text-slate-400 border border-slate-200'
                                                        : (p.jenis_kelamin === 'L'
                                                            ? 'bg-blue-50 text-blue-600 border border-blue-200'
                                                            : 'bg-rose-50 text-rose-600 border border-rose-200')
                                                ]"
                                            >
                                                {{ p.nama ? p.nama.charAt(0).toUpperCase() : 'P' }}
                                            </div>
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <button
                                                        type="button"
                                                        @click="openDetailModal(p)"
                                                        :class="[
                                                            'font-bold hover:text-primary transition-colors text-left truncate cursor-pointer',
                                                            p.status === 'Nonaktif' ? 'text-slate-600' : 'text-slate-900'
                                                        ]"
                                                    >
                                                        {{ p.nama }}
                                                    </button>
                                                    <span
                                                        :class="[
                                                            'text-[9.5px] px-1.5 py-0.5 rounded font-semibold',
                                                            p.status === 'Nonaktif'
                                                                ? 'bg-slate-100 text-slate-400 border border-slate-200'
                                                                : (p.jenis_kelamin === 'L' ? 'bg-blue-50 text-blue-700' : 'bg-rose-50 text-rose-700')
                                                        ]"
                                                    >
                                                        {{ p.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan' }}
                                                    </span>
                                                </div>
                                                <div class="text-[11px] text-slate-400 font-mono tracking-tight mt-0.5">
                                                    NIK: {{ p.nik }}
                                                </div>
                                                <div class="text-[10.5px] text-slate-500 mt-0.5">
                                                    {{ p.tempat_lahir }}, {{ formatDateIndo(p.tanggal_lahir) }}
                                                    <span v-if="p.umur" class="text-slate-400">({{ p.umur }} th)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Jabatan & Jam Kerja -->
                                    <td class="px-4 py-3.5">
                                        <div class="space-y-1.5">
                                            <div class="flex flex-wrap gap-1">
                                                <span
                                                    v-for="jab in parseJabatanList(p.jabatan)"
                                                    :key="jab"
                                                    :class="[
                                                        'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] border font-medium',
                                                        getJabatanBadgeClass(jab)
                                                    ]"
                                                >
                                                    {{ jab }}
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5 text-[11px] text-slate-600">
                                                <Clock class="h-3.5 w-3.5 text-slate-400 shrink-0" />
                                                <span class="font-medium whitespace-pre-line leading-relaxed">
                                                    {{ p.jam_kerja }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Kontak Resmi & Rekening -->
                                    <td class="px-4 py-3.5">
                                        <div class="space-y-1">
                                            <a
                                                v-if="p.no_telp"
                                                :href="`https://wa.me/${p.no_telp}`"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1.5 text-xs text-slate-700 hover:text-emerald-600 transition-colors font-mono"
                                            >
                                                <Phone class="h-3 w-3 text-emerald-500 shrink-0" />
                                                <span>+{{ p.no_telp }}</span>
                                            </a>
                                            <div v-if="p.email" class="flex items-start gap-1.5 text-[11px] text-slate-500">
                                                <Mail class="h-3 w-3 text-slate-400 shrink-0 mt-0.5" />
                                                <span class="break-all" :title="p.email">{{ p.email }}</span>
                                            </div>
                                            <div
                                                v-if="p.is_account_eligible_role && !asOfDate"
                                                class="pt-0.5 flex flex-wrap items-center gap-1"
                                            >
                                                <template v-if="p.linked_account">
                                                    <span
                                                        :class="[
                                                            'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold border',
                                                            !p.linked_account.is_active || p.linked_account.is_setup_expired
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                                : p.linked_account.pending_password_setup || !p.linked_account.is_email_verified
                                                                ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                        ]"
                                                        :title="`Akun Member (${p.linked_account.jabatan}) terhubung ke ${p.linked_account.email}${p.linked_account.email_verified_at ? ' • Email terverifikasi: ' + p.linked_account.email_verified_at : ' • Email belum diverifikasi'}${p.linked_account.pending_password_setup && p.linked_account.password_setup_expires_at ? (p.linked_account.is_setup_expired ? ' • Kedaluwarsa pada: ' : ' • Berlaku s/d: ') + p.linked_account.password_setup_expires_at : ''}`"
                                                    >
                                                        <AlertTriangle v-if="p.linked_account.is_active && p.linked_account.is_setup_expired" class="h-3 w-3 shrink-0" />
                                                        <Clock v-else-if="p.linked_account.is_active && (p.linked_account.pending_password_setup || !p.linked_account.is_email_verified)" class="h-3 w-3 shrink-0" />
                                                        <CheckCircle2 v-else class="h-3 w-3 shrink-0" />
                                                        <span>
                                                            {{
                                                                !p.linked_account.is_active
                                                                    ? 'Akun Nonaktif'
                                                                    : p.linked_account.is_setup_expired
                                                                    ? 'Verifikasi Kedaluwarsa'
                                                                    : p.linked_account.pending_password_setup
                                                                    ? 'Menunggu Buat Sandi'
                                                                    : !p.linked_account.is_email_verified
                                                                    ? 'Belum Verifikasi Email'
                                                                    : 'Akun Aktif'
                                                            }}
                                                        </span>
                                                    </span>
                                                    <button
                                                        v-if="canCreateAccount && p.linked_account.is_active && p.linked_account.pending_password_setup"
                                                        type="button"
                                                        @click="resendAccountSetupEmail(p)"
                                                        :disabled="isResendingId === p.id"
                                                        :class="[
                                                            'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold border disabled:opacity-60 transition-colors cursor-pointer',
                                                            p.linked_account.is_setup_expired
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'
                                                                : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50'
                                                        ]"
                                                        :title="p.linked_account.is_setup_expired ? 'Buat ulang tautan verifikasi dan kirim ulang email aktivasi' : 'Kirim ulang email berisi tombol Buat Kata Sandi'"
                                                    >
                                                        <Send class="h-2.5 w-2.5 shrink-0" />
                                                        <span>{{ isResendingId === p.id ? 'Mengirim...' : (p.linked_account.is_setup_expired ? 'Buat Ulang' : 'Kirim Ulang') }}</span>
                                                    </button>
                                                    <span
                                                        v-if="p.linked_account.is_active && p.linked_account.pending_password_setup && p.linked_account.password_setup_expires_at"
                                                        :class="[
                                                            'w-full text-[10px] font-medium',
                                                            p.linked_account.is_setup_expired ? 'text-rose-600' : 'text-amber-700'
                                                        ]"
                                                    >
                                                        {{ p.linked_account.is_setup_expired ? 'Kedaluwarsa:' : 'Batas verifikasi:' }} {{ p.linked_account.password_setup_expires_at }}
                                                    </span>
                                                </template>
                                                <span
                                                    v-else-if="p.email_conflict_other_unit"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                                                    title="Email ini sudah digunakan oleh akun lain di sistem"
                                                >
                                                    <AlertTriangle class="h-3 w-3 shrink-0" />
                                                    <span>Email Sudah Terpakai</span>
                                                </span>
                                                <template v-else>
                                                    <span
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200"
                                                    >
                                                        <span>Tidak Memiliki Akun</span>
                                                    </span>
                                                    <button
                                                        v-if="canCreateAccount && p.can_create_account"
                                                        type="button"
                                                        @click="openCreateAccountModal(p)"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 hover:border-indigo-300 transition-colors cursor-pointer"
                                                        title="Buat akun SIPEGE dari email petugas ini"
                                                    >
                                                        <UserPlus class="h-3 w-3 shrink-0" />
                                                        <span>Buat Akun</span>
                                                    </button>
                                                </template>
                                            </div>
                                            <div
                                                v-if="p.nomor_rekening"
                                                class="flex items-center gap-1 text-[10.5px] text-slate-600 font-mono pt-1 border-t border-slate-100"
                                                :title="`Bank ${p.jenis_bank || 'BNI'} - ${p.nomor_rekening}`"
                                            >
                                                <CreditCard class="h-3 w-3 text-emerald-600 shrink-0" />
                                                <span class="font-bold text-slate-700">{{ p.jenis_bank || 'BNI' }}:</span>
                                                <span class="text-slate-800 font-medium">{{ p.nomor_rekening }}</span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Kompensasi Harian -->
                                    <td class="px-4 py-3.5">
                                        <div class="space-y-0.5 text-[11px]">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-slate-400">BGN:</span>
                                                <span class="font-semibold text-slate-800">{{ formatRupiah(p.gaji_harian_bgn) }}</span>
                                            </div>
                                            <div v-if="p.bonus_harian_mitra > 0" class="flex items-center justify-between gap-2 text-amber-700">
                                                <span class="text-amber-500">Bonus:</span>
                                                <span class="font-semibold">+{{ formatRupiah(p.bonus_harian_mitra) }}</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 text-[10px] text-slate-400 pt-0.5 border-t border-slate-100">
                                                <span>BPJS TK:</span>
                                                <span>{{ formatRupiah(p.iuran_bpjs_tk) }}</span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Status (Hanya Aktif / Nonaktif) -->
                                    <td class="px-3.5 py-3.5 text-center">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-semibold border',
                                                p.status === 'Aktif'
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-slate-100 text-slate-500 border-slate-300'
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'h-1.5 w-1.5 rounded-full',
                                                    p.status === 'Aktif' ? 'bg-emerald-500' : 'bg-slate-400'
                                                ]"
                                            ></span>
                                            {{ p.status }}
                                        </span>
                                    </td>

                                    <!-- Aksi -->
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center justify-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="openDetailModal(p)"
                                                aria-label="Lihat detail profil petugas"
                                                title="Lihat Detail Profil"
                                                class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition-colors cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-blue-600"
                                            >
                                                <Eye class="h-4 w-4" />
                                            </button>

                                            <button
                                                v-if="!asOfDate"
                                                type="button"
                                                @click.stop="toggleRowActionMenu(p, $event)"
                                                :aria-expanded="openActionPetugasId === p.id"
                                                aria-label="Menu aksi petugas"
                                                :class="[
                                                    'h-8 w-8 inline-flex items-center justify-center rounded-lg border transition-colors cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-blue-600',
                                                    openActionPetugasId === p.id
                                                        ? 'border-blue-600 bg-blue-50 text-blue-700'
                                                        : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:border-slate-300',
                                                ]"
                                                title="Pilihan Aksi Petugas"
                                            >
                                                <MoreVertical class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="section.rows.length === 0">
                                    <td colspan="7" class="px-4 py-8 text-center text-slate-500 text-xs">
                                        {{ section.emptyMessage }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        </Deferred>

        <!-- ─── Modal Form (Tambah / Edit Petugas) ───────────────────────── -->
        <Teleport to="body">
            <div
                v-if="isFormModalOpen"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeFormModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal form petugas"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeFormModal"
                ></button>

                <div
                    class="relative z-10 w-full max-w-2xl bg-white rounded-2xl shadow-lg border border-slate-200 my-8 overflow-hidden animate-in zoom-in-95 duration-200"
                >
                    <!-- Modal Header -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-lg bg-emerald-100 text-emerald-800">
                                <UserCheck class="h-5 w-5" />
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-slate-900">
                                    {{ isEditing ? "Edit Data Petugas" : "Tambah Petugas Baru" }}
                                </h2>
                                <p class="text-xs text-slate-600">
                                    Semua field wajib diisi lengkap sesuai format resmi
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeFormModal"
                            aria-label="Tutup modal petugas"
                            class="p-1 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-200/60 cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <!-- Modal Body Form -->
                    <form @submit.prevent="submitForm" class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
                        <!-- Section 1: Identitas Pribadi -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <Users class="h-3.5 w-3.5 text-primary" />
                                <span>1. Identitas Pribadi</span>
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <!-- Nama Lengkap Sesuai KTP -->
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nama Lengkap Sesuai KTP <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="form.nama"
                                        type="text"
                                        required
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.nama || form.errors.nama ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.nama || form.errors.nama" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.nama || form.errors.nama }}</span>
                                    </p>
                                </div>

                                <!-- NIK (Hanya Angka, 16 Digit) -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        NIK (16 Digit Angka) <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        :value="form.nik"
                                        @input="handleNikInput"
                                        type="text"
                                        required
                                        maxlength="16"
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs font-mono focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.nik || form.errors.nik ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.nik || form.errors.nik" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.nik || form.errors.nik }}</span>
                                    </p>
                                </div>

                                <!-- Jenis Kelamin -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Jenis Kelamin <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-model="form.jenis_kelamin"
                                        required
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.jenis_kelamin || form.errors.jenis_kelamin ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    >
                                        <option value="" disabled>-- Pilih Jenis Kelamin --</option>
                                        <option value="L">Laki-Laki (L)</option>
                                        <option value="P">Perempuan (P)</option>
                                    </select>
                                    <p v-if="clientErrors.jenis_kelamin || form.errors.jenis_kelamin" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.jenis_kelamin || form.errors.jenis_kelamin }}</span>
                                    </p>
                                </div>

                                <!-- Tempat Lahir -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Tempat Lahir <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="form.tempat_lahir"
                                        type="text"
                                        required
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.tempat_lahir || form.errors.tempat_lahir ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.tempat_lahir || form.errors.tempat_lahir" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.tempat_lahir || form.errors.tempat_lahir }}</span>
                                    </p>
                                </div>

                                <!-- Tanggal Lahir -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Tanggal Lahir <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="form.tanggal_lahir"
                                        type="date"
                                        required
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.tanggal_lahir || form.errors.tanggal_lahir ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.tanggal_lahir || form.errors.tanggal_lahir" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.tanggal_lahir || form.errors.tanggal_lahir }}</span>
                                    </p>
                                </div>

                                <!-- Alamat Lengkap Sesuai KTP -->
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Alamat Lengkap Sesuai KTP <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="form.alamat"
                                        rows="2"
                                        required
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.alamat || form.errors.alamat ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    ></textarea>
                                    <p v-if="clientErrors.alamat || form.errors.alamat" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.alamat || form.errors.alamat }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Section 2: Kontak Resmi (Prefix Default +62) -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <Phone class="h-3.5 w-3.5 text-primary" />
                                <span>2. Kontak Resmi</span>
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <!-- No Telp WA (Prefix Default +62) -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nomor Telepon / WA <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="flex rounded-lg shadow-2xs">
                                        <span class="inline-flex items-center px-3 rounded-l-lg border border-r-0 border-slate-300 bg-slate-100 text-slate-700 font-mono text-xs font-bold select-none">
                                            +62
                                        </span>
                                        <input
                                            :value="inputNoTelp"
                                            @input="handleNoTelpInput"
                                            type="tel"
                                            required
                                            placeholder=""
                                            :class="[
                                                'block w-full min-w-0 flex-1 rounded-none rounded-r-lg border text-xs font-mono focus:ring-1 focus:ring-primary focus:border-primary px-3 py-2',
                                                clientErrors.no_telp || form.errors.no_telp ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        />
                                    </div>
                                    <p v-if="clientErrors.no_telp || form.errors.no_telp" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.no_telp || form.errors.no_telp }}</span>
                                    </p>
                                    <p v-else class="text-[10.5px] text-slate-500 mt-1 font-mono">
                                        Tersimpan di database: <strong class="text-emerald-700 font-semibold">{{ form.no_telp || '-' }}</strong>
                                    </p>
                                </div>

                                <!-- Email Aktif -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Email Aktif <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="form.email"
                                        type="email"
                                        required
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.email || form.errors.email ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.email || form.errors.email" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.email || form.errors.email }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Section 3: Jabatan & Jam Kerja (Mendukung Rolling Shift 2 Pilihan) -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <Briefcase class="h-3.5 w-3.5 text-primary" />
                                <span>3. Jabatan & Jam Kerja</span>
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <!-- Jabatan / Divisi (Mendukung Multi-Jabatan) -->
                                <div class="sm:col-span-2">
                                    <div class="flex items-center justify-between mb-1.5 flex-wrap gap-1">
                                        <label class="block text-xs font-semibold text-slate-700">
                                            Jabatan / Divisi <span class="text-rose-500">*</span>
                                            <span class="text-[11px] font-normal text-slate-500 ml-1">(Bisa pilih lebih dari 1 jabatan)</span>
                                        </label>
                                        <span v-if="selectedJabatans.length > 0" class="text-[11px] font-semibold text-emerald-700">
                                            {{ selectedJabatans.length }} jabatan terpilih
                                        </span>
                                    </div>

                                    <!-- Dropdown Selector Tambah Jabatan -->
                                    <div class="relative">
                                        <select
                                            @change="e => { addJabatan(e.target.value); e.target.value = ''; }"
                                            :class="[
                                                'w-full px-3 py-2 rounded-lg border text-xs font-medium focus:ring-1 focus:ring-primary focus:border-primary bg-white',
                                                clientErrors.jabatan || form.errors.jabatan ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        >
                                            <option value="">-- Tambah / Pilih Jabatan dari Daftar --</option>
                                            <option
                                                v-for="opt in listOpsiJabatan"
                                                :key="opt"
                                                :value="opt"
                                                :disabled="selectedJabatans.includes(opt) || isSingleSlotTakenForForm(opt)"
                                            >
                                                {{
                                                    selectedJabatans.includes(opt)
                                                        ? opt + ' (Sudah dipilih)'
                                                        : getOccupiedSingleSlotHolder(opt)
                                                            ? opt + ' (Sudah terisi: ' + getOccupiedSingleSlotHolder(opt).nama + ')'
                                                            : '+ ' + opt
                                                }}
                                            </option>
                                        </select>
                                    </div>

                                    <!-- Badges Jabatan Terpilih -->
                                    <div v-if="selectedJabatans.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                                        <span
                                            v-for="j in selectedJabatans"
                                            :key="j"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-300 shadow-2xs"
                                        >
                                            <span>{{ j }}</span>
                                            <button
                                                v-if="!(isEditing && isOriginalKepalaSppg && j.toLowerCase().includes('kepala sppg'))"
                                                type="button"
                                                @click="removeJabatan(j)"
                                                aria-label="Hapus jabatan"
                                                class="h-3.5 w-3.5 rounded-md hover:bg-emerald-200 text-emerald-700 hover:text-rose-600 flex items-center justify-center transition-colors cursor-pointer"
                                                title="Hapus jabatan ini"
                                            >
                                                <X class="h-3 w-3" />
                                            </button>
                                            <span
                                                v-else
                                                class="text-[10px] text-amber-700 font-bold ml-0.5 inline-flex items-center gap-0.5"
                                                title="Jabatan utama pemilik (tidak bisa dihapus)"
                                            >
                                                <Lock class="h-3 w-3 inline" />
                                                <span>Utama</span>
                                            </span>
                                        </span>
                                    </div>

                                    <!-- Opsi Cepat Klik Chip Jabatan -->
                                    <div class="mt-2 pt-2 border-t border-slate-100">
                                        <p class="text-[10px] font-medium text-slate-500 mb-1.5">Klik cepat untuk memilih / membatalkan jabatan:</p>
                                        <div class="flex flex-wrap gap-1 max-h-24 overflow-y-auto p-1.5 bg-slate-50 rounded-lg border border-slate-200">
                                            <button
                                                v-for="opt in listOpsiJabatan"
                                                :key="opt"
                                                type="button"
                                                @click="toggleJabatan(opt)"
                                                :disabled="
                                                    (isEditing && isOriginalKepalaSppg && opt.toLowerCase().includes('kepala sppg') && selectedJabatans.includes(opt)) ||
                                                    isSingleSlotTakenForForm(opt)
                                                "
                                                :title="
                                                    isEditing && isOriginalKepalaSppg && opt.toLowerCase().includes('kepala sppg') && selectedJabatans.includes(opt)
                                                        ? 'Jabatan utama pemilik (tidak bisa dibatalkan)'
                                                        : isSingleSlotTakenForForm(opt)
                                                            ? `Sudah diisi oleh ${getOccupiedSingleSlotHolder(opt)?.nama} (maksimal 1 orang)`
                                                            : ''
                                                "
                                                :class="[
                                                    'px-2 py-0.5 rounded text-[10.5px] transition-all border flex items-center gap-1',
                                                    isEditing && isOriginalKepalaSppg && opt.toLowerCase().includes('kepala sppg') && selectedJabatans.includes(opt)
                                                        ? 'bg-emerald-700 text-white border-emerald-700 font-bold cursor-not-allowed opacity-90'
                                                        : isSingleSlotTakenForForm(opt)
                                                            ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                                            : selectedJabatans.includes(opt)
                                                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs font-bold cursor-pointer'
                                                                : 'bg-white text-slate-600 border-slate-200 hover:border-emerald-300 hover:text-emerald-700 font-medium cursor-pointer'
                                                ]"
                                            >
                                                <Lock
                                                    v-if="
                                                        (isEditing && isOriginalKepalaSppg && opt.toLowerCase().includes('kepala sppg') && selectedJabatans.includes(opt)) ||
                                                        isSingleSlotTakenForForm(opt)
                                                    "
                                                    class="h-2.5 w-2.5 inline"
                                                />
                                                <Check v-else-if="selectedJabatans.includes(opt)" class="h-2.5 w-2.5 inline" />
                                                <span>{{ opt }}</span>
                                            </button>
                                        </div>
                                        <p class="text-[10px] text-slate-500 mt-1.5">
                                            Jabatan Kepala SPPG, Pengawas Gizi, dan Pengawas Keuangan masing-masing hanya dapat diisi oleh 1 orang petugas aktif.
                                        </p>
                                    </div>

                                    <p v-if="clientErrors.jabatan || form.errors.jabatan" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.jabatan || form.errors.jabatan }}</span>
                                    </p>
                                </div>

                                <!-- Status Petugas (Hanya Aktif dan Nonaktif) -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Status Petugas <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-model="form.status"
                                        required
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs font-medium focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.status || form.errors.status ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    >
                                        <option value="" disabled>-- Pilih Status Petugas --</option>
                                        <option value="Aktif">Aktif</option>
                                        <option value="Nonaktif">Nonaktif</option>
                                    </select>
                                    <p v-if="clientErrors.status || form.errors.status" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.status || form.errors.status }}</span>
                                    </p>
                                </div>

                                <!-- Jam Kerja: Pilihan Mode (Normal vs Kustom) -->
                                <div class="sm:col-span-2">
                                    <div class="flex items-center justify-between mb-1.5 flex-wrap gap-1">
                                        <label class="block text-xs font-semibold text-slate-700">
                                            Sistem Jam Kerja Operasional <span class="text-rose-500">*</span>
                                        </label>
                                        <!-- Switch Mode Buttons (Normal vs Kustom) -->
                                        <div class="inline-flex rounded-lg p-0.5 bg-slate-100 border border-slate-200">
                                            <button
                                                type="button"
                                                @click="switchTipeJamKerja('normal')"
                                                :class="[
                                                    'px-3 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer',
                                                    tipeJamKerja === 'normal'
                                                        ? 'bg-white text-emerald-700 shadow-xs'
                                                        : 'text-slate-500 hover:text-slate-800'
                                                ]"
                                            >
                                                Normal
                                            </button>
                                            <button
                                                type="button"
                                                @click="switchTipeJamKerja('kustom')"
                                                :class="[
                                                    'px-3 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer',
                                                    tipeJamKerja === 'kustom'
                                                        ? 'bg-white text-emerald-700 shadow-xs'
                                                        : 'text-slate-500 hover:text-slate-800'
                                                ]"
                                            >
                                                Kustom
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Mode 1: Normal (1 Rentang Jadwal) -->
                                    <div v-if="tipeJamKerja === 'normal'" class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                                            <div class="flex items-center gap-2">
                                                <div class="relative w-full">
                                                    <span class="text-[10px] text-slate-500 uppercase font-bold block mb-0.5">Jam Mulai</span>
                                                    <input
                                                        v-model="jamMulai"
                                                        @input="syncJamKerja"
                                                        type="time"
                                                        required
                                                        class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold focus:ring-1 focus:ring-primary focus:border-primary bg-white"
                                                    />
                                                </div>
                                                <span class="text-xs font-bold text-slate-400 shrink-0 mt-4">s.d</span>
                                            </div>

                                            <div class="relative w-full">
                                                <span class="text-[10px] text-slate-500 uppercase font-bold block mb-0.5">Jam Selesai</span>
                                                <input
                                                    v-model="jamSelesai"
                                                    @input="syncJamKerja"
                                                    type="time"
                                                    required
                                                    class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold focus:ring-1 focus:ring-primary focus:border-primary bg-white"
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Mode 2: Kustom (Multi-Shift Dinamis Berformat Waktu) -->
                                    <div v-else-if="tipeJamKerja === 'kustom'" class="p-3.5 rounded-xl bg-teal-50/40 border border-teal-200 space-y-3">
                                        <div class="flex items-center justify-between pb-1 border-b border-teal-100">
                                            <span class="text-[11px] font-bold text-teal-800 flex items-center gap-1.5">
                                                <Clock class="h-3.5 w-3.5 text-teal-600" />
                                                <span>Rentang Waktu Kerja / Shift</span>
                                            </span>
                                            <button
                                                type="button"
                                                @click="addCustomShift"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold text-teal-700 bg-white hover:bg-teal-100 rounded-lg border border-teal-300 shadow-2xs transition-colors cursor-pointer"
                                            >
                                                <Plus class="h-3.5 w-3.5" />
                                                <span>Tambah Shift</span>
                                            </button>
                                        </div>

                                        <div class="space-y-2.5">
                                            <div
                                                v-for="(shift, idx) in customShifts"
                                                :key="idx"
                                                class="p-2.5 rounded-xl bg-white border border-teal-200 shadow-2xs flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5"
                                            >
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <span class="inline-flex items-center justify-center h-6 px-2.5 rounded-md bg-teal-100 text-teal-800 text-[10px] font-black uppercase tracking-wider">
                                                        Shift {{ idx + 1 }}
                                                    </span>
                                                </div>

                                                <div class="grid grid-cols-2 gap-2 grow items-center">
                                                    <div class="relative w-full">
                                                        <span class="text-[10px] text-slate-500 uppercase font-bold block mb-0.5">Jam Mulai</span>
                                                        <input
                                                            v-model="shift.mulai"
                                                            @input="syncJamKerja"
                                                            type="time"
                                                            required
                                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold focus:ring-1 focus:ring-teal-500 focus:border-teal-500 bg-white"
                                                        />
                                                    </div>
                                                    <div class="relative w-full">
                                                        <span class="text-[10px] text-slate-500 uppercase font-bold block mb-0.5">Jam Selesai</span>
                                                        <input
                                                            v-model="shift.selesai"
                                                            @input="syncJamKerja"
                                                            type="time"
                                                            required
                                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold focus:ring-1 focus:ring-teal-500 focus:border-teal-500 bg-white"
                                                        />
                                                    </div>
                                                </div>

                                                <div class="shrink-0 flex items-center justify-end">
                                                    <button
                                                        v-if="customShifts.length > 1"
                                                        type="button"
                                                        @click="removeCustomShift(idx)"
                                                        class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer mt-2 sm:mt-0"
                                                        title="Hapus Shift"
                                                    >
                                                        <Trash2 class="h-4 w-4" />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Preview Format Yang Tersimpan -->
                                    <div class="mt-2 p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 flex items-center justify-between text-xs">
                                        <span class="text-emerald-800 font-medium flex items-center gap-1.5 shrink-0">
                                            <Clock class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                            <span>Format Jam Tersimpan:</span>
                                        </span>
                                        <span class="font-bold text-emerald-950 bg-white px-2.5 py-1 rounded border border-emerald-300 font-mono text-[11px] truncate ml-2">
                                            {{ form.jam_kerja || '-' }}
                                        </span>
                                    </div>
                                    <p v-if="clientErrors.jam_kerja || form.errors.jam_kerja" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.jam_kerja || form.errors.jam_kerja }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Section 4: Rekening Bank Payroll -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <CreditCard class="h-3.5 w-3.5 text-primary" />
                                <span>4. Rekening Bank Payroll</span>
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <!-- Jenis Bank -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Jenis Bank <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="space-y-1.5">
                                        <select
                                            v-model="selectedBankOption"
                                            @change="onSelectBankOptionChange"
                                            required
                                            :class="[
                                                'w-full px-3 py-2 rounded-lg border text-xs font-medium focus:ring-1 focus:ring-primary focus:border-primary',
                                                clientErrors.jenis_bank || form.errors.jenis_bank ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        >
                                            <option value="" disabled>-- Pilih Bank Payroll --</option>
                                            <option v-for="bank in listOpsiBank" :key="bank" :value="bank">
                                                {{ bank }}
                                            </option>
                                        </select>
                                        <!-- Custom input jika memilih Lainnya -->
                                        <div v-if="selectedBankOption === 'Lainnya'" class="pt-0.5">
                                            <input
                                                v-model="customBankName"
                                                @input="onCustomBankInput"
                                                type="text"
                                                placeholder="Ketik nama bank lainnya..."
                                                class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs focus:ring-1 focus:ring-primary focus:border-primary bg-white shadow-2xs"
                                            />
                                            <p class="text-[10px] text-slate-500 mt-1 italic">
                                                *Ketik nama bank langsung tanpa kata "Bank" (misal: Nagari, Muamalat).
                                            </p>
                                        </div>
                                    </div>
                                    <p v-if="clientErrors.jenis_bank || form.errors.jenis_bank" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.jenis_bank || form.errors.jenis_bank }}</span>
                                    </p>
                                </div>

                                <!-- Nomor Rekening -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nomor Rekening <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        :value="form.nomor_rekening"
                                        @input="handleNomorRekeningInput"
                                        type="text"
                                        required
                                        maxlength="30"
                                        placeholder=""
                                        :class="[
                                            'w-full px-3 py-2 rounded-lg border text-xs font-mono font-medium focus:ring-1 focus:ring-primary focus:border-primary',
                                            clientErrors.nomor_rekening || form.errors.nomor_rekening ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                        ]"
                                    />
                                    <p v-if="clientErrors.nomor_rekening || form.errors.nomor_rekening" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.nomor_rekening || form.errors.nomor_rekening }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Section 5: Kompensasi Rupiah Otomatis Format Titik -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <DollarSign class="h-3.5 w-3.5 text-primary" />
                                <span>5. Kompensasi & BPJS (Otomatis Format Titik)</span>
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                <!-- Gaji Harian BGN -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Gaji Harian BGN (Rp) <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                        <input
                                            :value="displayGajiBgn"
                                            @input="e => handleRupiahInput('gaji_harian_bgn', e.target.value)"
                                            type="text"
                                            required
                                            placeholder="0"
                                            :class="[
                                                'w-full pl-9 pr-3 py-2 rounded-lg border text-xs font-mono font-semibold focus:ring-1 focus:ring-primary focus:border-primary',
                                                clientErrors.gaji_harian_bgn || form.errors.gaji_harian_bgn ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        />
                                    </div>
                                    <p v-if="clientErrors.gaji_harian_bgn || form.errors.gaji_harian_bgn" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.gaji_harian_bgn || form.errors.gaji_harian_bgn }}</span>
                                    </p>
                                </div>

                                <!-- Bonus Harian -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Bonus Harian (Rp) <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                        <input
                                            :value="displayBonusMitra"
                                            @input="e => handleRupiahInput('bonus_harian_mitra', e.target.value)"
                                            type="text"
                                            required
                                            placeholder="0"
                                            :class="[
                                                'w-full pl-9 pr-3 py-2 rounded-lg border text-xs font-mono font-semibold focus:ring-1 focus:ring-primary focus:border-primary',
                                                clientErrors.bonus_harian_mitra || form.errors.bonus_harian_mitra ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        />
                                    </div>
                                    <p v-if="clientErrors.bonus_harian_mitra || form.errors.bonus_harian_mitra" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.bonus_harian_mitra || form.errors.bonus_harian_mitra }}</span>
                                    </p>
                                </div>

                                <!-- Iuran BPJS TK -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Iuran BPJS TK (Rp) <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                        <input
                                            :value="displayBpjsTk"
                                            @input="e => handleRupiahInput('iuran_bpjs_tk', e.target.value)"
                                            type="text"
                                            required
                                            placeholder="0"
                                            :class="[
                                                'w-full pl-9 pr-3 py-2 rounded-lg border text-xs font-mono font-semibold focus:ring-1 focus:ring-primary focus:border-primary',
                                                clientErrors.iuran_bpjs_tk || form.errors.iuran_bpjs_tk ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                            ]"
                                        />
                                    </div>
                                    <p v-if="clientErrors.iuran_bpjs_tk || form.errors.iuran_bpjs_tk" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                        <AlertCircle class="h-3 w-3 shrink-0" />
                                        <span>{{ clientErrors.iuran_bpjs_tk || form.errors.iuran_bpjs_tk }}</span>
                                    </p>
                                </div>
                            </div>

                            <!-- Live Preview Estimasi Bulanan Standar BGN 20 Hari -->
                            <div class="mt-2.5 p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 flex items-center justify-between text-xs">
                                <span class="text-emerald-800 font-medium flex items-center gap-1.5">
                                    <Clock class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                    <span>Estimasi Gaji Bulanan BGN (x20 Hari Kerja):</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono text-xs bg-white px-2 py-0.5 rounded border border-emerald-300">
                                    {{ formatRupiah(((form.gaji_harian_bgn || 0) + (form.bonus_harian_mitra || 0)) * 20) }}
                                </span>
                            </div>
                        </div>

                        <!-- Section 6: Keterangan -->
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5 pb-1 border-b border-slate-100 flex items-center gap-1.5">
                                <Shield class="h-3.5 w-3.5 text-primary" />
                                <span>6. Keterangan Tambahan</span>
                            </h3>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Keterangan Tambahan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.keterangan"
                                type="text"
                                required
                                placeholder=""
                                :class="[
                                    'w-full px-3 py-2 rounded-lg border text-xs focus:ring-1 focus:ring-primary focus:border-primary',
                                    clientErrors.keterangan || form.errors.keterangan ? 'border-rose-400 bg-rose-50/20' : 'border-slate-300'
                                ]"
                            />
                            <p v-if="clientErrors.keterangan || form.errors.keterangan" class="text-[11px] text-rose-600 font-medium mt-1 flex items-center gap-1">
                                <AlertCircle class="h-3 w-3 shrink-0" />
                                <span>{{ clientErrors.keterangan || form.errors.keterangan }}</span>
                            </p>
                        </div>

                        <MasterEffectiveDateBox
                            :is-editing="isEditing"
                            v-model:history-mode="form.history_mode"
                            v-model:berlaku-mulai="form.berlaku_mulai"
                            v-model:alasan-perubahan="form.alasan_perubahan"
                            entity-label="petugas"
                        />

                        <!-- Modal Actions -->
                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-3 border-t border-slate-100">
                            <button
                                type="button"
                                @click="closeFormModal"
                                class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2 rounded-lg bg-primary hover:bg-primary-hover text-white text-xs font-semibold shadow-xs disabled:opacity-50 transition-colors cursor-pointer"
                            >
                                <Check class="h-4 w-4" />
                                <span>{{ isEditing ? "Simpan Perubahan" : "Simpan Petugas" }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ─── Modal Detail Profil Petugas (Tampilan Kontras Tinggi & Bersih) ── -->
        <Teleport to="body">
            <div
                v-if="isDetailModalOpen && detailPetugas"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeDetailModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal detail petugas"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeDetailModal"
                ></button>

                <div
                    class="relative z-10 w-full max-w-xl bg-white rounded-2xl shadow-lg border border-slate-200 my-8 overflow-hidden animate-in zoom-in-95 duration-200"
                >
                    <!-- Header Card Detail (Solid Emerald Background & High Contrast) -->
                    <div
                        class="p-6 relative text-white"
                        style="background-color: #065f46; color: #ffffff;"
                    >
                        <button
                            type="button"
                            @click="closeDetailModal"
                            aria-label="Tutup modal detail profil"
                            class="absolute top-4 right-4 p-1.5 rounded-lg text-white hover:bg-black/20 transition-colors cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                        <div class="flex items-center gap-4">
                            <div
                                class="h-14 w-14 rounded-2xl flex items-center justify-center text-2xl font-black text-white shrink-0 shadow-sm"
                                style="background-color: #047857; border: 2px solid #34d399;"
                            >
                                {{ detailPetugas.nama ? detailPetugas.nama.charAt(0).toUpperCase() : 'P' }}
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold truncate text-white">
                                    {{ detailPetugas.nama }}
                                </h2>
                                <p class="text-xs text-emerald-200 font-mono mt-0.5">
                                    NIK: {{ detailPetugas.nik }}
                                </p>
                                <div class="flex items-center gap-2 mt-2 flex-wrap">
                                    <span
                                        v-for="jab in parseJabatanList(detailPetugas.jabatan)"
                                        :key="jab"
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        style="background-color: #047857; color: #ecfdf5; border: 1px solid #10b981;"
                                    >
                                        {{ jab }}
                                    </span>
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold text-slate-900"
                                        style="background-color: #ffffff;"
                                    >
                                        ● {{ detailPetugas.status }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Body Card Detail (Teks Tajam, Kontras Jelas) -->
                    <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto text-xs bg-white text-slate-800">
                        <!-- Jam Kerja Banner -->
                        <div class="p-4 rounded-xl bg-amber-50 border border-amber-300 flex items-start gap-3">
                            <div class="p-2 rounded-lg bg-amber-100 text-amber-800 shrink-0">
                                <Clock class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="font-bold text-amber-900 text-xs">Jadwal Jam Kerja Operasional</p>
                                <p class="text-sm font-extrabold text-amber-950 whitespace-pre-line mt-1">
                                    {{ detailPetugas.jam_kerja }}
                                </p>
                            </div>
                        </div>

                        <!-- Informasi Rekening Payroll -->
                        <div class="p-3.5 rounded-xl bg-emerald-50/60 border border-emerald-200 flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="p-2.5 rounded-lg bg-emerald-100 text-emerald-800 shrink-0">
                                    <CreditCard class="h-5 w-5" />
                                </div>
                                <div class="min-w-0">
                                    <p class="text-[10.5px] font-bold text-emerald-800 uppercase tracking-wider">Rekening Payroll</p>
                                    <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                        <span class="px-2 py-0.5 rounded bg-emerald-200/80 text-emerald-900 font-bold text-xs shrink-0">
                                            {{ detailPetugas.jenis_bank || 'BNI' }}
                                        </span>
                                        <span class="text-sm font-mono font-extrabold text-slate-900 break-all">
                                            {{ detailPetugas.nomor_rekening || '-' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <button
                                v-if="detailPetugas.nomor_rekening"
                                type="button"
                                @click="copyRekening(detailPetugas.nomor_rekening)"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-emerald-300 hover:bg-emerald-100/50 text-emerald-800 text-xs font-semibold shrink-0 transition-colors cursor-pointer"
                                title="Salin Nomor Rekening"
                            >
                                <Check v-if="copiedRekening" class="h-3.5 w-3.5 text-emerald-600" />
                                <Copy v-else class="h-3.5 w-3.5 text-emerald-700" />
                                <span>{{ copiedRekening ? "Tersalin!" : "Salin" }}</span>
                            </button>
                        </div>

                        <!-- Grid Data Pribadi -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <p class="text-slate-500 text-[11px] font-medium">Jenis Kelamin</p>
                                <p class="font-bold text-slate-900 text-xs mt-1">
                                    {{ detailPetugas.jenis_kelamin === 'L' ? 'Laki-Laki' : 'Perempuan' }}
                                </p>
                            </div>

                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <p class="text-slate-500 text-[11px] font-medium">Tempat & Tanggal Lahir</p>
                                <p class="font-bold text-slate-900 text-xs mt-1">
                                    {{ detailPetugas.tempat_lahir }}, {{ formatDateIndo(detailPetugas.tanggal_lahir) }}
                                    <span v-if="detailPetugas.umur" class="text-slate-500 font-normal">({{ detailPetugas.umur }} tahun)</span>
                                </p>
                            </div>

                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <p class="text-slate-500 text-[11px] font-medium">Nomor WhatsApp Resmi</p>
                                <a
                                    :href="`https://wa.me/${detailPetugas.no_telp}`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-bold text-emerald-700 hover:underline text-xs mt-1 flex items-center gap-1 font-mono"
                                >
                                    <Phone class="h-3.5 w-3.5 text-emerald-600" />
                                    <span>+{{ detailPetugas.no_telp }}</span>
                                </a>
                            </div>

                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <p class="text-slate-500 text-[11px] font-medium">Email Aktif</p>
                                <p class="font-bold text-slate-900 text-xs mt-1 truncate" :title="detailPetugas.email">
                                    {{ detailPetugas.email }}
                                </p>
                            </div>

                            <div class="sm:col-span-2 p-3.5 rounded-lg bg-slate-50 border border-slate-200">
                                <p class="text-slate-500 text-[11px] font-medium">Alamat Lengkap Sesuai KTP</p>
                                <p class="font-semibold text-slate-900 text-xs mt-1 leading-relaxed">
                                    {{ detailPetugas.alamat }}
                                </p>
                            </div>
                        </div>

                        <!-- Rincian Finansial -->
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                            <p class="font-bold text-slate-900 text-xs border-b border-slate-200 pb-1.5 flex items-center gap-1.5">
                                <DollarSign class="h-4 w-4 text-emerald-600" />
                                <span>Rincian Finansial & Kompensasi</span>
                            </p>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-600">Gaji Harian BGN:</span>
                                <span class="font-bold text-slate-900">{{ formatRupiah(detailPetugas.gaji_harian_bgn) }} / hari</span>
                            </div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-600">Bonus Harian:</span>
                                <span class="font-bold text-amber-700">{{ formatRupiah(detailPetugas.bonus_harian_mitra) }} / hari</span>
                            </div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-600">Iuran BPJS Ketenagakerjaan:</span>
                                <span class="font-bold text-slate-800">{{ formatRupiah(detailPetugas.iuran_bpjs_tk) }} / bulan</span>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-200 text-xs">
                                <span class="font-semibold text-teal-800">Estimasi Periodik (x10 Hari):</span>
                                <span class="font-bold text-teal-700 text-xs font-mono">
                                    {{ formatRupiah(((detailPetugas.gaji_harian_bgn || 0) + (detailPetugas.bonus_harian_mitra || 0)) * 10) }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between pt-1 border-t border-slate-100 text-xs">
                                <span class="font-semibold text-emerald-800">Estimasi Bulanan Standar BGN (x20 Hari):</span>
                                <span class="font-black text-emerald-700 text-xs font-mono">
                                    {{ formatRupiah(((detailPetugas.gaji_harian_bgn || 0) + (detailPetugas.bonus_harian_mitra || 0)) * 20) }}
                                </span>
                            </div>
                        </div>

                        <div v-if="detailPetugas.keterangan && detailPetugas.keterangan !== '-'" class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                            <p class="text-slate-500 text-[11px] font-medium">Keterangan Tambahan</p>
                            <p class="text-slate-800 font-semibold mt-0.5">
                                {{ detailPetugas.keterangan }}
                            </p>
                        </div>

                        <!-- Footer Action -->
                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-200">
                            <button
                                type="button"
                                @click="closeDetailModal"
                                class="w-full sm:w-auto px-4 py-2 rounded-lg border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                            >
                                Tutup
                            </button>
                            <button
                                type="button"
                                @click="() => { closeDetailModal(); openEditModal(detailPetugas); }"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer shadow-xs"
                            >
                                <Pencil class="h-3.5 w-3.5" />
                                <span>Edit Petugas</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ─── Modal Konfirmasi Hapus ─────────────────────────────────── -->
        <Teleport to="body">
            <div
                v-if="isDeleteModalOpen && deletePetugas"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeDeleteModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal arsip petugas"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closeDeleteModal"
                ></button>

                <div class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-4 animate-in zoom-in-95 duration-200">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                            <AlertTriangle class="h-6 w-6" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                Arsipkan Data Petugas?
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Petugas akan dinonaktifkan &amp; diarsipkan. Jejak presensi, gaji, dan dokumen terdahulu tetap utuh.
                            </p>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                        <p class="font-bold text-slate-900">{{ deletePetugas.nama }}</p>
                        <p class="text-slate-600 text-[11px] font-mono mt-0.5">NIK: {{ deletePetugas.nik }}</p>
                        <p class="text-slate-700 text-[11px] mt-0.5">Jabatan: {{ deletePetugas.jabatan }}</p>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-2">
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
                            @click="executeDelete"
                            :disabled="isDeleting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-xs disabled:opacity-50 transition-colors cursor-pointer"
                        >
                            <Trash2 class="h-4 w-4" />
                            <span>{{ isDeleting ? "Mengarsipkan..." : "Ya, Arsipkan" }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <template v-if="openActionPetugasId && activeActionPetugas">
                <button
                    type="button"
                    aria-label="Tutup menu aksi petugas"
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
                            {{ activeActionPetugas.nama }}
                        </p>
                        <p class="text-[10px] text-slate-600 truncate">
                            {{ activeActionPetugas.jabatan }}
                        </p>
                    </div>

                    <div class="py-1 text-xs">
                        <button
                            type="button"
                            role="menuitem"
                            @click="openDetailModal(activeActionPetugas); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition-colors cursor-pointer text-left"
                        >
                            <Eye class="w-4 h-4 shrink-0 text-slate-600" />
                            <span>Lihat Detail Profil</span>
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            @click="openHistoryModal(activeActionPetugas); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer text-left"
                        >
                            <History class="w-4 h-4 shrink-0 text-indigo-600" />
                            <span>Riwayat Perubahan</span>
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            @click="openEditModal(activeActionPetugas); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer text-left"
                        >
                            <Pencil class="w-4 h-4 shrink-0 text-blue-600" />
                            <span>Edit Data Petugas</span>
                        </button>

                        <button
                            v-if="
                                activeActionPetugas.can_create_account &&
                                !activeActionPetugas.linked_account &&
                                !activeActionPetugas.email_conflict_other_unit
                            "
                            type="button"
                            role="menuitem"
                            @click="openCreateAccountModal(activeActionPetugas); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-emerald-700 hover:bg-emerald-50 transition-colors cursor-pointer text-left"
                        >
                            <UserPlus class="w-4 h-4 shrink-0 text-emerald-600" />
                            <span>Buat Akun &amp; Kirim Email</span>
                        </button>

                        <button
                            v-else-if="
                                activeActionPetugas.can_create_account &&
                                activeActionPetugas.linked_account &&
                                activeActionPetugas.linked_account.is_active &&
                                activeActionPetugas.linked_account.pending_password_setup
                            "
                            type="button"
                            role="menuitem"
                            @click="resendAccountSetupEmail(activeActionPetugas); closeRowActionMenu()"
                            :class="[
                                'w-full flex items-center gap-2.5 px-3 py-2 font-semibold transition-colors cursor-pointer text-left',
                                activeActionPetugas.linked_account.is_setup_expired
                                    ? 'text-rose-700 hover:bg-rose-50'
                                    : 'text-amber-700 hover:bg-amber-50'
                            ]"
                        >
                            <Send class="w-4 h-4 shrink-0" :class="activeActionPetugas.linked_account.is_setup_expired ? 'text-rose-600' : 'text-amber-600'" />
                            <span>{{ activeActionPetugas.linked_account.is_setup_expired ? 'Buat Ulang Tautan Verifikasi' : 'Kirim Ulang Email Sandi' }}</span>
                        </button>

                        <div class="my-1 border-t border-slate-100"></div>

                        <button
                            v-if="!isKepalaSppgPetugas(activeActionPetugas)"
                            type="button"
                            role="menuitem"
                            @click="confirmDelete(activeActionPetugas); closeRowActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer text-left"
                        >
                            <Trash2 class="w-4 h-4 shrink-0 text-rose-700" />
                            <span>Arsipkan Petugas</span>
                        </button>

                        <div
                            v-else
                            class="w-full flex items-center gap-2.5 px-3 py-2 text-[11px] font-medium text-slate-500 bg-slate-50/70 select-none cursor-not-allowed"
                            title="Petugas Kepala SPPG adalah pemilik utama dan tidak dapat diarsipkan"
                        >
                            <Lock class="w-3.5 h-3.5 shrink-0 text-slate-500" />
                            <span>Pemilik Utama (Terkunci)</span>
                        </div>
                    </div>
                </div>
            </template>
        </Teleport>

        <MasterHistoryTimelineModal
            :show="Boolean(historyModalTarget)"
            entity-type="petugas"
            title="Riwayat Perubahan Petugas SPPG"
            :subtitle="historyModalTarget?.nama || ''"
            :histories="historyModalTarget?.histories || []"
            @close="historyModalTarget = null"
        />

        <!-- ─── Modal Buat Akun Login Petugas (Pengawas, Admin & Koordinator) ── -->
        <Teleport to="body">
            <div
                v-if="isAccountModalOpen && accountTargetPetugas"
                role="dialog"
                aria-modal="true"
                aria-labelledby="modal-buat-akun-petugas-title"
                class="fixed inset-0 z-[99992] flex items-center justify-center p-3 sm:p-4 bg-slate-900/50 backdrop-blur-[2px]"
                @click.self="closeCreateAccountModal"
            >
                <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden max-h-[92dvh] flex flex-col">
                    <!-- Header -->
                    <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-start justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="p-2.5 rounded-xl bg-emerald-100 text-emerald-700 shrink-0">
                                <UserPlus class="w-5 h-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 id="modal-buat-akun-petugas-title" class="text-sm font-bold text-slate-900">
                                    Buat Akun Petugas
                                </h3>
                                <p class="text-[11px] text-slate-600">
                                    Role otomatis <span class="font-semibold text-emerald-700">Member</span> sesuai jabatan terdaftar
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeCreateAccountModal"
                            aria-label="Tutup modal buat akun"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Body -->
                    <form @submit.prevent="submitCreateAccount" class="flex-1 flex flex-col min-h-0">
                        <div class="p-5 space-y-4 overflow-y-auto flex-1">
                            <!-- Ringkasan Petugas & Role -->
                            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-medium text-slate-500">Nama Petugas</span>
                                    <span class="text-xs font-bold text-slate-900 text-right">{{ accountTargetPetugas.nama }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-medium text-slate-500">Jabatan Terdaftar</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sky-50 text-sky-800 border border-sky-200">
                                        {{ accountTargetPetugas.jabatan }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-medium text-slate-500">Hak Akses (Role)</span>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <UserCheck class="w-3 h-3" />
                                        Member
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/80">
                                    <span class="text-[11px] font-medium text-slate-500">Email Login</span>
                                    <span
                                        v-if="accountTargetPetugas.email"
                                        class="text-xs font-mono font-semibold text-slate-800 truncate max-w-[220px]"
                                        :title="accountTargetPetugas.email"
                                    >
                                        {{ accountTargetPetugas.email }}
                                    </span>
                                    <span v-else class="text-[11px] font-semibold text-rose-600">
                                        Belum diisi
                                    </span>
                                </div>
                            </div>

                            <!-- Pengaturan Batas Waktu Verifikasi -->
                            <div class="rounded-xl border border-slate-200 bg-white p-3.5 space-y-1.5">
                                <label
                                    for="account-expiry-hours"
                                    class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider"
                                >
                                    Batas Waktu Verifikasi Tautan
                                </label>
                                <select
                                    id="account-expiry-hours"
                                    v-model.number="accountForm.expiry_hours"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 outline-none"
                                >
                                    <option :value="1">1 Jam</option>
                                    <option :value="6">6 Jam</option>
                                    <option :value="12">12 Jam</option>
                                    <option :value="24">24 Jam (1 Hari)</option>
                                    <option :value="48">48 Jam (2 Hari)</option>
                                    <option :value="72">72 Jam (3 Hari - Default)</option>
                                    <option :value="168">168 Jam (7 Hari)</option>
                                </select>
                                <p class="text-[11px] text-slate-500">
                                    Jika tautan melewati batas waktu ini sebelum kata sandi dibuat, status akan menjadi <span class="font-semibold text-rose-600">Verifikasi Kedaluwarsa</span> dan tautan dapat dibuat ulang.
                                </p>
                            </div>

                            <!-- Kondisi Belum Ada Email -->
                            <div
                                v-if="!accountTargetPetugas.email"
                                class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 space-y-2.5 text-xs text-amber-900"
                            >
                                <div class="flex items-start gap-2">
                                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                    <p class="leading-relaxed">
                                        Petugas ini belum memiliki email terdaftar. Silakan isi alamat email aktif pada data petugas terlebih dahulu untuk membuat akun login.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="openEditEmailForAccount"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                    <span>Edit Email Petugas Sekarang</span>
                                </button>
                            </div>

                            <!-- Kondisi Email Konflik dengan Akun Lain -->
                            <div
                                v-else-if="accountTargetPetugas.email_conflict_other_unit"
                                class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 space-y-2.5 text-xs text-rose-900"
                            >
                                <div class="flex items-start gap-2">
                                    <AlertCircle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                                    <p class="leading-relaxed">
                                        Email <span class="font-mono font-bold">{{ accountTargetPetugas.email }}</span> sudah digunakan oleh akun lain di sistem. Gunakan email lain yang belum terdaftar.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="openEditEmailForAccount"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                    <span>Ubah Email Petugas</span>
                                </button>
                            </div>

                            <!-- Penjelasan Alur Kirim Email Buat Kata Sandi -->
                            <template v-else>
                                <div class="rounded-xl bg-emerald-50/70 border border-emerald-200 px-3.5 py-3 space-y-1.5 text-xs text-emerald-950">
                                    <p class="font-bold flex items-center gap-1.5 text-emerald-800">
                                        <Send class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        <span>Aktivasi Mandiri via Email</span>
                                    </p>
                                    <p class="text-[11px] leading-relaxed text-emerald-900">
                                        Akun <span class="font-semibold">Member</span> akan dibuat tanpa kata sandi awal. Sistem langsung mengirimkan email ke <span class="font-mono font-semibold">{{ accountTargetPetugas.email }}</span> berisi tombol <span class="font-bold">Buat Kata Sandi</span>. Setelah petugas menetapkan kata sandinya lewat tautan tersebut, petugas akan langsung masuk ke SIPEGE.
                                    </p>
                                </div>

                                <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-[11px] text-slate-600 leading-relaxed">
                                    Tautan pembuatan kata sandi berlaku selama 72 jam dan hanya dapat digunakan satu kali. Anda dapat mengirim ulang email bila diperlukan.
                                </div>
                            </template>
                        </div>

                        <!-- Footer -->
                        <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 shrink-0">
                            <button
                                type="button"
                                @click="closeCreateAccountModal"
                                class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                v-if="accountTargetPetugas.email && !accountTargetPetugas.email_conflict_other_unit"
                                type="submit"
                                :disabled="accountForm.processing"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer"
                            >
                                <Send class="w-4 h-4" />
                                <span>{{ accountForm.processing ? 'Membuat & Mengirim Email...' : 'Buat Akun & Kirim Email' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <DataMasterExcelModal
            :show="isImportExcelOpen"
            title="Import &amp; Sinkronisasi Daftar Petugas"
            subtitle="Unggah file Excel petugas lengkap (identitas, kontak, jabatan, rekening bank, gaji &amp; status)."
            :template-url="route('petugas.template-excel')"
            :import-url="route('petugas.import-excel')"
            :supports-history="true"
            :notes="[
                'Kunci utama sinkronisasi (Upsert) adalah NIK pada Unit SPPG ini.',
                'Kolom Tanggal Lahir menggunakan format YYYY-MM-DD (misal: 1995-08-17).',
                'Mendukung jabatan tunggal atau multi-jabatan dipisah koma.'
            ]"
            @close="isImportExcelOpen = false"
        />
    </AppLayout>
</template>
