<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { router, Link } from "@inertiajs/vue3";
import { useToast } from "@/Services/toast";
import Modal from "@/Components/Modal.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import BuktiTransaksiUploader from "@/Components/Keuangan/BuktiTransaksiUploader.vue";
import { useModalFormGuard } from "@/Composables/useModalFormGuard";
import { KEUANGAN_KATEGORI_LIST, KEUANGAN_OPERASIONAL_SUB_LIST, getBuktiSlotsForKategori } from "@/Services/keuanganBuktiConfig";
import {
    SlidersHorizontal,
    Plus,
    Search,
    Lock,
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    ArrowDownLeft,
    ArrowUpRight,
    TrendingUp,
    TrendingDown,
    Wallet,
    RotateCcw,
    Edit3,
    Trash2,
    Calendar,
    ChevronDown,
    Info,
    FileSpreadsheet,
    FileText,
} from "lucide-vue-next";

const props = defineProps({
    saldoAwal: {
        type: Object,
        default: null,
    },
    penyesuaianList: {
        type: Array,
        default: () => [],
    },
    periodes: {
        type: Array,
        default: () => [],
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    formatRupiah: {
        type: Function,
        default: (val) => {
            const num = Number(val) || 0;
            return new Intl.NumberFormat("id-ID", {
                style: "currency",
                currency: "IDR",
                minimumFractionDigits: 0,
                maximumFractionDigits: 0,
            }).format(num);
        },
    },
    formatTanggalIndo: {
        type: Function,
        default: (dateStr) => {
            if (!dateStr) return "-";
            try {
                const date = new Date(dateStr);
                return new Intl.DateTimeFormat("id-ID", {
                    day: "numeric",
                    month: "short",
                    year: "numeric",
                }).format(date);
            } catch {
                return dateStr;
            }
        },
    },
});

// Helper Tanggal Hari Ini
const getTodayStr = () => {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, "0");
    const day = String(today.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
};

// Pilihan Jenis Penyesuaian disamakan dengan Kategori Transaksi
const DAFTAR_JENIS_PENYESUAIAN = KEUANGAN_KATEGORI_LIST;

// ─── FILTER TANGGAL & URL SYNC ───────────────────────────────────────────────
function getInitialFilterState() {
    const today = getTodayStr();
    if (typeof window === "undefined") {
        return {
            mode: "hari_ini",
            start: today,
            end: today,
            periodeId: "",
            isAllTime: false,
            arah: "semua",
            jenis: "semua",
            search: "",
        };
    }

    const params = new URLSearchParams(window.location.search);
    const urlMode = params.get("mode");
    const urlPeriodeId = params.get("periode_id");
    const urlTanggalMulai = params.get("tanggal_mulai");
    const urlTanggalSelesai = params.get("tanggal_selesai");
    const urlIsAllTime = params.get("is_all_time") === "1" || params.get("is_all_time") === "true";
    const urlArah = params.get("arah");
    const urlJenis = params.get("jenis");
    const urlSearch = params.get("search") || params.get("cari");

    let resolvedMode = "hari_ini";
    let resolvedStart = today;
    let resolvedEnd = today;
    let resolvedPeriodeId = "";
    let resolvedIsAllTime = false;

    if (urlIsAllTime || urlMode === "semua" || urlMode === "all") {
        resolvedIsAllTime = true;
        resolvedMode = "semua";
    } else if (urlMode || urlTanggalMulai || urlTanggalSelesai || urlPeriodeId) {
        const m = (urlMode || "").toLowerCase();
        if (m === "periode" || m === "periodik" || urlPeriodeId) {
            resolvedMode = "periode";
            resolvedPeriodeId = urlPeriodeId || "";
            resolvedStart = urlTanggalMulai || "";
            resolvedEnd = urlTanggalSelesai || resolvedStart || "";

            if ((!resolvedStart || !resolvedEnd) && resolvedPeriodeId && props.periodes) {
                const foundP = props.periodes.find((p) => String(p.id) === String(resolvedPeriodeId));
                if (foundP && foundP.tanggal_mulai && foundP.tanggal_selesai) {
                    resolvedStart = String(foundP.tanggal_mulai).substring(0, 10);
                    resolvedEnd = String(foundP.tanggal_selesai).substring(0, 10);
                }
            }
        } else if (m === "rentang" || m === "range" || m === "custom") {
            resolvedMode = "rentang";
            resolvedStart = urlTanggalMulai || today;
            resolvedEnd = urlTanggalSelesai || resolvedStart || today;
        } else {
            resolvedMode = "hari_ini";
            resolvedStart = urlTanggalMulai || today;
            resolvedEnd = urlTanggalSelesai || resolvedStart || today;
        }
    }

    return {
        mode: resolvedMode,
        start: resolvedStart,
        end: resolvedEnd,
        periodeId: resolvedPeriodeId,
        isAllTime: resolvedIsAllTime,
        arah: urlArah || "semua",
        jenis: urlJenis || "semua",
        search: urlSearch || "",
    };
}

const initialFilters = getInitialFilterState();

// State Filter Waktu
const filterStartDate = ref(initialFilters.start);
const filterEndDate = ref(initialFilters.end);
const filterDateMode = ref(initialFilters.mode);
const filterPeriodeId = ref(initialFilters.periodeId);
const isFilterAllTime = ref(initialFilters.isAllTime);

// State Filter Lainnya
const arahFilter = ref(initialFilters.arah); // 'semua', 'masuk', 'keluar'
const jenisFilter = ref(initialFilters.jenis); // 'semua' | DAFTAR_JENIS_PENYESUAIAN
const metodeFilter = ref("semua"); // 'semua', 'Kas Bank', 'Petty Cash'
const searchQuery = ref(initialFilters.search);

function formatMetodeBayarPenyesuaian(item) {
    if (!item) return "Kas Bank";
    const raw = String(item.metode_bayar || "").trim();
    if (raw) {
        const m = raw.toLowerCase();
        if (m.includes("petty") || m.includes("kecil")) return "Petty Cash";
        return "Kas Bank";
    }
    if (item.jenis === "Petty Cash") return "Petty Cash";
    return "Kas Bank";
}

let isInitialMount = true;

function syncFilterToUrl() {
    if (typeof window === "undefined") return;
    if (isInitialMount && !window.location.search) return;

    const params = new URLSearchParams();

    if (isFilterAllTime.value) {
        params.set("mode", "semua");
        params.set("is_all_time", "1");
    } else {
        const normMode =
            filterDateMode.value === "today" || filterDateMode.value === "hari_ini"
                ? "hari_ini"
                : filterDateMode.value;

        if (normMode) params.set("mode", normMode);

        if (normMode === "periode" && filterPeriodeId.value && filterPeriodeId.value !== "all") {
            params.set("periode_id", String(filterPeriodeId.value));
        }

        if (filterStartDate.value) params.set("tanggal_mulai", filterStartDate.value);
        if (filterEndDate.value) params.set("tanggal_selesai", filterEndDate.value);
    }

    if (arahFilter.value && arahFilter.value !== "semua") {
        params.set("arah", arahFilter.value);
    }

    if (jenisFilter.value && jenisFilter.value !== "semua") {
        params.set("jenis", jenisFilter.value);
    }

    if (searchQuery.value && searchQuery.value.trim() !== "") {
        params.set("search", searchQuery.value.trim());
    }

    const currentQuery = window.location.search.replace(/^\?/, "");
    const newQuery = params.toString();

    if (currentQuery === newQuery) return;

    const newUrl = `${window.location.pathname}${newQuery ? `?${newQuery}` : ""}`;
    window.history.replaceState({}, "", newUrl);
}

function handleDateFilterChange(payload) {
    if (!payload) return;
    isInitialMount = false;
    filterStartDate.value = payload.start || payload.startDate || "";
    filterEndDate.value = payload.end || payload.endDate || "";
    filterDateMode.value = payload.mode || "hari_ini";
    filterPeriodeId.value = payload.periodeId !== undefined && payload.periodeId !== null ? String(payload.periodeId) : "";
    isFilterAllTime.value = Boolean(payload.isAllTime);
    syncFilterToUrl();
}

watch(arahFilter, () => {
    isInitialMount = false;
    syncFilterToUrl();
});

watch(jenisFilter, () => {
    isInitialMount = false;
    syncFilterToUrl();
});

let searchDebounceTimer = null;
watch(searchQuery, () => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        isInitialMount = false;
        syncFilterToUrl();
    }, 250);
});

function resetFilters() {
    isInitialMount = false;
    searchQuery.value = "";
    arahFilter.value = "semua";
    jenisFilter.value = "semua";
    metodeFilter.value = "semua";
    filterStartDate.value = getTodayStr();
    filterEndDate.value = getTodayStr();
    filterDateMode.value = "hari_ini";
    filterPeriodeId.value = "";
    isFilterAllTime.value = false;
    syncFilterToUrl();
}

function handlePopState() {
    const s = getInitialFilterState();
    filterStartDate.value = s.start;
    filterEndDate.value = s.end;
    filterDateMode.value = s.mode;
    filterPeriodeId.value = s.periodeId;
    isFilterAllTime.value = s.isAllTime;
    arahFilter.value = s.arah;
    jenisFilter.value = s.jenis;
    searchQuery.value = s.search;
}

onMounted(() => {
    window.addEventListener("popstate", handlePopState);
});

onUnmounted(() => {
    window.removeEventListener("popstate", handlePopState);
});

// ─── STATE SALDO AWAL (DAPAT DIATUR, DIUBAH, ATAU DITARIK KEMBALI) ───────────
const showSaldoAwalConfirmModal = ref(false);
const isSubmittingSaldoAwal = ref(false);

const saldoAwalForm = ref({
    tanggal: getTodayStr(),
    nominal: "",
    nominalDisplay: "",
    keterangan: "Saldo Awal Kas / Bank Unit SPPG",
});

function onSaldoAwalNominalInput(e) {
    let raw = e.target.value.replace(/[^0-9]/g, "");
    if (!raw) {
        saldoAwalForm.value.nominal = "";
        saldoAwalForm.value.nominalDisplay = "";
        return;
    }
    const num = parseInt(raw, 10);
    saldoAwalForm.value.nominal = num;
    saldoAwalForm.value.nominalDisplay = "Rp " + num.toLocaleString("id-ID");
}

const toast = useToast();

function openSaldoAwalConfirm() {
    if (!saldoAwalForm.value.nominal || Number(saldoAwalForm.value.nominal) < 0) {
        toast.error("Silakan masukkan nominal saldo awal yang valid.");
        return;
    }
    showSaldoAwalConfirmModal.value = true;
}

function submitSaldoAwal() {
    isSubmittingSaldoAwal.value = true;
    router.post(
        route("keuangan.saldo-awal.store"),
        {
            tanggal: saldoAwalForm.value.tanggal,
            nominal: saldoAwalForm.value.nominal,
            keterangan: saldoAwalForm.value.keterangan,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSaldoAwalConfirmModal.value = false;
                isSubmittingSaldoAwal.value = false;
            },
            onError: () => {
                isSubmittingSaldoAwal.value = false;
            },
        }
    );
}

// Modal Ubah Saldo Awal
const showEditSaldoAwalModal = ref(false);
const isSubmittingEditSaldoAwal = ref(false);
const editSaldoAwalForm = ref({
    tanggal: "",
    nominal: "",
    nominalDisplay: "",
    keterangan: "",
});

function openEditSaldoAwal() {
    if (!props.saldoAwal) return;
    const nom = Number(props.saldoAwal.nominal) || 0;
    editSaldoAwalForm.value = {
        tanggal: props.saldoAwal.tanggal || getTodayStr(),
        nominal: nom,
        nominalDisplay: "Rp " + nom.toLocaleString("id-ID"),
        keterangan: props.saldoAwal.keterangan || "Saldo Awal Kas / Bank Unit SPPG",
    };
    showEditSaldoAwalModal.value = true;
}

function onEditSaldoAwalNominalInput(e) {
    let raw = e.target.value.replace(/[^0-9]/g, "");
    if (!raw) {
        editSaldoAwalForm.value.nominal = "";
        editSaldoAwalForm.value.nominalDisplay = "";
        return;
    }
    const num = parseInt(raw, 10);
    editSaldoAwalForm.value.nominal = num;
    editSaldoAwalForm.value.nominalDisplay = "Rp " + num.toLocaleString("id-ID");
}

function submitUpdateSaldoAwal() {
    if (editSaldoAwalForm.value.nominal === "" || Number(editSaldoAwalForm.value.nominal) < 0) {
        toast.error("Silakan masukkan nominal saldo awal yang valid.");
        return;
    }
    isSubmittingEditSaldoAwal.value = true;
    router.put(
        route("keuangan.saldo-awal.update"),
        {
            tanggal: editSaldoAwalForm.value.tanggal,
            nominal: editSaldoAwalForm.value.nominal,
            keterangan: editSaldoAwalForm.value.keterangan,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showEditSaldoAwalModal.value = false;
                isSubmittingEditSaldoAwal.value = false;
            },
            onError: () => {
                isSubmittingEditSaldoAwal.value = false;
            },
        }
    );
}

// Modal Tarik / Reset Saldo Awal
const showTarikSaldoAwalModal = ref(false);
const isSubmittingTarikSaldoAwal = ref(false);

function confirmTarikSaldoAwal() {
    showTarikSaldoAwalModal.value = true;
}

function executeTarikSaldoAwal() {
    isSubmittingTarikSaldoAwal.value = true;
    router.delete(route("keuangan.saldo-awal.destroy"), {
        preserveScroll: true,
        onSuccess: () => {
            showTarikSaldoAwalModal.value = false;
            isSubmittingTarikSaldoAwal.value = false;
        },
        onError: () => {
            isSubmittingTarikSaldoAwal.value = false;
        },
    });
}

// ─── STATE PENYESUAIAN KEUANGAN (MASUK & KELUAR) ──────────────────────────────
const showModalPenyesuaian = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const isSubmittingPenyesuaian = ref(false);

const formPenyesuaian = ref({
    tanggal: getTodayStr(),
    arah: "keluar", // 'masuk' atau 'keluar'
    jenis: "Bahan Baku",
    sub_jenis: "",
    jumlah: "",
    jumlahDisplay: "",
    alasan: "",
});
const buktiPenyesuaian = ref({});

const {
    showDiscardModal: showDiscardPenyesuaianModal,
    attemptClose: attemptClosePenyesuaian,
    cancelDiscard: cancelDiscardPenyesuaian,
    confirmDiscard: confirmDiscardPenyesuaian,
} = useModalFormGuard({
    isActive: () => showModalPenyesuaian.value,
    isDirty: () => {
        if (!showModalPenyesuaian.value) return false;
        const f = formPenyesuaian.value;
        return Boolean(
            f.jumlah ||
            String(f.alasan || "").trim() ||
            Object.values(buktiPenyesuaian.value || {}).some((s) => Boolean(s?.file || s?.remove))
        );
    },
    onConfirmClose: () => {
        showModalPenyesuaian.value = false;
    },
});

function buildBuktiStateFromExisting(existingObj) {
    const out = {};
    if (existingObj && typeof existingObj === "object") {
        Object.entries(existingObj).forEach(([k, v]) => {
            if (v && v.uuid) {
                out[k] = { file: null, existing: v, remove: false, previewUrl: "" };
            }
        });
    }
    return out;
}

const formattedJumlah = computed({
    get() {
        const val = formPenyesuaian.value.jumlah;
        if (val === "" || val === null || val === undefined) {
            return "";
        }
        const num = Math.round(Number(val) || 0);
        return num > 0 ? num.toLocaleString("id-ID") : (num === 0 ? "0" : "");
    },
    set(val) {
        if (!val) {
            formPenyesuaian.value.jumlah = "";
            return;
        }
        const clean = String(val).replace(/\D/g, "");
        formPenyesuaian.value.jumlah = clean ? parseInt(clean, 10) : "";
    },
});

function onJumlahInputForceNumeric(e) {
    const clean = String(e.target.value || "").replace(/\D/g, "");
    formPenyesuaian.value.jumlah = clean ? parseInt(clean, 10) : "";
    e.target.value = formattedJumlah.value;
}

function openTambahPenyesuaian() {
    isEditing.value = false;
    editingId.value = null;
    formPenyesuaian.value = {
        tanggal: "",
        arah: "",
        jenis: "",
        sub_jenis: "",
        metode_bayar: "Kas Bank",
        jumlah: "",
        jumlahDisplay: "",
        alasan: "",
    };
    buktiPenyesuaian.value = {};
    showModalPenyesuaian.value = true;
}

function openEditPenyesuaian(item) {
    isEditing.value = true;
    editingId.value = item.id;
    const num = Number(item.jumlah) || 0;
    let parsedSubJenis = "";
    let cleanAlasan = item.alasan || "";
    let mappedJenis = item.jenis || "Bahan Baku";
    if (mappedJenis === "Petty Cash") {
        mappedJenis = "Operasional";
        parsedSubJenis = "Petty Cash";
    } else if (mappedJenis === "Operasional") {
        const m = cleanAlasan.match(/^\[([^\]]+)\]\s*(.*)$/s);
        if (m && KEUANGAN_OPERASIONAL_SUB_LIST.includes(m[1])) {
            parsedSubJenis = m[1];
            cleanAlasan = m[2] || "";
        }
    }
    formPenyesuaian.value = {
        tanggal: item.tanggal || getTodayStr(),
        arah: item.arah || "keluar",
        jenis: mappedJenis,
        sub_jenis: parsedSubJenis,
        metode_bayar: (() => {
            const m = String(item.metode_bayar || "").toLowerCase();
            if (m.includes("kecil") || m.includes("petty")) return "Petty Cash";
            return "Kas Bank";
        })(),
        jumlah: num,
        jumlahDisplay: num ? "Rp " + num.toLocaleString("id-ID") : "",
        alasan: cleanAlasan,
    };
    buktiPenyesuaian.value = buildBuktiStateFromExisting(item.bukti_dokumen);
    showModalPenyesuaian.value = true;
}

function submitPenyesuaian() {
    if (!formPenyesuaian.value.tanggal) {
        toast.error("Tanggal wajib diisi.");
        return;
    }
    if (!["masuk", "keluar"].includes(formPenyesuaian.value.arah)) {
        toast.error("Arah penyesuaian wajib dipilih (Uang Masuk atau Uang Keluar).");
        return;
    }
    if (!formPenyesuaian.value.jenis) {
        toast.error("Jenis penyesuaian wajib dipilih.");
        return;
    }
    if (formPenyesuaian.value.jenis === "Operasional" && !formPenyesuaian.value.sub_jenis) {
        toast.error("Jenis operasional wajib dipilih.");
        return;
    }
    if (!formPenyesuaian.value.jumlah || Number(formPenyesuaian.value.jumlah) <= 0) {
        toast.error("Jumlah nominal wajib diisi dan lebih dari 0.");
        return;
    }
    if (!formPenyesuaian.value.alasan || !formPenyesuaian.value.alasan.trim()) {
        toast.error("Alasan penyesuaian wajib diisi.");
        return;
    }

    const requiredSlots = getBuktiSlotsForKategori("Penyesuaian Kas").filter((s) => !s.optional);
    for (const slot of requiredSlots) {
        const st = buktiPenyesuaian.value?.[slot.key];
        const hasFile = Boolean(st?.file || (st?.existing && !st?.remove));
        if (!hasFile) {
            toast.error(`Bukti "${slot.label}" wajib diunggah (PDF maks. 100 KB).`);
            return;
        }
    }

    isSubmittingPenyesuaian.value = true;

    const formData = new FormData();
    formData.append("tanggal", formPenyesuaian.value.tanggal);
    formData.append("arah", formPenyesuaian.value.arah);
    formData.append("jenis", formPenyesuaian.value.jenis);
    formData.append("metode_bayar", formPenyesuaian.value.metode_bayar || "Kas Bank");
    formData.append("jumlah", String(formPenyesuaian.value.jumlah));
    const finalAlasan =
        formPenyesuaian.value.jenis === "Operasional" && formPenyesuaian.value.sub_jenis
            ? `[${formPenyesuaian.value.sub_jenis}] ${formPenyesuaian.value.alasan.trim()}`
            : formPenyesuaian.value.alasan.trim();
    formData.append("alasan", finalAlasan);

    Object.entries(buktiPenyesuaian.value || {}).forEach(([slotKey, slotVal]) => {
        if (slotVal?.file) {
            formData.append(`bukti_files[${slotKey}]`, slotVal.file);
        } else if (slotVal?.remove) {
            formData.append("bukti_remove[]", slotKey);
        }
    });

    if (isEditing.value && editingId.value) {
        formData.append("_method", "put");
        router.post(route("keuangan.penyesuaian.update", editingId.value), formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                showModalPenyesuaian.value = false;
                isSubmittingPenyesuaian.value = false;
            },
            onError: () => {
                isSubmittingPenyesuaian.value = false;
            },
        });
    } else {
        router.post(route("keuangan.penyesuaian.store"), formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                showModalPenyesuaian.value = false;
                isSubmittingPenyesuaian.value = false;
            },
            onError: () => {
                isSubmittingPenyesuaian.value = false;
            },
        });
    }
}

// ─── MODAL HAPUS PENYESUAIAN ─────────────────────────────────────────────────
const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

function confirmDelete(item) {
    itemToDelete.value = item;
    showDeleteModal.value = true;
}

function executeDelete() {
    if (!itemToDelete.value) return;
    isDeleting.value = true;
    router.delete(route("keuangan.penyesuaian.destroy", itemToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            itemToDelete.value = null;
            isDeleting.value = false;
        },
        onError: () => {
            isDeleting.value = false;
        },
    });
}

// ─── COMPUTED DATA FILTERED & STATS ──────────────────────────────────────────
// Saring berdasarkan tanggal/periode
const dateFilteredList = computed(() => {
    return (props.penyesuaianList || []).filter((item) => {
        if (!isFilterAllTime.value) {
            const tgl = String(item.tanggal || "").substring(0, 10);
            if (tgl) {
                if (filterStartDate.value && tgl < filterStartDate.value) return false;
                if (filterEndDate.value && tgl > filterEndDate.value) return false;
            }
        }
        return true;
    });
});

// Saring akhir (Tanggal + Arah + Jenis + Search)
const finalFilteredList = computed(() => {
    return dateFilteredList.value.filter((item) => {
        if (arahFilter.value !== "semua" && item.arah !== arahFilter.value) {
            return false;
        }

        if (jenisFilter.value !== "semua" && item.jenis !== jenisFilter.value) {
            return false;
        }

        if (metodeFilter.value !== "semua" && formatMetodeBayarPenyesuaian(item) !== metodeFilter.value) {
            return false;
        }

        if (searchQuery.value && searchQuery.value.trim() !== "") {
            const q = searchQuery.value.toLowerCase().trim();
            const no = (item.nomor_penyesuaian || "").toLowerCase();
            const jenis = (item.jenis || "").toLowerCase();
            const alasan = (item.alasan || "").toLowerCase();
            const user = (item.user_name || "").toLowerCase();
            return no.includes(q) || jenis.includes(q) || alasan.includes(q) || user.includes(q);
        }

        return true;
    });
});

// KPI Summary
const nominalSaldoAwal = computed(() => {
    return props.saldoAwal ? Number(props.saldoAwal.nominal) || 0 : 0;
});

const totalMasuk = computed(() => {
    const list = dateFilteredList.value.filter((it) => it.arah === "masuk");
    return {
        nominal: list.reduce((sum, it) => sum + (Number(it.jumlah) || 0), 0),
        count: list.length,
    };
});

const totalKeluar = computed(() => {
    const list = dateFilteredList.value.filter((it) => it.arah === "keluar");
    return {
        nominal: list.reduce((sum, it) => sum + (Number(it.jumlah) || 0), 0),
        count: list.length,
    };
});

const netPenyesuaian = computed(() => {
    return totalMasuk.value.nominal - totalKeluar.value.nominal;
});

const totalSaldoBerjalan = computed(() => {
    return nominalSaldoAwal.value + netPenyesuaian.value;
});
</script>

<template>
    <div class="space-y-6">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
            <div class="flex items-center gap-3.5">
                <div class="h-11 w-11 rounded-2xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200 shadow-2xs">
                    <Wallet class="h-5 w-5" aria-hidden="true" />
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-xs sm:text-sm font-bold text-slate-900">Saldo Awal Kas / Bank:</h1>
                        <span class="text-base sm:text-lg font-bold text-emerald-700 font-mono tabular-nums">{{ formatRupiah(props.saldoAwal?.nominal) }}</span>
                        <span v-if="props.saldoAwal" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300">
                            <CheckCircle2 class="h-3 w-3 text-emerald-700" aria-hidden="true" /> Ditetapkan
                        </span>
                        <span v-else class="px-2 py-0.5 rounded-md text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-300">
                            Belum Ditetapkan
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Fitur kelola Saldo Awal kini dikelola terpusat di menu <strong class="text-slate-800">Kas & Bank &gt; Saldo Awal</strong>. Halaman ini khusus untuk penyesuaian koreksi saldo.
                    </p>
                </div>
            </div>
            <Link
                :href="route('kas-bank.saldo-awal')"
                class="inline-flex items-center justify-center gap-1.5 h-10 px-4 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold rounded-xl transition-colors shadow-2xs cursor-pointer shrink-0"
            >
                <span>Kelola di Kas & Bank</span>
                <ArrowUpRight class="h-4 w-4 text-slate-600" aria-hidden="true" />
            </Link>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-5 rounded-2xl border border-slate-200 bg-white shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-600">Saldo Awal</span>
                    <div class="h-8 w-8 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
                        <Lock class="h-4 w-4" aria-hidden="true" />
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-xl font-bold text-slate-900 font-mono tabular-nums">
                        {{ formatRupiah(nominalSaldoAwal) }}
                    </div>
                    <span class="text-xs text-slate-600 font-medium">
                        {{ props.saldoAwal ? 'Telah Ditetapkan' : 'Belum Ditetapkan' }}
                    </span>
                </div>
            </div>

            <div class="p-5 rounded-2xl border border-emerald-200 bg-white shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-emerald-800">Penyesuaian Masuk (+)</span>
                    <div class="h-8 w-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                        <TrendingUp class="h-4 w-4" aria-hidden="true" />
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-xl font-bold text-emerald-700 font-mono tabular-nums">
                        {{ formatRupiah(totalMasuk.nominal) }}
                    </div>
                    <span class="text-xs text-slate-600 font-medium">
                        {{ totalMasuk.count }} Catatan Uang Masuk
                    </span>
                </div>
            </div>

            <div class="p-5 rounded-2xl border border-rose-200 bg-white shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-rose-800">Penyesuaian Keluar (-)</span>
                    <div class="h-8 w-8 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center">
                        <TrendingDown class="h-4 w-4" aria-hidden="true" />
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-xl font-bold text-rose-700 font-mono tabular-nums">
                        {{ formatRupiah(totalKeluar.nominal) }}
                    </div>
                    <span class="text-xs text-slate-600 font-medium">
                        {{ totalKeluar.count }} Catatan Uang Keluar
                    </span>
                </div>
            </div>

            <div class="p-5 rounded-2xl border border-blue-200 bg-white shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-blue-800">Saldo Akhir Penyesuaian</span>
                    <div class="h-8 w-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center">
                        <Wallet class="h-4 w-4" aria-hidden="true" />
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-xl font-bold text-blue-900 font-mono tabular-nums">
                        {{ formatRupiah(totalSaldoBerjalan) }}
                    </div>
                    <span class="text-xs font-semibold tabular-nums" :class="netPenyesuaian >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                        Net: {{ netPenyesuaian >= 0 ? '+' : '' }}{{ formatRupiah(netPenyesuaian) }}
                    </span>
                </div>
            </div>
        </div>

        <!-- ─── SECTION 3: FILTER WAKTU (PERIODDATEFILTERBAR & URL SYNC) ────────── -->
        <PeriodDateFilterBar
            v-model:startDate="filterStartDate"
            v-model:endDate="filterEndDate"
            v-model:mode="filterDateMode"
            v-model:periodeId="filterPeriodeId"
            v-model:isAllTime="isFilterAllTime"
            :periodes="periodes"
            @change="handleDateFilterChange"
        />

        <!-- ─── SECTION 4: TOOLBAR (FILTER ARAH, JENIS, SEARCH, TOMBOL TAMBAH) ─── -->
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <!-- Filter Arah & Jenis -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Filter Arah (Semua, Masuk, Keluar) -->
                <div class="grid grid-cols-3 sm:inline-flex items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200/80 shadow-2xs w-full sm:w-auto">
                    <button
                        type="button"
                        @click="arahFilter = 'semua'"
                        class="h-8 px-2 sm:px-3 rounded-lg text-[11px] sm:text-xs font-bold transition-colors cursor-pointer flex items-center justify-center whitespace-nowrap"
                        :class="[
                            arahFilter === 'semua'
                                ? 'bg-white text-slate-900 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900'
                        ]"
                    >
                        Semua Arah
                    </button>
                    <button
                        type="button"
                        @click="arahFilter = 'masuk'"
                        class="h-8 px-2 sm:px-3 rounded-lg text-[11px] sm:text-xs font-bold transition-colors cursor-pointer flex items-center gap-1 justify-center whitespace-nowrap"
                        :class="[
                            arahFilter === 'masuk'
                                ? 'bg-emerald-700 text-white shadow-xs'
                                : 'text-slate-600 hover:text-emerald-800'
                        ]"
                    >
                        <ArrowDownLeft class="hidden sm:block h-3 w-3 shrink-0" aria-hidden="true" />
                        <span>Uang Masuk</span>
                    </button>
                    <button
                        type="button"
                        @click="arahFilter = 'keluar'"
                        class="h-8 px-2 sm:px-3 rounded-lg text-[11px] sm:text-xs font-bold transition-colors cursor-pointer flex items-center gap-1 justify-center whitespace-nowrap"
                        :class="[
                            arahFilter === 'keluar'
                                ? 'bg-rose-700 text-white shadow-xs'
                                : 'text-slate-600 hover:text-rose-800'
                        ]"
                    >
                        <ArrowUpRight class="hidden sm:block h-3 w-3 shrink-0" aria-hidden="true" />
                        <span>Uang Keluar</span>
                    </button>
                </div>

                <div class="relative">
                    <label class="sr-only" for="filter-jenis-penyesuaian">Filter jenis penyesuaian</label>
                    <select
                        id="filter-jenis-penyesuaian"
                        v-model="jenisFilter"
                        class="h-10 pl-3 pr-8 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 cursor-pointer appearance-none shadow-2xs"
                    >
                        <option value="semua">Semua Jenis</option>
                        <option v-for="j in DAFTAR_JENIS_PENYESUAIAN" :key="j" :value="j">
                            {{ j }}
                        </option>
                    </select>
                    <ChevronDown class="h-3.5 w-3.5 text-slate-600 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                </div>

                <div class="relative">
                    <label class="sr-only" for="filter-metode-penyesuaian">Filter metode pembayaran</label>
                    <select
                        id="filter-metode-penyesuaian"
                        v-model="metodeFilter"
                        class="h-10 pl-3 pr-8 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 cursor-pointer appearance-none shadow-2xs"
                    >
                        <option value="semua">Semua Metode</option>
                        <option value="Kas Bank">Kas Bank</option>
                        <option value="Petty Cash">Petty Cash</option>
                    </select>
                    <ChevronDown class="h-3.5 w-3.5 text-slate-600 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                </div>

                <button
                    v-if="arahFilter !== 'semua' || jenisFilter !== 'semua' || metodeFilter !== 'semua' || searchQuery"
                    type="button"
                    @click="resetFilters"
                    class="h-10 px-3 text-xs font-bold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors flex items-center gap-1 cursor-pointer"
                    title="Reset Filter"
                >
                    <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Reset</span>
                </button>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center gap-2 w-full sm:w-auto">
                <div class="relative w-full sm:w-64">
                    <Search class="h-3.5 w-3.5 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                    <label class="sr-only" for="search-penyesuaian">Cari data penyesuaian</label>
                    <input
                        id="search-penyesuaian"
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari no. bukti, jenis, alasan..."
                        class="h-10 w-full pl-9 pr-3 rounded-xl bg-white border border-slate-200 text-xs font-medium text-slate-800 placeholder:text-slate-500 shadow-2xs"
                    />
                </div>

                <button
                    type="button"
                    @click="openTambahPenyesuaian"
                    class="w-full sm:w-auto h-10 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs flex items-center justify-center gap-2 cursor-pointer shadow-2xs transition-colors shrink-0"
                >
                    <Plus class="h-4 w-4" aria-hidden="true" />
                    <span>Tambah Penyesuaian</span>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs">
            <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <SlidersHorizontal class="h-4 w-4 text-blue-700" aria-hidden="true" />
                        Riwayat Penyesuaian Keuangan
                        <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 tabular-nums">
                            {{ finalFilteredList.length }} Data
                        </span>
                    </h2>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Menampilkan penyesuaian uang masuk & keluar sesuai filter aktif
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-700">
                            <th class="py-3 px-3.5 text-center w-12">No</th>
                            <th class="py-3 px-3.5 whitespace-nowrap">Tanggal</th>
                            <th class="py-3 px-3.5 whitespace-nowrap">No. Bukti / Penyesuaian</th>
                            <th class="py-3 px-3.5 text-center whitespace-nowrap">Arah</th>
                            <th class="py-3 px-3.5 whitespace-nowrap">Jenis Penyesuaian</th>
                            <th class="py-3 px-3.5 text-center whitespace-nowrap">Metode</th>
                            <th class="py-3 px-3.5 text-right whitespace-nowrap">Jumlah (Rp)</th>
                            <th class="py-3 px-3.5 min-w-[200px]">Alasan Penyesuaian</th>
                            <th class="py-3 px-3.5 whitespace-nowrap">Petugas</th>
                            <th class="py-3 px-3.5 text-center w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <tr
                            v-for="(item, idx) in finalFilteredList"
                            :key="item.id"
                            class="hover:bg-slate-50 transition-colors"
                        >
                            <td class="py-3 px-3.5 text-center text-slate-600 font-semibold tabular-nums">
                                {{ idx + 1 }}
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap font-semibold text-slate-800">
                                {{ formatTanggalIndo(item.tanggal) }}
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap font-mono text-xs font-semibold text-slate-700">
                                {{ item.nomor_penyesuaian }}
                            </td>
                            <td class="py-3 px-3.5 text-center whitespace-nowrap">
                                <span
                                    v-if="item.arah === 'masuk'"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200"
                                >
                                    <ArrowDownLeft class="h-3 w-3 text-emerald-700" aria-hidden="true" />
                                    Uang Masuk
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200"
                                >
                                    <ArrowUpRight class="h-3 w-3 text-rose-700" aria-hidden="true" />
                                    Uang Keluar
                                </span>
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap font-bold text-slate-800">
                                {{ item.jenis }}
                            </td>
                            <td class="py-3 px-3.5 text-center whitespace-nowrap">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        formatMetodeBayarPenyesuaian(item) === 'Petty Cash'
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-blue-50 text-blue-700'
                                    ]"
                                >
                                    {{ formatMetodeBayarPenyesuaian(item) }}
                                </span>
                            </td>
                            <td
                                class="py-3 px-3.5 text-right whitespace-nowrap font-bold text-sm tracking-tight font-mono tabular-nums"
                                :class="item.arah === 'masuk' ? 'text-emerald-700' : 'text-rose-700'"
                            >
                                {{ item.arah === 'masuk' ? '+' : '-' }}{{ formatRupiah(item.jumlah) }}
                            </td>
                            <td class="py-3 px-3.5 text-slate-700 leading-relaxed">
                                {{ item.alasan }}
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap text-slate-600 text-xs">
                                {{ item.user_name || 'Admin' }}
                            </td>
                            <td class="py-3 px-3.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click="openEditPenyesuaian(item)"
                                        aria-label="Edit penyesuaian"
                                        class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer"
                                        title="Edit Penyesuaian"
                                    >
                                        <Edit3 class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="confirmDelete(item)"
                                        aria-label="Hapus penyesuaian"
                                        class="h-9 w-9 rounded-lg text-slate-600 hover:text-rose-700 hover:bg-rose-50 flex items-center justify-center transition-colors cursor-pointer"
                                        title="Hapus Penyesuaian"
                                    >
                                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="finalFilteredList.length === 0">
                            <td colspan="10" class="py-12 text-center text-slate-600">
                                <div class="h-12 w-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3">
                                    <SlidersHorizontal class="h-6 w-6" aria-hidden="true" />
                                </div>
                                <p class="text-xs font-semibold text-slate-800">Belum ada data penyesuaian keuangan</p>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Klik tombol "Tambah Penyesuaian" untuk mencatat uang masuk atau uang keluar.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Modal :show="showModalPenyesuaian" @close="attemptClosePenyesuaian" :closeable="false" max-width="2xl">
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                    <div class="flex items-center gap-2">
                        <div class="h-8 w-8 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center">
                            <SlidersHorizontal class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                {{ isEditing ? 'Edit Penyesuaian Keuangan' : 'Tambah Penyesuaian Keuangan' }}
                            </h3>
                            <p class="text-xs text-slate-600">
                                Catat penyesuaian uang masuk atau uang keluar kas/bank SPPG
                            </p>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="submitPenyesuaian" class="space-y-3.5">
                    <div>
                        <label for="penyesuaian-tanggal" class="block text-xs font-semibold text-slate-700 mb-1">
                            Tanggal <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="penyesuaian-tanggal"
                            v-model="formPenyesuaian.tanggal"
                            type="date"
                            required
                            class="w-full h-10 px-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:bg-white transition-colors"
                        />
                    </div>

                    <div>
                        <span class="block text-xs font-semibold text-slate-700 mb-1">
                            Arah Penyesuaian <span class="text-rose-600">*</span>
                        </span>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="formPenyesuaian.arah = 'masuk'"
                                class="h-10 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                :class="[
                                    formPenyesuaian.arah === 'masuk'
                                        ? 'bg-emerald-700 text-white border-emerald-700 shadow-2xs'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-emerald-300'
                                ]"
                            >
                                <ArrowDownLeft class="h-4 w-4" aria-hidden="true" />
                                <span>Uang Masuk (+)</span>
                            </button>

                            <button
                                type="button"
                                @click="formPenyesuaian.arah = 'keluar'"
                                class="h-10 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                :class="[
                                    formPenyesuaian.arah === 'keluar'
                                        ? 'bg-rose-700 text-white border-rose-700 shadow-2xs'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-rose-300'
                                ]"
                            >
                                <ArrowUpRight class="h-4 w-4" aria-hidden="true" />
                                <span>Uang Keluar (-)</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Metode Pembayaran <span class="text-rose-600">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2.5">
                            <button
                                type="button"
                                @click="formPenyesuaian.metode_bayar = 'Kas Bank'"
                                class="h-10 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                :class="
                                    formPenyesuaian.metode_bayar !== 'Petty Cash'
                                        ? 'bg-blue-600 text-white border-blue-600 shadow-2xs'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-blue-300'
                                "
                            >
                                <span>Kas Bank</span>
                            </button>
                            <button
                                type="button"
                                @click="formPenyesuaian.metode_bayar = 'Petty Cash'"
                                class="h-10 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                :class="
                                    formPenyesuaian.metode_bayar === 'Petty Cash'
                                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-emerald-300'
                                "
                            >
                                <span>Petty Cash</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="penyesuaian-jenis" class="block text-xs font-semibold text-slate-700 mb-1">
                            Jenis {{ formPenyesuaian.arah === 'keluar' ? 'Pengeluaran' : 'Penyesuaian' }} <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="penyesuaian-jenis"
                            v-model="formPenyesuaian.jenis"
                            @change="() => { if (formPenyesuaian.jenis !== 'Operasional') formPenyesuaian.sub_jenis = ''; }"
                            required
                            class="w-full h-10 px-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:bg-white transition-colors cursor-pointer"
                        >
                            <option value="" disabled>-- Pilih Jenis Penyesuaian --</option>
                            <option v-for="j in DAFTAR_JENIS_PENYESUAIAN" :key="j" :value="j">
                                {{ j }}
                            </option>
                        </select>
                    </div>

                    <div v-if="formPenyesuaian.jenis === 'Operasional'">
                        <label for="penyesuaian-sub-jenis" class="block text-xs font-semibold text-slate-700 mb-1">
                            Jenis Operasional <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="penyesuaian-sub-jenis"
                            v-model="formPenyesuaian.sub_jenis"
                            required
                            class="w-full h-10 px-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:bg-white transition-colors cursor-pointer"
                        >
                            <option value="" disabled>-- Pilih Jenis Operasional --</option>
                            <option v-for="sub in KEUANGAN_OPERASIONAL_SUB_LIST" :key="sub" :value="sub">
                                {{ sub }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label for="penyesuaian-jumlah" class="block text-xs font-semibold text-slate-700 mb-1">
                            Jumlah Nominal (Rp) <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative flex items-center">
                            <span class="absolute left-3 font-extrabold text-slate-500 pointer-events-none select-none text-xs">Rp</span>
                            <input
                                id="penyesuaian-jumlah"
                                :value="formattedJumlah"
                                @input="onJumlahInputForceNumeric"
                                type="text"
                                inputmode="numeric"
                                required
                                placeholder="0"
                                @keypress="(e) => !/[0-9]/.test(e.key) && e.preventDefault()"
                                class="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 text-xs font-black text-slate-900"
                            />
                        </div>
                    </div>

                    <div>
                        <label for="penyesuaian-alasan" class="block text-xs font-semibold text-slate-700 mb-1">
                            Alasan Penyesuaian <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="penyesuaian-alasan"
                            v-model="formPenyesuaian.alasan"
                            rows="3"
                            required
                            placeholder="Tuliskan alasan atau dasar pencatatan penyesuaian keuangan ini..."
                            class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white transition-colors"
                        ></textarea>
                    </div>

                    <BuktiTransaksiUploader
                        v-model="buktiPenyesuaian"
                        kategori="Penyesuaian Kas"
                        :disabled="isSubmittingPenyesuaian"
                        title="Bukti Penyesuaian Kas (PDF Maks. 100 KB)"
                    />

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-200">
                        <button
                            type="button"
                            @click="attemptClosePenyesuaian"
                            class="w-full sm:w-auto h-10 px-4 text-xs font-semibold rounded-xl text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmittingPenyesuaian"
                            class="w-full sm:w-auto h-10 px-4 text-xs font-semibold rounded-xl bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer shadow-2xs disabled:opacity-50"
                        >
                            {{ isSubmittingPenyesuaian ? 'Menyimpan...' : (isEditing ? 'Perbarui Penyesuaian' : 'Simpan Penyesuaian') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="showDiscardPenyesuaianModal" @close="cancelDiscardPenyesuaian" max-width="sm">
            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <h3 class="text-sm font-black text-slate-900">Perubahan Belum Disimpan</h3>
                    <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                        Data penyesuaian kas yang sudah Anda isi akan hilang jika keluar sekarang. Yakin ingin menutup form?
                    </p>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="cancelDiscardPenyesuaian"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        Lanjut Mengisi
                    </button>
                    <button
                        type="button"
                        @click="confirmDiscardPenyesuaian"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-black rounded-xl bg-rose-600 hover:bg-rose-700 text-white cursor-pointer"
                    >
                        Ya, Keluar
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="showDeleteModal" @close="showDeleteModal = false" max-width="sm">
            <div class="p-5 space-y-4 text-xs text-center">
                <div class="h-12 w-12 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center mx-auto">
                    <Trash2 class="h-6 w-6" aria-hidden="true" />
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Hapus Penyesuaian?</h3>
                    <p class="text-slate-600 mt-1">
                        Apakah Anda yakin ingin menghapus catatan penyesuaian
                        <span class="font-bold text-slate-800">{{ itemToDelete?.nomor_penyesuaian }}</span>
                        ({{ itemToDelete?.jenis }} - {{ formatRupiah(itemToDelete?.jumlah) }})?
                    </p>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-center gap-2 pt-2">
                    <button
                        type="button"
                        @click="showDeleteModal = false"
                        class="w-full sm:w-auto h-10 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-100 rounded-xl cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDelete"
                        :disabled="isDeleting"
                        class="w-full sm:w-auto h-10 px-4 text-xs font-semibold bg-rose-700 hover:bg-rose-800 text-white rounded-xl cursor-pointer disabled:opacity-50"
                    >
                        {{ isDeleting ? 'Menghapus...' : 'Ya, Hapus' }}
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
