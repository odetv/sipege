<script setup>
import { ref, computed, watch } from "vue";
import axios from "axios";
import * as pdfjsLib from "pdfjs-dist";
import { Link, router, usePage } from "@inertiajs/vue3";
import { useToast } from "@/Services/toast";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Badge from "@/Components/ui/Badge.vue";
import Button from "@/Components/ui/Button.vue";
import Modal from "@/Components/Modal.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import GiziWorkOrderDetailModal from "./GiziWorkOrderDetailModal.vue";
import WorkOrderManualEditModal from "@/Pages/WorkOrder/Partials/WorkOrderManualEditModal.vue";
import {
    exportWorkOrderExcel,
    exportWorkOrderPdf,
} from "@/Services/exportDocHelper";
import {
    exportDaftarMenuTableExcel,
    exportDaftarMenuTablePdf,
} from "@/Services/exportDaftarMenuHelper";
import {
    compressPdfToMaxBytes,
    formatBytesReadable,
    isPdfFile,
} from "@/Services/fileCompressionHelper";
import {
    FileSpreadsheet,
    Users,
    Activity,
    Coins,
    Search,
    Plus,
    Sparkles,
    CheckCircle2,
    Clock,
    FileText,
    Send,
    Eye,
    Edit3,
    Trash2,
    AlertCircle,
    Utensils,
    School,
    ShieldAlert,
    X,
    Lock,
    XCircle,
    Calendar,
    Download,
    ChevronDown,
    Copy,
    ChevronLeft,
    ChevronRight,
    AlertTriangle,
    ArrowRight,
    MessageSquareText,
    Upload,
    Loader2,
} from "lucide-vue-next";

const props = defineProps({
    workOrdersList: {
        type: Array,
        default: () => [],
    },
    pejabatSppg: {
        type: Object,
        default: () => ({}),
    },
    formatRupiah: {
        type: Function,
        default: (num) => {
            const val = Number(num);
            if (!val || isNaN(val) || val <= 0) return "Rp 0";
            if (Number.isInteger(val)) {
                return "Rp " + val.toLocaleString("id-ID");
            }
            if (val < 1) {
                const decimals = val < 0.01 ? 3 : 2;
                return (
                    "Rp " +
                    val.toLocaleString("id-ID", {
                        minimumFractionDigits: 1,
                        maximumFractionDigits: decimals,
                    })
                );
            }
            return (
                "Rp " +
                val.toLocaleString("id-ID", {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2,
                })
            );
        },
    },
    formatTanggalIndo: {
        type: Function,
        default: (tgl) => {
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
        },
    },
});

const emit = defineEmits(["openRancangMenu"]);

const searchDaftarMenu = ref("");
const statusFilterDaftarMenu = ref("semua");
const filterStartDate = ref("");
const filterEndDate = ref("");
const filterDateMode = ref("hari_ini");
const filterPeriodeId = ref("all");
const isFilterAllTime = ref(false);

// State Modal Detail
const showDetailModal = ref(false);
const selectedMenu = ref(null);

// State Modal Manual WO
const showManualModal = ref(false);
const selectedManualWo = ref(null);

// State Modal Konfirmasi Hapus
const showDeleteConfirmModal = ref(false);
const menuToDelete = ref(null);
const isDeleting = ref(false);

// State Modal Duplikat Menu
const showDuplicateModal = ref(false);
const toast = useToast();
const menuToDuplicate = ref(null);
const duplicateForm = ref({
    tanggal_distribusi: "",
    nama_menu: "",
    redirect_to_edit: true,
});
const isDuplicating = ref(false);

// State dropdown unduh rekap toolbar
const showRekapDropdown = ref(false);
const page = usePage();

const expandedKpmCards = ref({});
function toggleExpandedKpmCard(cardKey) {
    expandedKpmCards.value[cardKey] = !expandedKpmCards.value[cardKey];
}

function getKpmLabelsForMenuVariant(menu, menuKey) {
    const key = menuKey || "menu_1";
    const list = Array.isArray(menu?.kelompoks) ? menu.kelompoks : (menu?.raw?.kelompoks || []);
    const labels = [];
    list.forEach((k) => {
        if (k.is_menerima === false || k.status_menerima === false) return;
        const baseNama = k.nama_kelompok || k.kelompok?.nama_kelompok || "Kelompok";
        const rincian = Array.isArray(k.rincian) ? k.rincian.filter((r) => r.is_menerima !== false) : [];
        if (rincian.length > 0) {
            const matched = rincian.filter((r) => (r.menu_key || k.menu_key || "menu_1") === key);
            if (matched.length === 0) return;
            if (matched.length < rincian.length) {
                const subStr = matched.map((r) => r.sub_kategori).filter(Boolean).join(", ");
                labels.push(subStr ? `${baseNama} (${subStr})` : baseNama);
            } else {
                labels.push(baseNama);
            }
        } else if ((k.menu_key || "menu_1") === key) {
            labels.push(baseNama);
        }
    });
    return labels;
}

function handleExportRekapExcel() {
    showRekapDropdown.value = false;
    if (!filteredDaftarMenu.value || filteredDaftarMenu.value.length === 0) {
        toast.warning("Tidak ada data menu pada rentang filter saat ini untuk di-export.");
        return;
    }
    let periodLabel = "Semua Periode";
    if (filterStartDate.value && filterEndDate.value) {
        periodLabel = `${filterStartDate.value} s/d ${filterEndDate.value}`;
    }
    const unitSppg = page.props?.unitSppg || filteredDaftarMenu.value[0]?.unit_sppg || null;
    exportDaftarMenuTableExcel(filteredDaftarMenu.value, {
        periodLabel,
        startDate: isFilterAllTime.value ? "" : filterStartDate.value,
        endDate: isFilterAllTime.value ? "" : filterEndDate.value,
        isAllTime: isFilterAllTime.value,
        unitSppg,
        sppgName: unitSppg?.nama || "",
        pejabatSppg: props.pejabatSppg,
    });
}

function handleExportRekapPdf() {
    showRekapDropdown.value = false;
    if (!filteredDaftarMenu.value || filteredDaftarMenu.value.length === 0) {
        toast.warning("Tidak ada data menu pada rentang filter saat ini untuk di-export.");
        return;
    }
    let periodLabel = "Semua Periode";
    if (filterStartDate.value && filterEndDate.value) {
        periodLabel = `${filterStartDate.value} s/d ${filterEndDate.value}`;
    }
    const unitSppg = page.props?.unitSppg || filteredDaftarMenu.value[0]?.unit_sppg || null;
    exportDaftarMenuTablePdf(filteredDaftarMenu.value, {
        periodLabel,
        startDate: isFilterAllTime.value ? "" : filterStartDate.value,
        endDate: isFilterAllTime.value ? "" : filterEndDate.value,
        isAllTime: isFilterAllTime.value,
        unitSppg,
        sppgName: unitSppg?.nama || "",
        pejabatSppg: props.pejabatSppg,
    });
}

// State dropdown aksi (Lihat, Edit, Duplikat, Hapus) per baris
const openActionMenuId = ref(null);
const activeMenuForAction = ref(null);
const actionDropdownPos = ref({ top: 0, right: 0 });

function toggleActionMenu(menu, event) {
    if (openActionMenuId.value === menu.id) {
        closeActionMenu();
        return;
    }
    closeDownloadMenu();
    openActionMenuId.value = menu.id;
    activeMenuForAction.value = menu;

    if (event?.currentTarget) {
        const rect = event.currentTarget.getBoundingClientRect();
        actionDropdownPos.value = {
            top: rect.bottom + 6,
            right: Math.max(16, window.innerWidth - rect.right),
        };
    }
}

function closeActionMenu() {
    openActionMenuId.value = null;
    activeMenuForAction.value = null;
}

// State dropdown download per baris
const openDownloadMenuId = ref(null);
const activeMenuForDownload = ref(null);
const downloadDropdownPos = ref({ top: 0, right: 0 });

function toggleDownloadMenu(menu, event) {
    if (openDownloadMenuId.value === menu.id) {
        closeDownloadMenu();
        return;
    }
    closeActionMenu();
    openDownloadMenuId.value = menu.id;
    activeMenuForDownload.value = menu;

    if (event?.currentTarget) {
        const rect = event.currentTarget.getBoundingClientRect();
        downloadDropdownPos.value = {
            top: rect.bottom + 6,
            right: Math.max(16, window.innerWidth - rect.right),
        };
    }
}

function closeDownloadMenu() {
    openDownloadMenuId.value = null;
    activeMenuForDownload.value = null;
}

function formatGrossWeight(kg) {
    if (kg === null || kg === undefined || kg === "" || isNaN(Number(kg)))
        return "0 kg";
    const num = Number(kg);
    if (num <= 0) return "0 kg";
    if (num < 0.001) {
        return `${parseFloat(num.toFixed(4))} kg`;
    } else if (num < 0.01) {
        return `${parseFloat(num.toFixed(3))} kg`;
    } else {
        return `${parseFloat(num.toFixed(2))} kg`;
    }
}

function extractCleanAlergiString(val) {
    if (!val) return "";
    if (typeof val === "string") return val.trim();
    if (typeof val === "number") return String(val).trim();
    if (Array.isArray(val)) {
        return val.map(extractCleanAlergiString).filter(Boolean).join(", ");
    }
    if (typeof val === "object") {
        const candidate =
            val.jenis_alergi ||
            val.alergen ||
            val.nama ||
            val.label ||
            val.nama_alergi ||
            val.name;
        if (typeof candidate === "string") return candidate.trim();
        if (candidate && typeof candidate === "object") {
            return extractCleanAlergiString(candidate);
        }
        return "";
    }
    return String(val).trim();
}

// Helper ringkasan alergi per jenis dari kelompoks.detail_alergi
// Hanya tampilkan jenis alergi yang benar-benar ada di bahan/sub menu menu ini
function getAlergiRingkasan(menu) {
    if (!menu) return [];
    // Kumpulkan jenis alergi yang benar-benar aktif/terdampak di menu ini
    const activeJenis = new Set();

    // 1. Dari items yang bertipe alergi
    (menu.items || []).forEach((it) => {
        if (it?.tipe_porsi === "alergi" && it?.jenis_alergi) {
            const clean = extractCleanAlergiString(it.jenis_alergi);
            if (clean) activeJenis.add(clean);
        }
    });

    // 2. Dari sub_menu_alergi jika ada
    const rawAlergi = menu.raw?.sub_menu_alergi || menu.sub_menu_alergi;
    if (rawAlergi) {
        if (Array.isArray(rawAlergi)) {
            rawAlergi.forEach((al) => {
                const ja = extractCleanAlergiString(al);
                if (ja) activeJenis.add(ja);
            });
        } else if (typeof rawAlergi === "object") {
            Object.values(rawAlergi).forEach((list) => {
                if (Array.isArray(list)) {
                    list.forEach((al) => {
                        const ja = extractCleanAlergiString(al);
                        if (ja) activeJenis.add(ja);
                    });
                }
            });
        }
    }

    // Jika menu ini TIDAK memiliki bahan / substitusi alergi terdampak, KOSONGKAN (jangan tampilkan apapun)
    if (activeJenis.size === 0) {
        return [];
    }

    const kelompoks = menu.kelompoks || [];
    const map = {};
    for (const kel of kelompoks) {
        if (!kel.is_menerima && kel.is_menerima !== undefined) continue;
        const detailAlergi = kel.detail_alergi || [];
        if (!Array.isArray(detailAlergi)) continue;
        for (const da of detailAlergi) {
            if (!da) continue;
            const jenis = extractCleanAlergiString(da.jenis_alergi || da);
            if (!jenis) continue;
            // Hanya jenis alergi yang memang terdampak di menu ini
            if (!activeJenis.has(jenis)) continue;
            const jumlah = (Number(da.porsi_kecil) || 0) + (Number(da.porsi_besar) || 0);
            map[jenis] = (map[jenis] || 0) + jumlah;
        }
    }
    return Object.entries(map)
        .filter(([, jumlah]) => jumlah > 0)
        .map(([jenis, jumlah]) => ({ jenis, jumlah }));
}

function getPorsiBreakdown(menu) {
    const totalPm = Number(menu?.total_porsi || 0);
    const totalPk = Number(menu?.porsi_pk || 0);
    const totalPb = Number(menu?.porsi_pb || 0);

    const alergiList = getAlergiRingkasan(menu);
    const totalAlergi = alergiList.reduce(
        (sum, al) => sum + (Number(al.jumlah) || 0),
        0,
    );
    const normalPm = Math.max(0, totalPm - totalAlergi);

    let pt = menu?.porsi_tambahan ?? menu?.raw?.porsi_tambahan ?? null;
    if (typeof pt === "string") {
        try {
            pt = JSON.parse(pt);
        } catch {
            pt = null;
        }
    }

    const tambahanDefs = [
        { key: "organoleptik", label: "Organoleptik" },
        { key: "sampel", label: "Sampel" },
        { key: "buffer", label: "Buffer" },
    ];
    const tambahanItems = [];
    for (const def of tambahanDefs) {
        const pk = Number(pt?.[def.key]?.pk || 0);
        const pb = Number(pt?.[def.key]?.pb || 0);
        const total = pk + pb;
        if (total > 0) {
            tambahanItems.push({
                key: def.key,
                label: def.label,
                pk,
                pb,
                total,
            });
        }
    }

    const tambahanTotal = tambahanItems.reduce(
        (sum, item) => sum + item.total,
        0,
    );

    return {
        totalPm,
        totalPk,
        totalPb,
        normalPm,
        totalAlergi,
        alergiList,
        tambahanItems,
        tambahanTotal,
        totalProduksi: totalPm + tambahanTotal,
    };
}

const totalPorsiSummary = computed(() => {
    let totalPm = 0;
    let totalNormal = 0;
    let totalAlergi = 0;
    let totalTambahan = 0;

    for (const m of daftarMenuList.value || []) {
        const pb = getPorsiBreakdown(m);
        totalPm += pb.totalPm;
        totalNormal += pb.normalPm;
        totalAlergi += pb.totalAlergi;
        totalTambahan += pb.tambahanTotal;
    }

    return {
        totalPm,
        totalNormal,
        totalAlergi,
        totalTambahan,
        totalProduksi: totalPm + totalTambahan,
    };
});

// Helper hitung berat bersih total item
function getItemNetKg(it, menu) {
    if (it.total_net_kg !== undefined && Number(it.total_net_kg) > 0)
        return Number(it.total_net_kg);
    const pk =
        Number(
            it.gram_pk !== undefined ? it.gram_pk : it.gram_bersih_pk || 0,
        ) || 0;
    const pb =
        Number(
            it.gram_pb !== undefined ? it.gram_pb : it.gram_bersih_pb || 0,
        ) || 0;
    const targetPK =
        it.tipe_porsi === "alergi"
            ? Number(menu?.total_alergi_pk) || 1
            : Number(menu?.porsi_pk) || 0;
    const targetPB =
        it.tipe_porsi === "alergi"
            ? Number(menu?.total_alergi_pb) || 1
            : Number(menu?.porsi_pb) || 0;
    return (pk * targetPK + pb * targetPB) / 1000;
}

// Helper hitung kebutuhan kotor item jika data lama di db bernilai 0
function getItemGrossKg(it, menu) {
    const val =
        Number(
            it.total_gross_kg !== undefined ? it.total_gross_kg : it.gross_kg,
        ) || 0;
    if (val > 0) return val;
    const pk = Number(it.gram_pk) || 0;
    const pb = Number(it.gram_pb) || 0;
    const bdd = (Number(it.bdd) || 100) / 100;
    const buffer = 1 + (Number(it.buffer) || 0) / 100;
    const targetPK =
        it.tipe_porsi === "alergi"
            ? Number(menu?.total_alergi_pk) || 1
            : Number(menu?.porsi_pk) || 0;
    const targetPB =
        it.tipe_porsi === "alergi"
            ? Number(menu?.total_alergi_pb) || 1
            : Number(menu?.porsi_pb) || 0;
    const grossPK = ((pk / bdd) * buffer * targetPK) / 1000;
    const grossPB = ((pb / bdd) * buffer * targetPB) / 1000;
    return grossPK + grossPB;
}

function getItemSubtotal(it, menu) {
    const rawSubtotal =
        Number(
            it.subtotal_master !== undefined
                ? it.subtotal_master
                : it.subtotal_aktual,
        ) || 0;
    if (rawSubtotal > 0) return rawSubtotal;
    const gross = getItemGrossKg(it, menu);
    const harga = Number(it.harga_master || it.harga_aktual) || 0;
    const calc = Math.round(gross * harga);
    if (gross > 0 && harga > 0 && calc === 0) {
        return Math.ceil(gross * harga);
    }
    return calc;
}

function formatFullLogTimestamp(dt) {
    if (!dt) return "-";
    try {
        const d = new Date(dt);
        if (isNaN(d.getTime())) return dt;
        const dateStr = d.toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
        const hours = String(d.getHours()).padStart(2, "0");
        const minutes = String(d.getMinutes()).padStart(2, "0");
        const seconds = String(d.getSeconds()).padStart(2, "0");
        return `${dateStr}, ${hours}:${minutes}:${seconds} WIB`;
    } catch {
        return dt;
    }
}

function formatDateTimeIndo(dt) {
    if (!dt) return "-";
    try {
        const d = new Date(dt);
        if (isNaN(d.getTime())) return dt;
        const dateStr = d.toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
        const hours = String(d.getHours()).padStart(2, "0");
        const minutes = String(d.getMinutes()).padStart(2, "0");
        return `${dateStr}, ${hours}:${minutes} WIB`;
    } catch {
        return dt;
    }
}

const daftarMenuList = computed(() => {
    if (props.workOrdersList && props.workOrdersList.length > 0) {
        return props.workOrdersList.map((wo, i) => {
            let subMenus = [];
            if (Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0) {
                subMenus = wo.sub_menus.filter(Boolean).map((s) => String(s).trim());
            } else {
                [
                    wo.sub_menu_1,
                    wo.sub_menu_2,
                    wo.sub_menu_3,
                    wo.sub_menu_4,
                    wo.sub_menu_5,
                ].forEach((sm) => {
                    if (sm && typeof sm === "string" && sm.trim() !== "") {
                        subMenus.push(sm.trim());
                    }
                });
            }

            if (subMenus.length === 0 && wo.items && wo.items.length > 0) {
                const uniqueSubNames = [
                    ...new Set(
                        wo.items
                            .map((it) => it.nama_sub_menu)
                            .filter(Boolean),
                    ),
                ];
                if (uniqueSubNames.length > 0) {
                    subMenus.push(...uniqueSubNames);
                }
            }

            let alergiSubMenus = [];
            if (wo.sub_menu_alergi) {
                if (Array.isArray(wo.sub_menu_alergi)) {
                    alergiSubMenus = wo.sub_menu_alergi
                        .map((a) =>
                            typeof a === "string"
                                ? a
                                : a?.nama || a?.nama_menu || "",
                        )
                        .filter(Boolean);
                } else if (typeof wo.sub_menu_alergi === "object") {
                    alergiSubMenus = Object.values(wo.sub_menu_alergi)
                        .map((a) =>
                            typeof a === "string"
                                ? a
                                : a?.nama || a?.nama_menu || "",
                        )
                        .filter(Boolean);
                }
            }

            return {
                id: wo.nomor_wo,
                db_id: wo.id,
                uuid: wo.uuid || wo.id,
                metode_wo: wo.metode_wo || "sistem",
                nama: wo.nama_menu,
                menus:
                    Array.isArray(wo.menus) && wo.menus.length > 0
                        ? wo.menus
                        : wo.catatan && typeof wo.catatan === "object" && Array.isArray(wo.catatan.menus)
                          ? wo.catatan.menus
                          : [],
                sub_menus: subMenus,
                kelompoks: Array.isArray(wo.kelompoks) ? wo.kelompoks : [],
                sub_menu_alergi: alergiSubMenus,
                tanggal:
                    typeof wo.tanggal_distribusi === "string"
                        ? wo.tanggal_distribusi
                        : wo.tanggal_distribusi
                          ? wo.tanggal_distribusi.substring(0, 10)
                          : "",
                siklus: "Hari ke-" + (wo.siklus_ke || i + 1),
                porsi_pk: wo.total_pk || 0,
                porsi_pb: wo.total_pb || 0,
                total_porsi: wo.total_pm || 0,
                total_kelompok:
                    wo.total_kelompok ||
                    (wo.kelompoks ? wo.kelompoks.length : 0),
                total_alergi: wo.total_alergi || 0,
                energi_pk: wo.akg_pk?.energi || 0,
                protein_pk: wo.akg_pk?.protein || 0,
                lemak_pk: wo.akg_pk?.lemak || 0,
                karbo_pk: wo.akg_pk?.karbohidrat || 0,
                serat_pk: wo.akg_pk?.serat || 0,
                energi_pb: wo.akg_pb?.energi || 0,
                protein_pb: wo.akg_pb?.protein || 0,
                lemak_pb: wo.akg_pb?.lemak || 0,
                karbo_pb: wo.akg_pb?.karbohidrat || 0,
                serat_pb: wo.akg_pb?.serat || 0,
                cost_pk: wo.food_cost_pk || 0,
                cost_pb: wo.food_cost_pb || 0,
                total_anggaran: wo.total_anggaran_master || 0,
                status_akg: "memenuhi",
                status_wo: wo.status || "Draft",
                metode_wo: wo.metode_wo || "sistem",
                manual_dokumen: wo.manual_dokumen || {},
                catatan_keuangan: wo.catatan_keuangan || "",
                created_at: wo.created_at,
                updated_at: wo.updated_at,
                diajukan_pada: wo.diajukan_pada,
                disetujui_pada: wo.disetujui_pada,
                ditolak_pada: wo.ditolak_pada,
                riwayat_verifikasi:
                    wo.riwayat_verifikasi ||
                    (wo.purchase_order
                        ? wo.purchase_order.riwayat_verifikasi
                        : []) ||
                    [],
                po_no: wo.purchase_order
                    ? wo.purchase_order.nomor_po
                    : (wo.nomor_wo ? "PO-" + wo.nomor_wo.replace("WO-MBG-", "") : "-"),
                porsi_tambahan: wo.porsi_tambahan || (wo.raw && wo.raw.porsi_tambahan) || null,
                jadwal_operasional: wo.jadwal_operasional || (wo.raw && wo.raw.jadwal_operasional) || null,
                catatan: wo.catatan || (wo.raw && wo.raw.catatan) || null,
                catatan_resep: wo.catatan_resep || (wo.raw && wo.raw.catatan_resep) || "",
                database_pangan: wo.database_pangan || (wo.raw && wo.raw.database_pangan) || "",
                unit_sppg: wo.unit_sppg || (wo.raw && wo.raw.unit_sppg) || null,
                akg_pk: wo.akg_pk || null,
                akg_pb: wo.akg_pb || null,
                akg_alergi: wo.akg_alergi || null,
                items: wo.items || [],
                kelompoks: wo.kelompoks || [],
                raw: wo,
            };
        });
    }
    return [];
});

const filteredDaftarMenu = computed(() => {
    return daftarMenuList.value.filter((m) => {
        const query = (searchDaftarMenu.value || "").toLowerCase();
        const matchSearch =
            !query ||
            m.id.toLowerCase().includes(query) ||
            m.nama.toLowerCase().includes(query) ||
            m.tanggal.includes(query) ||
            m.sub_menus.some((sm) => sm.toLowerCase().includes(query));
        const matchStatus =
            statusFilterDaftarMenu.value === "semua" ||
            m.status_wo
                .toLowerCase()
                .includes(statusFilterDaftarMenu.value.toLowerCase());

        let matchDate = true;
        if (!isFilterAllTime.value) {
            const tgl = String(m.tanggal || "").substring(0, 10);
            if (filterStartDate.value && tgl < filterStartDate.value) matchDate = false;
            if (filterEndDate.value && tgl > filterEndDate.value) matchDate = false;
        }

        return matchSearch && matchStatus && matchDate;
    });
});

const showRancangDropdown = ref(false);

function handleNewRancangMenu(mode = "otomatis") {
    showRancangDropdown.value = false;
    if (mode === "manual") {
        router.visit(route("gizi.rancang-menu-manual"));
    } else {
        router.visit(route("gizi.rancang-menu-otomatis"));
    }
    emit("openRancangMenu");
}

function isDraftComplete(m) {
    if (!m) return false;
    const hasName = Boolean(String(m.nama || "").trim());
    const hasSubMenus = Array.isArray(m.sub_menus) && m.sub_menus.length > 0;
    const hasPm = Number(m.total_porsi || 0) > 0;
    const isManual = m.metode_wo === "manual" || m.raw?.metode_wo === "manual";
    const hasItems = isManual ? true : Array.isArray(m.items) && m.items.length > 0;
    return hasName && hasSubMenus && hasPm && hasItems;
}

const showAjukanModal = ref(false);
const menuToAjukan = ref(null);
const isSubmittingAjukan = ref(false);

function openAjukanConfirmModal(m) {
    menuToAjukan.value = m;
    showAjukanModal.value = true;
}

function closeAjukanModal() {
    if (isSubmittingAjukan.value) return;
    showAjukanModal.value = false;
    menuToAjukan.value = null;
}

const showCatatanModal = ref(false);
const menuCatatanTarget = ref(null);

function openCatatanPenolakanModal(m) {
    menuCatatanTarget.value = m;
    showCatatanModal.value = true;
}

function closeCatatanModal() {
    showCatatanModal.value = false;
    menuCatatanTarget.value = null;
}

const MANUAL_DOKUMEN_SLOTS = [
    { key: "po_bahan", label: "PO Bahan Pangan" },
    { key: "food_cost", label: "Food Cost" },
    { key: "kandungan_gizi", label: "Kandungan Gizi" },
    { key: "catatan_kerja", label: "Catatan Kerja" },
];
const ALLOWED_MANUAL_EXTS = ["xls", "xlsx", "doc", "docx", "pdf"];
const MAX_MANUAL_FILE_BYTES = 100 * 1024; // 100 KB

const showManualDokumenModal = ref(false);
const manualDokumenMenu = ref(null);
const uploadingSlot = ref("");

function getManualDokumenStatus(menu) {
    const metode = menu?.metode_wo || menu?.raw?.metode_wo || "sistem";
    const isManual = metode === "manual";
    const docs = menu?.manual_dokumen || menu?.raw?.manual_dokumen || {};
    let filledCount = 0;
    const missingLabels = [];
    for (const s of MANUAL_DOKUMEN_SLOTS) {
        if (docs?.[s.key]?.path) {
            filledCount++;
        } else {
            missingLabels.push(s.label);
        }
    }
    return {
        isManual,
        filledCount,
        totalCount: MANUAL_DOKUMEN_SLOTS.length,
        isComplete: filledCount === MANUAL_DOKUMEN_SLOTS.length,
        missingLabels,
        docs,
    };
}

const manualDokumenDraft = ref({});
const showConfirmSaveManualDokumenModal = ref(false);
const isSavingManualDokumenBatch = ref(false);

function initManualDokumenDraft(menu) {
    const docs = menu?.manual_dokumen || menu?.raw?.manual_dokumen || {};
    const draft = {};
    for (const s of MANUAL_DOKUMEN_SLOTS) {
        draft[s.key] = {
            file: null,
            existing: docs?.[s.key]?.path ? docs[s.key] : null,
            remove: false,
            previewUrl: "",
        };
    }
    manualDokumenDraft.value = draft;
}

function revokeDraftPreviewUrls() {
    for (const s of MANUAL_DOKUMEN_SLOTS) {
        const u = manualDokumenDraft.value?.[s.key]?.previewUrl;
        if (u && u.startsWith("blob:")) {
            URL.revokeObjectURL(u);
        }
    }
}

function getManualSlotDraft(slotKey) {
    return manualDokumenDraft.value?.[slotKey] || { file: null, existing: null, remove: false, previewUrl: "" };
}

function getManualSlotDisplayDoc(slotKey) {
    const d = getManualSlotDraft(slotKey);
    if (d.file) {
        return {
            isLocal: true,
            name: d.file.name,
            size: d.file.size,
            ext: String(d.file.name.split(".").pop() || "").toLowerCase(),
            file: d.file,
            previewUrl: d.previewUrl,
        };
    }
    if (d.existing && !d.remove) {
        return {
            isLocal: false,
            ...d.existing,
        };
    }
    return null;
}

const isManualDokumenDraftComplete = computed(() => {
    return MANUAL_DOKUMEN_SLOTS.every((s) => Boolean(getManualSlotDisplayDoc(s.key)));
});

function openManualDokumenModal(menu) {
    revokeDraftPreviewUrls();
    manualDokumenMenu.value = menu;
    initManualDokumenDraft(menu);
    showManualDokumenModal.value = true;
}

function closeManualDokumenModal() {
    if (uploadingSlot.value || isSavingManualDokumenBatch.value) return;
    revokeDraftPreviewUrls();
    manualDokumenDraft.value = {};
    showConfirmSaveManualDokumenModal.value = false;
    showManualDokumenModal.value = false;
    manualDokumenMenu.value = null;
}

function getManualDokumenDownloadUrl(menu, slotKey) {
    const woUuid = menu?.raw?.uuid || menu?.uuid;
    if (!woUuid) return "#";
    try {
        return route("work-order.manual-dokumen.download", [woUuid, slotKey]);
    } catch {
        return "#";
    }
}

const showManualPdfPreviewModal = ref(false);
const manualPdfPreviewUrl = ref("");
const manualPdfPreviewPages = ref([]);
const manualPdfPreviewTitle = ref("");

function isManualDokumenPdf(doc) {
    if (!doc) return false;
    const ext = String(doc.ext || "").toLowerCase();
    if (ext === "pdf") return true;
    const name = String(doc.name || doc.path || "").toLowerCase();
    return name.endsWith(".pdf");
}

async function openManualPdfPreview(menu, slot) {
    const displayDoc = getManualSlotDisplayDoc(slot.key);
    if (!displayDoc) return;
    if (displayDoc.isLocal && displayDoc.file) {
        manualPdfPreviewTitle.value = `${slot.label} — ${displayDoc.name || "Preview PDF"}`;
        manualPdfPreviewUrl.value = "";
        manualPdfPreviewPages.value = await renderPdfFileToPreviewImages(displayDoc.file);
        showManualPdfPreviewModal.value = true;
        return;
    }
    const baseUrl = getManualDokumenDownloadUrl(menu, slot.key);
    if (!baseUrl || baseUrl === "#") return;
    manualPdfPreviewTitle.value = `${slot.label} — ${displayDoc.name || "Preview PDF"}`;
    manualPdfPreviewPages.value = [];
    manualPdfPreviewUrl.value = `${baseUrl}?preview=1`;
    showManualPdfPreviewModal.value = true;
}

function closeManualPdfPreview() {
    showManualPdfPreviewModal.value = false;
    manualPdfPreviewUrl.value = "";
    manualPdfPreviewPages.value = [];
    manualPdfPreviewTitle.value = "";
}

function syncManualDokumenInPlace(woUuid, docs) {
    const nextDocs = docs && typeof docs === "object" ? docs : {};
    if (Array.isArray(props.workOrdersList)) {
        const targetWo = props.workOrdersList.find((w) => w.uuid === woUuid);
        if (targetWo) {
            targetWo.manual_dokumen = nextDocs;
        }
    }
    if (manualDokumenMenu.value && (manualDokumenMenu.value.raw?.uuid || manualDokumenMenu.value.uuid) === woUuid) {
        manualDokumenMenu.value = {
            ...manualDokumenMenu.value,
            raw: {
                ...(manualDokumenMenu.value.raw || {}),
                manual_dokumen: nextDocs,
            },
        };
    }
}

const showCompressedConfirmModal = ref(false);
const compressedConfirmState = ref({
    woUuid: "",
    slotKey: "",
    slotLabel: "",
    file: null,
    previewPages: [],
    originalSize: 0,
    finalSize: 0,
});
const isUploadingCompressed = ref(false);

async function renderPdfFileToPreviewImages(file) {
    const buffer = await file.arrayBuffer();
    const pdf = await pdfjsLib.getDocument({ data: new Uint8Array(buffer) }).promise;
    const pages = [];
    for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
        const page = await pdf.getPage(pageNum);
        const viewport = page.getViewport({ scale: 1.5 });
        const canvas = document.createElement("canvas");
        const ctx = canvas.getContext("2d");
        canvas.width = Math.max(1, Math.round(viewport.width));
        canvas.height = Math.max(1, Math.round(viewport.height));
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({ canvasContext: ctx, viewport }).promise;
        pages.push({
            pageNum,
            dataUrl: canvas.toDataURL("image/png"),
        });
        canvas.width = 0;
        canvas.height = 0;
    }
    return pages;
}

function closeCompressedConfirmModal() {
    showCompressedConfirmModal.value = false;
    compressedConfirmState.value = {
        woUuid: "",
        slotKey: "",
        slotLabel: "",
        file: null,
        previewPages: [],
        originalSize: 0,
        finalSize: 0,
    };
}

function stageManualDokumenSlot(slotKey, fileObj) {
    const prev = getManualSlotDraft(slotKey);
    if (prev.previewUrl && prev.previewUrl.startsWith("blob:")) {
        URL.revokeObjectURL(prev.previewUrl);
    }
    manualDokumenDraft.value = {
        ...manualDokumenDraft.value,
        [slotKey]: {
            file: fileObj,
            existing: prev.existing || null,
            remove: false,
            previewUrl: URL.createObjectURL(fileObj),
        },
    };
}

function submitSaveManualDokumenModal() {
    if (!isManualDokumenDraftComplete.value) {
        const missing = MANUAL_DOKUMEN_SLOTS.filter((s) => !getManualSlotDisplayDoc(s.key)).map((s) => s.label);
        toast.error(`Harap lengkapi semua 4 dokumen wajib sebelum menyimpan (${missing.join(", ")} belum diisi).`);
        return;
    }
    showConfirmSaveManualDokumenModal.value = true;
}

async function executeSaveManualDokumenBatch() {
    if (!manualDokumenMenu.value || isSavingManualDokumenBatch.value) return;
    const woUuid = manualDokumenMenu.value.raw?.uuid || manualDokumenMenu.value.uuid;
    if (!woUuid) return;

    const formData = new FormData();
    let hasChanges = false;
    for (const s of MANUAL_DOKUMEN_SLOTS) {
        const d = getManualSlotDraft(s.key);
        if (d.file) {
            formData.append(`files[${s.key}]`, d.file);
            hasChanges = true;
        } else if (d.remove && d.existing) {
            formData.append("remove_slots[]", s.key);
            hasChanges = true;
        }
    }

    if (!hasChanges) {
        showConfirmSaveManualDokumenModal.value = false;
        closeManualDokumenModal();
        toast.success("Seluruh dokumen wajib sudah lengkap tersimpan.");
        return;
    }

    isSavingManualDokumenBatch.value = true;
    try {
        const res = await axios.post(route("work-order.manual-dokumen.upload", woUuid), formData, {
            headers: {
                "Content-Type": "multipart/form-data",
                Accept: "application/json",
            },
        });
        syncManualDokumenInPlace(woUuid, res.data?.manual_dokumen || {});
        showConfirmSaveManualDokumenModal.value = false;
        closeManualDokumenModal();
        toast.success(res.data?.message || "Seluruh dokumen wajib berhasil disimpan.");
    } catch (err) {
        const errors = err?.response?.data?.errors;
        const firstErr = errors ? Object.values(errors).flat()[0] : null;
        toast.error(firstErr || err?.response?.data?.message || err?.message || "Gagal menyimpan dokumen.");
    } finally {
        isSavingManualDokumenBatch.value = false;
    }
}

async function confirmCompressedUpload() {
    const state = compressedConfirmState.value;
    if (!state?.file || !state?.slotKey || isUploadingCompressed.value) return;

    stageManualDokumenSlot(state.slotKey, state.file);
    closeCompressedConfirmModal();
    toast.info(`File ${state.slotLabel} siap disimpan (${formatBytesReadable(state.finalSize)}).`);
}

async function handleManualDokumenFileChange(slotKey, event) {
    const rawFile = event?.target?.files?.[0];
    if (event?.target) event.target.value = "";
    if (!rawFile || !manualDokumenMenu.value) return;

    const ext = String(rawFile.name.split(".").pop() || "").toLowerCase();
    if (!ALLOWED_MANUAL_EXTS.includes(ext)) {
        toast.error("Format file harus Excel (.xls/.xlsx), Word (.doc/.docx), atau PDF (.pdf).");
        return;
    }

    const woUuid = manualDokumenMenu.value.raw?.uuid || manualDokumenMenu.value.uuid;
    if (!woUuid) return;

    uploadingSlot.value = slotKey;
    try {
        if (rawFile.size > MAX_MANUAL_FILE_BYTES) {
            if (isPdfFile(rawFile)) {
                const compressed = await compressPdfToMaxBytes(rawFile, MAX_MANUAL_FILE_BYTES);
                const compressedFile = compressed?.file || compressed;
                if (!compressedFile || compressedFile.size > MAX_MANUAL_FILE_BYTES) {
                    toast.error(
                        `Ukuran file masih melebihi batas maksimal 100 KB (${formatBytesReadable(compressedFile?.size || 0)}).`,
                    );
                    return;
                }

                const slotInfo = MANUAL_DOKUMEN_SLOTS.find((s) => s.key === slotKey);
                const previewPages = await renderPdfFileToPreviewImages(compressedFile);
                compressedConfirmState.value = {
                    woUuid,
                    slotKey,
                    slotLabel: slotInfo?.label || slotKey,
                    file: compressedFile,
                    previewPages,
                    originalSize: rawFile.size,
                    finalSize: compressedFile.size,
                };
                showCompressedConfirmModal.value = true;
                return;
            }

            if (["xlsx", "docx"].includes(ext)) {
                stageManualDokumenSlot(slotKey, rawFile);
                toast.info(`File ${ext.toUpperCase()} dipilih; akan otomatis dikompres ≤ 100 KB saat disimpan.`);
                return;
            }

            toast.error(
                `File ${ext.toUpperCase()} "${rawFile.name}" (${formatBytesReadable(rawFile.size)}) melebihi batas 100 KB. Simpan sebagai .xlsx, .docx, atau .pdf agar dapat dikompres otomatis.`,
            );
            return;
        }

        stageManualDokumenSlot(slotKey, rawFile);
    } catch (err) {
        const errors = err?.response?.data?.errors;
        const firstErr = errors ? Object.values(errors).flat()[0] : null;
        toast.error(firstErr || err?.response?.data?.message || err?.message || "Gagal memproses dokumen.");
    } finally {
        uploadingSlot.value = "";
    }
}

const showDeleteManualDokumenModal = ref(false);
const deleteManualDokumenTarget = ref({ slotKey: "", slotLabel: "", fileName: "" });

function openDeleteManualDokumenConfirm(slot) {
    if (!manualDokumenMenu.value || uploadingSlot.value || isSavingManualDokumenBatch.value) return;
    const displayDoc = getManualSlotDisplayDoc(slot.key);
    deleteManualDokumenTarget.value = {
        slotKey: slot.key,
        slotLabel: slot.label,
        fileName: displayDoc?.name || slot.label,
    };
    showDeleteManualDokumenModal.value = true;
}

function closeDeleteManualDokumenConfirm() {
    if (uploadingSlot.value || isSavingManualDokumenBatch.value) return;
    showDeleteManualDokumenModal.value = false;
    deleteManualDokumenTarget.value = { slotKey: "", slotLabel: "", fileName: "" };
}

function confirmDeleteManualDokumen() {
    const slotKey = deleteManualDokumenTarget.value?.slotKey;
    if (!slotKey) return;
    const prev = getManualSlotDraft(slotKey);
    if (prev.previewUrl && prev.previewUrl.startsWith("blob:")) {
        URL.revokeObjectURL(prev.previewUrl);
    }
    manualDokumenDraft.value = {
        ...manualDokumenDraft.value,
        [slotKey]: {
            file: null,
            existing: prev.existing || null,
            remove: Boolean(prev.existing),
            previewUrl: "",
        },
    };
    showDeleteManualDokumenModal.value = false;
    deleteManualDokumenTarget.value = { slotKey: "", slotLabel: "", fileName: "" };
}

async function deleteManualDokumenSlot(slotKey) {
    if (!manualDokumenMenu.value || uploadingSlot.value) return;
    const woUuid = manualDokumenMenu.value.raw?.uuid || manualDokumenMenu.value.uuid;
    if (!woUuid) return;

    uploadingSlot.value = slotKey;
    try {
        const res = await axios.delete(route("work-order.manual-dokumen.delete", [woUuid, slotKey]), {
            headers: {
                Accept: "application/json",
            },
        });

        syncManualDokumenInPlace(woUuid, res.data?.manual_dokumen || {});
        if (res.data?.message) {
            toast.success(res.data.message);
        }
    } catch (err) {
        toast.error(err?.response?.data?.message || err?.message || "Gagal menghapus dokumen.");
    } finally {
        uploadingSlot.value = "";
    }
}

watch(
    daftarMenuList,
    (list) => {
        if (!showManualDokumenModal.value || !manualDokumenMenu.value) return;
        const woUuid = manualDokumenMenu.value.raw?.uuid || manualDokumenMenu.value.uuid;
        if (!woUuid) return;
        const refreshed = (list || []).find(
            (m) => (m.raw?.uuid || m.uuid) === woUuid,
        );
        if (refreshed) {
            manualDokumenMenu.value = refreshed;
        }
    },
    { deep: true },
);

function hasPreviousRejection(menu) {
    if (!menu) return false;
    if (menu.status_wo === "Ditolak" || menu.status_wo === "Ditolak Keuangan") {
        return true;
    }
    if (menu.status_wo === "Draft") {
        if (menu.ditolak_pada || menu.catatan_keuangan) return true;
        const logs = Array.isArray(menu.riwayat_verifikasi)
            ? menu.riwayat_verifikasi
            : [];
        return logs.some((l) =>
            String(l?.status || "")
                .toLowerCase()
                .includes("ditolak"),
        );
    }
    return false;
}

function hasKeuanganRevision(menu) {
    if (!menu) return false;
    if (hasPreviousRejection(menu)) return true;

    const po = menu.raw?.purchase_order || menu.purchase_order || null;
    if (po) {
        const nomMaster = Number(po.total_nominal_master || 0);
        const nomAktual = Number(po.total_nominal_aktual || 0);
        if (nomMaster > 0 && nomAktual > 0 && Math.abs(nomAktual - nomMaster) > 0.5) {
            return true;
        }
        const poItems = Array.isArray(po.items) ? po.items : [];
        for (const p of poItems) {
            if (Number(p.stok_digunakan_kg || 0) > 0) return true;
            const hm = Number(p.harga_master || 0);
            const ha = Number(p.harga_aktual ?? hm);
            if (Math.abs(ha - hm) > 0.01) return true;
            if (
                p.qty_beli_po_kg !== null &&
                p.qty_beli_po_kg !== undefined &&
                Math.abs(Number(p.qty_beli_po_kg) - Number(p.gross_kg || 0)) > 0.001
            ) {
                return true;
            }
        }
    }
    return false;
}

function getKeuanganRevisionCount(menu) {
    if (!menu) return 0;
    const logs = Array.isArray(menu.riwayat_verifikasi) ? menu.riwayat_verifikasi : [];
    const reviewEvents = logs.filter((l) => {
        const st = String(l?.status || "").toLowerCase();
        return st.includes("ditolak") || st === "draft verifikasi";
    }).length;

    const po = menu.raw?.purchase_order || menu.purchase_order || null;
    let hasPoDelta = false;
    if (po) {
        const nomMaster = Number(po.total_nominal_master || 0);
        const nomAktual = Number(po.total_nominal_aktual || 0);
        if (nomMaster > 0 && nomAktual > 0 && Math.abs(nomAktual - nomMaster) > 0.5) {
            hasPoDelta = true;
        }
        if (!hasPoDelta) {
            const poItems = Array.isArray(po.items) ? po.items : [];
            for (const p of poItems) {
                if (Number(p.stok_digunakan_kg || 0) > 0) {
                    hasPoDelta = true;
                    break;
                }
                const hm = Number(p.harga_master || 0);
                const ha = Number(p.harga_aktual ?? hm);
                if (Math.abs(ha - hm) > 0.01) {
                    hasPoDelta = true;
                    break;
                }
                if (
                    p.qty_beli_po_kg !== null &&
                    p.qty_beli_po_kg !== undefined &&
                    Math.abs(Number(p.qty_beli_po_kg) - Number(p.gross_kg || 0)) > 0.001
                ) {
                    hasPoDelta = true;
                    break;
                }
            }
        }
    }

    if (reviewEvents > 0) return reviewEvents;
    if (hasPoDelta || menu.ditolak_pada || menu.catatan_keuangan) return 1;
    return 0;
}

function executeAjukanWo() {
    if (!menuToAjukan.value) return;
    const targetId = menuToAjukan.value.db_id || menuToAjukan.value.raw?.id;
    if (!targetId) return;

    isSubmittingAjukan.value = true;
    router.post(
        route("work-order.ajukan", targetId),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                showAjukanModal.value = false;
                menuToAjukan.value = null;
            },
            onError: () => {
                toast.error("Gagal mengajukan Work Order ke Keuangan.");
            },
            onFinish: () => {
                isSubmittingAjukan.value = false;
            },
        },
    );
}

function openDetailModal(m) {
    selectedMenu.value = m;
    showDetailModal.value = true;
}

const daftarMenuAlert = ref("");

function handleEditWo(m) {
    daftarMenuAlert.value = "";
    if (m.status_wo === "Diajukan ke Keuangan") {
        daftarMenuAlert.value = "Rancangan menu ini sedang dalam proses verifikasi Keuangan dan tidak dapat diedit saat ini.";
        return;
    }
    if (m.status_wo === "Siap Produksi" || m.status_wo === "Terverifikasi") {
        daftarMenuAlert.value = "Rancangan menu ini telah disetujui/terverifikasi oleh Keuangan dan tidak dapat diedit lagi.";
        return;
    }
    if (m.metode_wo === "manual" || m.raw?.metode_wo === "manual") {
        const targetId = m.uuid || m.raw?.uuid || m.db_id || m.raw?.id;
        router.visit(route("gizi.rancang-menu-manual", { id: targetId }));
        return;
    }
    if (m.uuid || m.db_id) {
        router.visit(route("gizi.rancang-menu", { id: m.uuid || m.db_id, step: "work_order" }));
    } else {
        emit("openRancangMenu");
    }
}

function confirmDeleteWo(m) {
    daftarMenuAlert.value = "";
    const statusLower = (m.status_wo || "").toLowerCase();
    const canDelete =
        statusLower === "draft" || statusLower.includes("ditolak");
    if (!canDelete) {
        daftarMenuAlert.value = `Menu berstatus "${m.status_wo}" tidak dapat dihapus. Hanya menu yang belum siap produksi / belum disetujui (Draft atau Ditolak) yang dapat dihapus.`;
        return;
    }
    menuToDelete.value = m;
    showDeleteConfirmModal.value = true;
}

function executeDeleteWo() {
    if (!menuToDelete.value) return;
    const woTarget = menuToDelete.value.uuid || menuToDelete.value.db_id;
    if (woTarget) {
        isDeleting.value = true;
        router.delete("/gizi/work-order/" + woTarget, {
            preserveScroll: true,
            onSuccess: () => {
                isDeleting.value = false;
                showDeleteConfirmModal.value = false;
                menuToDelete.value = null;
            },
            onError: () => {
                isDeleting.value = false;
            },
        });
    }
}

/*
 * Kalender Pemilihan Tanggal Duplikat Work Order
 * Aturan: 1 tanggal hanya boleh 1 Work Order
 */
const existingWoDatesMap = computed(() => {
    const map = {};
    (props.workOrdersList || []).forEach((w) => {
        if (!w || !w.tanggal_distribusi) return;
        const tgl =
            typeof w.tanggal_distribusi === "string"
                ? w.tanggal_distribusi.substring(0, 10)
                : new Date(w.tanggal_distribusi).toISOString().substring(0, 10);
        map[tgl] = {
            id: w.id,
            nomor_wo: w.nomor_wo,
            nama_menu: w.nama_menu || "Menu MBG",
            status: w.status || "Draft",
            tanggal: tgl,
        };
    });
    return map;
});

function isDuplicateDateTaken(dateStr) {
    if (!dateStr) return false;
    return !!existingWoDatesMap.value[dateStr];
}

function getDuplicateTakenWoInfo(dateStr) {
    if (!dateStr) return null;
    return existingWoDatesMap.value[dateStr] || null;
}

const currentDuplicateDateConflict = computed(() => {
    return getDuplicateTakenWoInfo(duplicateForm.value.tanggal_distribusi);
});

const duplicateTodayStr = computed(() => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

const duplicateTomorrowStr = computed(() => {
    const tom = new Date();
    tom.setDate(tom.getDate() + 1);
    const y = tom.getFullYear();
    const m = String(tom.getMonth() + 1).padStart(2, "0");
    const d = String(tom.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

const isDuplicateTodayTaken = computed(() => isDuplicateDateTaken(duplicateTodayStr.value));
const isDuplicateTomorrowTaken = computed(() => isDuplicateDateTaken(duplicateTomorrowStr.value));

function setDuplicateTanggalHariIni() {
    if (isDuplicateTodayTaken.value) return;
    duplicateForm.value.tanggal_distribusi = duplicateTodayStr.value;
    syncDuplicatePickerMonthWithSelected();
}

function setDuplicateTanggalBesok() {
    if (isDuplicateTomorrowTaken.value) return;
    duplicateForm.value.tanggal_distribusi = duplicateTomorrowStr.value;
    syncDuplicatePickerMonthWithSelected();
}

// Popover / Panel Kalender Duplikasi
const showDuplicateDatePickerPopover = ref(true);
const duplicatePickerCalendarYear = ref(new Date().getFullYear());
const duplicatePickerCalendarMonth = ref(new Date().getMonth());

const NAMA_BULAN_PICKER = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

const duplicatePickerMonthLabel = computed(() => {
    return `${NAMA_BULAN_PICKER[duplicatePickerCalendarMonth.value]} ${duplicatePickerCalendarYear.value}`;
});

function syncDuplicatePickerMonthWithSelected() {
    if (duplicateForm.value.tanggal_distribusi) {
        const parts = duplicateForm.value.tanggal_distribusi.split("-").map(Number);
        if (parts[0] && parts[1]) {
            duplicatePickerCalendarYear.value = parts[0];
            duplicatePickerCalendarMonth.value = parts[1] - 1;
        }
    }
}

function toggleDuplicateDatePickerPopover() {
    showDuplicateDatePickerPopover.value = !showDuplicateDatePickerPopover.value;
    if (showDuplicateDatePickerPopover.value) {
        syncDuplicatePickerMonthWithSelected();
    }
}

function prevDuplicatePickerMonth() {
    if (duplicatePickerCalendarMonth.value === 0) {
        duplicatePickerCalendarMonth.value = 11;
        duplicatePickerCalendarYear.value -= 1;
    } else {
        duplicatePickerCalendarMonth.value -= 1;
    }
}

function nextDuplicatePickerMonth() {
    if (duplicatePickerCalendarMonth.value === 11) {
        duplicatePickerCalendarMonth.value = 0;
        duplicatePickerCalendarYear.value += 1;
    } else {
        duplicatePickerCalendarMonth.value += 1;
    }
}

const duplicatePickerCalendarDays = computed(() => {
    const year = duplicatePickerCalendarYear.value;
    const month = duplicatePickerCalendarMonth.value;

    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    // Monday index 0, Sunday index 6
    let startDayOfWeek = firstDay.getDay() - 1;
    if (startDayOfWeek === -1) startDayOfWeek = 6;

    const days = [];
    const today = duplicateTodayStr.value;

    // Previous month padding
    const prevMonthLastDay = new Date(year, month, 0).getDate();
    for (let i = startDayOfWeek - 1; i >= 0; i--) {
        const dayNum = prevMonthLastDay - i;
        const prevDate = new Date(year, month - 1, dayNum);
        const y = prevDate.getFullYear();
        const m = String(prevDate.getMonth() + 1).padStart(2, "0");
        const d = String(dayNum).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getDuplicateTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: dayNum,
            isCurrentMonth: false,
            isToday: dateStr === today,
            isSelected: dateStr === duplicateForm.value.tanggal_distribusi,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    // Current month days
    const totalDays = lastDay.getDate();
    for (let dayNum = 1; dayNum <= totalDays; dayNum++) {
        const y = year;
        const m = String(month + 1).padStart(2, "0");
        const d = String(dayNum).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getDuplicateTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: dayNum,
            isCurrentMonth: true,
            isToday: dateStr === today,
            isSelected: dateStr === duplicateForm.value.tanggal_distribusi,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    // Next month padding to complete grid
    const remaining = (7 - (days.length % 7)) % 7;
    for (let i = 1; i <= remaining; i++) {
        const nextDate = new Date(year, month + 1, i);
        const y = nextDate.getFullYear();
        const m = String(nextDate.getMonth() + 1).padStart(2, "0");
        const d = String(i).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getDuplicateTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: i,
            isCurrentMonth: false,
            isToday: dateStr === today,
            isSelected: dateStr === duplicateForm.value.tanggal_distribusi,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    return days;
});

function handleSelectDuplicatePickerDate(day) {
    if (day.isTaken) return;
    duplicateForm.value.tanggal_distribusi = day.dateStr;
    syncDuplicatePickerMonthWithSelected();
}

function openDuplicateModal(m) {
    menuToDuplicate.value = m;
    showDuplicateDatePickerPopover.value = true;

    // Kumpulkan tanggal yang sudah digunakan
    const existingDates = new Set(Object.keys(existingWoDatesMap.value));

    // Cari tanggal kandidat berikutnya (mulai dari besok)
    let candidate = new Date();
    candidate.setDate(candidate.getDate() + 1);

    if (m.tanggal) {
        const d = new Date(m.tanggal);
        if (!isNaN(d.getTime())) {
            const nextD = new Date(d);
            nextD.setDate(nextD.getDate() + 1);
            if (nextD > candidate) {
                candidate = nextD;
            }
        }
    }

    let chosenDateStr = candidate.toISOString().substring(0, 10);
    for (let i = 0; i < 60; i++) {
        const str = candidate.toISOString().substring(0, 10);
        if (!existingDates.has(str)) {
            chosenDateStr = str;
            break;
        }
        candidate.setDate(candidate.getDate() + 1);
    }

    duplicateForm.value = {
        tanggal_distribusi: chosenDateStr,
        nama_menu: m.nama || "",
        redirect_to_edit: true,
    };
    syncDuplicatePickerMonthWithSelected();
    showDuplicateModal.value = true;
}

function executeDuplicateWo() {
    if (!menuToDuplicate.value) return;
    if (!duplicateForm.value.tanggal_distribusi) {
        toast.error("Silakan tentukan tanggal distribusi untuk menu baru.");
        return;
    }
    if (currentDuplicateDateConflict.value) {
        toast.error(`Tanggal ${formatTanggalIndo(duplicateForm.value.tanggal_distribusi)} sudah memiliki menu "${currentDuplicateDateConflict.value.nama_menu}" (${currentDuplicateDateConflict.value.nomor_wo}). Silakan pilih tanggal lain yang masih tersedia.`);
        return;
    }
    if (!duplicateForm.value.nama_menu?.trim()) {
        toast.error("Nama menu tidak boleh kosong.");
        return;
    }

    isDuplicating.value = true;

    const woTarget =
        menuToDuplicate.value.uuid ||
        menuToDuplicate.value.db_id ||
        menuToDuplicate.value.id;

    router.post(
        "/gizi/work-order/" + woTarget + "/duplicate",
        duplicateForm.value,
        {
            preserveScroll: true,
            onSuccess: () => {
                isDuplicating.value = false;
                showDuplicateModal.value = false;
                menuToDuplicate.value = null;
            },
            onError: (err) => {
                isDuplicating.value = false;
                toast.error(
                    err?.error ||
                    Object.values(err || {})[0] ||
                    "Gagal menduplikat menu. Silakan coba lagi."
                );
            },
        }
    );
}
</script>

<template>
    <div class="space-y-6">
        <!-- Metrics Ringkasan Menu -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <Card className="bg-white border-slate-200/80 shadow-xs">
                <CardContent className="p-4 flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 border border-blue-100"
                    >
                        <FileSpreadsheet class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider"
                        >
                            Total Menu
                        </p>
                        <h3
                            class="text-lg sm:text-xl font-extrabold text-blue-900 mt-0.5"
                        >
                            {{ daftarMenuList.length }} Menu
                        </h3>
                    </div>
                </CardContent>
            </Card>

            <Card className="bg-white border-slate-200/80 shadow-xs">
                <CardContent className="p-4 flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-100"
                    >
                        <Users class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider"
                        >
                            Total Porsi
                        </p>
                        <h3
                            class="text-lg sm:text-xl font-extrabold text-emerald-900 mt-0.5 tabular-nums"
                        >
                            {{
                                totalPorsiSummary.totalPm.toLocaleString(
                                    "id-ID",
                                )
                            }}
                            Porsi
                        </h3>
                        <div
                            class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-600 tabular-nums"
                        >
                            <span>
                                Normal:
                                <strong class="font-semibold text-slate-800">{{
                                    totalPorsiSummary.totalPm.toLocaleString(
                                        "id-ID",
                                    )
                                }}</strong>
                            </span>
                            <span>
                                · Tambahan:
                                <strong class="font-semibold text-slate-800">{{
                                    totalPorsiSummary.totalTambahan.toLocaleString(
                                        "id-ID",
                                    )
                                }}</strong>
                            </span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card className="bg-white border-slate-200/80 shadow-xs">
                <CardContent className="p-4 flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 border border-amber-100"
                    >
                        <Coins class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider"
                        >
                            Pagu Porsi Kecil
                        </p>
                        <h3
                            class="text-lg sm:text-xl font-bold text-amber-900 mt-0.5"
                        >
                            Rp 8.000
                            <span
                                class="text-[10px] text-emerald-600 font-bold bg-emerald-50 px-1 py-0.5 rounded"
                                >Standar BGN</span
                            >
                        </h3>
                    </div>
                </CardContent>
            </Card>

            <Card className="bg-white border-slate-200/80 shadow-xs">
                <CardContent className="p-4 flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0 border border-indigo-100"
                    >
                        <Utensils class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider"
                        >
                            Pagu Porsi Besar
                        </p>
                        <h3
                            class="text-lg sm:text-xl font-bold text-indigo-900 mt-0.5"
                        >
                            Rp 10.000
                            <span
                                class="text-[10px] text-emerald-600 font-bold bg-emerald-50 px-1 py-0.5 rounded"
                                >Standar BGN</span
                            >
                        </h3>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Filter Waktu: Reusable PeriodDateFilterBar -->
        <PeriodDateFilterBar
            v-model:startDate="filterStartDate"
            v-model:endDate="filterEndDate"
            v-model:mode="filterDateMode"
            v-model:periodeId="filterPeriodeId"
            v-model:isAllTime="isFilterAllTime"
        />

        <!-- Toolbar Kontrol & Tombol Aksi Rancang Menu -->
        <div
            class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 bg-white p-3.5 sm:p-4 rounded-2xl border border-slate-200/90 shadow-2xs"
        >
            <div class="flex flex-1 items-center gap-2.5 flex-wrap">
                <div class="relative flex-1 min-w-[220px]">
                    <Search
                        class="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-500"
                        aria-hidden="true"
                    />
                    <label class="sr-only" for="gizi-daftar-search">Cari daftar menu</label>
                    <input
                        id="gizi-daftar-search"
                        v-model="searchDaftarMenu"
                        type="text"
                        placeholder="Cari menu, sub menu, kode WO, atau tanggal..."
                        class="w-full h-10 pl-9 pr-8 text-xs rounded-xl border border-slate-200 bg-slate-50 hover:bg-white transition-colors text-slate-800 placeholder-slate-500 font-medium"
                    />
                    <button
                        v-if="searchDaftarMenu"
                        @click="searchDaftarMenu = ''"
                        type="button"
                        aria-label="Hapus pencarian menu"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-800 p-1 rounded-md cursor-pointer"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>

                <div class="w-full sm:w-auto">
                    <label class="sr-only" for="gizi-daftar-status">Filter status WO</label>
                    <select
                        id="gizi-daftar-status"
                        v-model="statusFilterDaftarMenu"
                        class="w-full sm:w-auto h-10 px-3.5 text-xs font-semibold rounded-xl border border-slate-200 bg-slate-50 hover:bg-white text-slate-700 transition-colors cursor-pointer"
                    >
                        <option value="semua">Semua Status WO</option>
                        <option value="Draft">Draft</option>
                        <option value="Diajukan ke Keuangan">
                            Diajukan ke Keuangan
                        </option>
                        <option value="Siap Produksi">
                            Siap Produksi / Terverifikasi
                        </option>
                        <option value="Ditolak">Ditolak</option>
                    </select>
                </div>
            </div>

            <!-- Tombol Aksi Toolbar: Export & Rancang Menu -->
            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <!-- Dropdown Export -->
                <div class="relative flex-1 sm:flex-initial text-left">
                    <button
                        type="button"
                        @click.stop="showRekapDropdown = !showRekapDropdown"
                        class="w-full sm:w-auto bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs px-3.5 py-2.5 rounded-xl shadow-2xs transition-all flex items-center justify-center gap-1.5 cursor-pointer"
                        title="Export daftar menu sesuai rentang filter (per tanggal)"
                    >
                        <Download class="h-3.5 w-3.5 text-emerald-600" />
                        <span>Export</span>
                        <ChevronDown class="h-3 w-3 text-slate-400" />
                    </button>

                    <div
                        v-if="showRekapDropdown"
                        class="origin-top-right absolute right-0 mt-1.5 w-48 rounded-xl shadow-lg bg-white border border-slate-200 py-1.5 z-50 text-xs"
                    >
                        <button
                            type="button"
                            @click="handleExportRekapExcel"
                            class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                        >
                            <FileSpreadsheet class="h-4 w-4 text-emerald-600 shrink-0" />
                            <span>Export Excel</span>
                        </button>
                        <button
                            type="button"
                            @click="handleExportRekapPdf"
                            class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-rose-50 hover:text-rose-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                        >
                            <FileText class="h-4 w-4 text-rose-600 shrink-0" />
                            <span>Export PDF</span>
                        </button>
                    </div>

                    <!-- Overlay backdrop jika dropdown terbuka -->
                    <div
                        v-if="showRekapDropdown"
                        class="fixed inset-0 z-40"
                        @click="showRekapDropdown = false"
                    ></div>
                </div>

                <div class="relative flex-1 sm:flex-initial text-left">
                    <Button
                        type="button"
                        @click.stop="showRancangDropdown = !showRancangDropdown; showRekapDropdown = false"
                        className="w-full sm:w-auto bg-primary hover:bg-primary/90 text-white font-bold text-xs px-4 py-2.5 rounded-xl shadow-xs transition-all flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <Plus class="h-4 w-4" />
                        <span>Rancang Menu</span>
                        <ChevronDown class="h-3.5 w-3.5 opacity-80" />
                    </Button>

                    <div
                        v-if="showRancangDropdown"
                        class="origin-top-right absolute right-0 mt-1.5 w-48 rounded-xl shadow-lg bg-white border border-slate-200 py-1.5 z-50 text-xs"
                    >
                        <button
                            type="button"
                            @click="handleNewRancangMenu('otomatis')"
                            class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                        >
                            <Sparkles class="h-4 w-4 text-blue-600 shrink-0" />
                            <span>Otomatis</span>
                        </button>
                        <button
                            type="button"
                            @click="handleNewRancangMenu('manual')"
                            class="w-full text-left px-3.5 py-2 font-semibold text-slate-700 hover:bg-amber-50 hover:text-amber-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                        >
                            <Edit3 class="h-4 w-4 text-amber-600 shrink-0" />
                            <span>Manual</span>
                        </button>
                    </div>

                    <div
                        v-if="showRancangDropdown"
                        class="fixed inset-0 z-40"
                        @click="showRancangDropdown = false"
                    ></div>
                </div>
            </div>
        </div>

        <!-- Card Tabel Utama Daftar Menu -->
        <div
            class="border border-slate-200/90 rounded-2xl overflow-hidden shadow-2xs bg-white"
        >
            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-[1050px] text-left text-xs border-collapse"
                >
                    <thead>
                        <tr
                            class="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-700 uppercase tracking-wider select-none"
                        >
                            <th class="py-3.5 px-4 w-12 text-center">No</th>
                            <th class="py-3.5 px-4 min-w-[180px]">
                                Kode WO & Tanggal Distribusi
                            </th>
                            <th class="py-3.5 px-5 min-w-[280px]">
                                Nama Menu & Sub Menu
                            </th>
                            <th class="py-3.5 px-4 text-center min-w-[130px]">
                                Total PM
                            </th>
                            <th class="py-3.5 px-4 min-w-[170px]">
                                Riwayat Waktu
                            </th>
                            <th class="py-3.5 px-4 text-center min-w-[130px]">
                                Status WO
                            </th>
                            <th class="py-3.5 px-4 text-center min-w-[110px]">
                                Perubahan
                            </th>
                            <th class="py-3.5 px-4 text-center min-w-[170px]">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(menu, index) in filteredDaftarMenu"
                            :key="menu.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <!-- 1. No Urut -->
                            <td
                                class="py-4 px-4 text-center font-bold text-slate-400"
                            >
                                {{ index + 1 }}
                            </td>

                            <!-- 2. Kode WO & Tanggal Distribusi -->
                            <td class="py-4 px-4">
                                <div class="space-y-1.5">
                                    <div>
                                        <span
                                            class="font-bold text-xs text-primary bg-primary/10 px-2.5 py-0.5 rounded inline-block"
                                        >
                                            {{ menu.id }}
                                        </span>
                                    </div>
                                    <p
                                        class="text-xs font-semibold text-slate-700 flex items-center gap-1.5"
                                    >
                                        <Calendar
                                            class="h-3.5 w-3.5 text-slate-400 shrink-0"
                                        />
                                        <span>{{
                                            formatTanggalIndo(menu.tanggal)
                                        }}</span>
                                    </p>
                                </div>
                            </td>

                            <!-- 3. Nama Menu & Sub Menu -->
                            <td class="py-4 px-5 max-w-md">
                                <!-- Tampilan Ringkasan Terpisah Per Menu (jika > 1 menu) -->
                                <div v-if="menu.menus && menu.menus.length > 1" class="space-y-2.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-black bg-primary/10 text-primary border border-primary/20">
                                            {{ menu.menus.length }} Menu dalam 1 WO
                                        </span>
                                    </div>
                                    <div
                                        v-for="(mv, mIdx) in menu.menus"
                                        :key="mv.menu_key || mIdx"
                                        class="p-2.5 rounded-xl bg-slate-50/80 border border-slate-200/80 space-y-1.5"
                                    >
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <span class="text-xs font-extrabold text-slate-900">
                                                <span class="text-primary">{{ mv.label || `Menu ${mIdx + 1}` }}:</span>
                                                {{ mv.nama_menu || '-' }}
                                            </span>
                                            <span
                                                v-if="mv.total_pm !== undefined || mv.total_pk !== undefined || mv.total_pb !== undefined"
                                                class="text-[10px] font-bold text-slate-600 bg-white px-2 py-0.5 rounded-md border border-slate-200"
                                            >
                                                {{ (mv.total_pm ?? ((mv.total_pk || 0) + (mv.total_pb || 0))).toLocaleString('id-ID') }} PM
                                                <span class="text-slate-400">({{ mv.total_pk || 0 }} PK / {{ mv.total_pb || 0 }} PB)</span>
                                            </span>
                                        </div>
                                        <div
                                            v-if="Array.isArray(mv.sub_menus) && mv.sub_menus.filter(Boolean).length > 0"
                                            class="flex items-center gap-1 flex-wrap"
                                        >
                                            <span
                                                v-for="(sm, smIdx) in mv.sub_menus.filter(Boolean)"
                                                :key="smIdx"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white text-slate-700 border border-slate-200/80"
                                            >
                                                {{ sm }}
                                            </span>
                                        </div>
                                        <div
                                            v-if="getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).length > 0"
                                            class="text-[10px] text-slate-600 leading-relaxed pt-0.5"
                                        >
                                            <template v-if="getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).length <= 3 || expandedKpmCards[`${menu.id}_${mv.menu_key || mIdx}`]">
                                                <span class="font-bold text-slate-700">KPM ({{ getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).length }}):</span>
                                                {{ getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).join(', ') }}
                                                <button
                                                    v-if="getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).length > 3"
                                                    type="button"
                                                    @click="toggleExpandedKpmCard(`${menu.id}_${mv.menu_key || mIdx}`)"
                                                    class="ml-1 text-primary font-bold hover:underline cursor-pointer"
                                                >
                                                    (Tutup)
                                                </button>
                                            </template>
                                            <template v-else>
                                                <span class="font-bold text-slate-700">KPM:</span>
                                                {{ getKpmLabelsForMenuVariant(menu, mv.menu_key || `menu_${mIdx + 1}`).length }} Kelompok Penerima Manfaat
                                                <button
                                                    type="button"
                                                    @click="toggleExpandedKpmCard(`${menu.id}_${mv.menu_key || mIdx}`)"
                                                    class="ml-1 text-primary font-bold hover:underline cursor-pointer"
                                                >
                                                    (Lihat daftar)
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tampilan Standar (1 Menu) -->
                                <div v-else class="space-y-1.5">
                                    <h4
                                        class="font-bold text-slate-900 leading-snug text-xs sm:text-sm"
                                    >
                                        {{ menu.nama }}
                                    </h4>

                                    <!-- Daftar Sub Menu Chips -->
                                    <div
                                        v-if="
                                            menu.sub_menus &&
                                            menu.sub_menus.length > 0
                                        "
                                        class="flex items-center gap-1.5 flex-wrap pt-0.5"
                                    >
                                        <span
                                            v-for="(sm, smIdx) in menu.sub_menus"
                                            :key="smIdx"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-slate-100/90 text-slate-700 border border-slate-200/80"
                                        >
                                            {{ sm }}
                                        </span>
                                    </div>

                                    <!-- Sub Menu Alergi jika ada -->
                                    <div
                                        v-if="
                                            menu.sub_menu_alergi &&
                                            menu.sub_menu_alergi.length > 0
                                        "
                                        class="flex items-center gap-1.5 flex-wrap pt-0.5"
                                    >
                                        <span
                                            v-for="(
                                                sma, smaIdx
                                            ) in menu.sub_menu_alergi"
                                            :key="'al-' + smaIdx"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                        >
                                            Pengganti Alergi: {{ sma }}
                                        </span>
                                    </div>

                                    <!-- Nutrisi Ringkas Tambahan (Fallback jika sub menu belum diisi) -->
                                    <div
                                        v-if="
                                            (!menu.sub_menus ||
                                                menu.sub_menus.length === 0) &&
                                            (menu.energi_pk || menu.energi_pb)
                                        "
                                        class="flex items-center gap-1.5 flex-wrap text-[10.5px] font-medium text-slate-500"
                                    >
                                        <span
                                            class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold text-[10px]"
                                        >
                                            PK: {{ menu.energi_pk }} kkal
                                        </span>
                                        <span
                                            class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 font-bold text-[10px]"
                                        >
                                            PB: {{ menu.energi_pb }} kkal
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <!-- 4. Total PM -->
                            <td class="py-3.5 px-4 text-left align-top min-w-[220px]">
                                <template
                                    v-for="pb in [getPorsiBreakdown(menu)]"
                                    :key="'pb-' + menu.id"
                                >
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="font-bold text-slate-900 text-xs sm:text-sm tabular-nums">
                                            {{ pb.totalPm.toLocaleString("id-ID") }}
                                            <span class="text-[11px] font-semibold text-slate-500">PM</span>
                                        </span>
                                        <span class="text-[11px] font-medium text-slate-600 tabular-nums">
                                            {{ pb.totalPk.toLocaleString("id-ID") }} PK /
                                            {{ pb.totalPb.toLocaleString("id-ID") }} PB
                                        </span>
                                    </div>

                                    <!-- Rincian Normal & Alergi -->
                                    <div class="mt-1.5 pt-1.5 border-t border-slate-100 space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-[11px]">
                                            <span class="text-slate-600 font-medium">Porsi Normal</span>
                                            <span class="font-semibold text-slate-800 tabular-nums">
                                                {{ pb.normalPm.toLocaleString("id-ID") }} PM
                                            </span>
                                        </div>

                                        <div v-if="pb.alergiList.length > 0" class="space-y-0.5">
                                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                                <span class="inline-flex items-center gap-1 text-amber-800 font-medium">
                                                    <AlertTriangle class="h-3 w-3 text-amber-600 shrink-0" aria-hidden="true" />
                                                    Alergi
                                                </span>
                                                <span class="font-semibold text-amber-800 tabular-nums">
                                                    {{ pb.totalAlergi.toLocaleString("id-ID") }} PM
                                                </span>
                                            </div>
                                            <div class="text-[10.5px] text-slate-600 pl-4 leading-snug">
                                                {{
                                                    pb.alergiList
                                                        .map((a) => `${a.jenis} (${Number(a.jumlah).toLocaleString("id-ID")})`)
                                                        .join(", ")
                                                }}
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Rincian Porsi Tambahan -->
                                    <div
                                        v-if="pb.tambahanItems.length > 0"
                                        class="mt-1.5 pt-1.5 border-t border-slate-100 space-y-0.5"
                                    >
                                        <div class="flex items-center justify-between gap-2 text-[10.5px] font-semibold text-slate-500">
                                            <span>Porsi Tambahan</span>
                                            <span class="tabular-nums">+{{ pb.tambahanTotal.toLocaleString("id-ID") }}</span>
                                        </div>
                                        <div
                                            v-for="item in pb.tambahanItems"
                                            :key="item.key"
                                            class="flex items-center justify-between gap-2 text-[11px]"
                                        >
                                            <span class="text-slate-600">{{ item.label }}</span>
                                            <span class="font-medium text-slate-800 tabular-nums">
                                                {{ item.total.toLocaleString("id-ID") }}
                                                <span class="text-[10px] text-slate-500 font-normal">
                                                    ({{ item.pk }} PK / {{ item.pb }} PB)
                                                </span>
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 text-[11px] pt-1 mt-1 border-t border-dashed border-slate-200">
                                            <span class="font-semibold text-slate-700">Total Produksi</span>
                                            <span class="font-bold text-slate-900 tabular-nums">
                                                {{ pb.totalProduksi.toLocaleString("id-ID") }} porsi
                                            </span>
                                        </div>
                                    </div>
                                </template>
                            </td>

                            <!-- 5. Riwayat Waktu -->
                            <td
                                class="py-4 px-4 whitespace-nowrap text-[10.5px]"
                            >
                                <div class="text-slate-500">
                                    <span class="text-slate-400">Dibuat:</span>
                                    {{ formatDateTimeIndo(menu.created_at) }}
                                </div>
                                <div class="text-slate-500 mt-0.5">
                                    <span class="text-slate-400"
                                        >Diperbarui:</span
                                    >
                                    {{ formatDateTimeIndo(menu.updated_at) }}
                                </div>
                                <div
                                    v-if="
                                        menu.diajukan_pada &&
                                        menu.status_wo ===
                                            'Diajukan ke Keuangan'
                                    "
                                    class="text-blue-700 font-semibold mt-0.5"
                                >
                                    Diajukan:
                                    {{ formatDateTimeIndo(menu.diajukan_pada) }}
                                </div>
                                <div
                                    v-if="
                                        menu.disetujui_pada &&
                                        (menu.status_wo === 'Siap Produksi' ||
                                            menu.status_wo === 'Terverifikasi')
                                    "
                                    class="text-emerald-700 font-semibold mt-0.5"
                                >
                                    Disetujui:
                                    {{
                                        formatDateTimeIndo(menu.disetujui_pada)
                                    }}
                                </div>
                                <div
                                    v-if="
                                        menu.ditolak_pada &&
                                        (menu.status_wo === 'Ditolak' ||
                                            menu.status_wo === 'Ditolak Keuangan' ||
                                            menu.status_wo === 'Draft')
                                    "
                                    class="text-rose-700 font-semibold mt-0.5"
                                >
                                    Ditolak:
                                    {{ formatDateTimeIndo(menu.ditolak_pada) }}
                                </div>
                            </td>

                            <!-- 6. Status WO -->
                            <td class="py-4 px-4 text-center">
                                <div class="flex flex-wrap items-center justify-center gap-1.5">
                                    <span
                                        :class="[
                                            'px-2.5 py-1 text-[10.5px] font-bold rounded-lg border inline-block whitespace-nowrap',
                                            menu.status_wo === 'Siap Produksi' ||
                                            menu.status_wo === 'Terverifikasi'
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-300'
                                                : menu.status_wo ===
                                                    'Diajukan ke Keuangan'
                                                  ? 'bg-blue-50 text-blue-700 border-blue-300'
                                                  : menu.status_wo === 'Ditolak' ||
                                                      menu.status_wo === 'Ditolak Keuangan'
                                                    ? 'bg-rose-50 text-rose-700 border-rose-300'
                                                    : 'bg-amber-50 text-amber-700 border-amber-300',
                                        ]"
                                    >
                                        {{ menu.status_wo }}
                                    </span>
                                    <span
                                        v-if="menu.status_wo === 'Draft' && hasPreviousRejection(menu)"
                                        class="px-2.5 py-1 text-[10.5px] font-bold rounded-lg border inline-block whitespace-nowrap bg-rose-50 text-rose-700 border-rose-300"
                                    >
                                        Ditolak Keuangan
                                    </span>
                                    <span
                                        v-if="menu.status_wo === 'Siap Produksi' || menu.status_wo === 'Terverifikasi'"
                                        :class="[
                                            'px-2 py-0.5 text-[10px] font-bold rounded-md border inline-block whitespace-nowrap',
                                            hasKeuanganRevision(menu)
                                                ? 'bg-amber-50 text-amber-800 border-amber-300'
                                                : 'bg-slate-100 text-slate-600 border-slate-200',
                                        ]"
                                    >
                                        {{ hasKeuanganRevision(menu) ? "Diperbaiki" : "Tidak Ada Perbaikan" }}
                                    </span>
                                    <span
                                        v-if="getManualDokumenStatus(menu).isManual"
                                        :class="[
                                            'px-2 py-0.5 text-[10px] font-bold rounded-md border inline-block whitespace-nowrap tabular-nums',
                                            getManualDokumenStatus(menu).isComplete
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                : 'bg-rose-50 text-rose-700 border-rose-300',
                                        ]"
                                    >
                                        {{
                                            getManualDokumenStatus(menu).isComplete
                                                ? "Dokumen 4/4"
                                                : `Wajib Dokumen: ${getManualDokumenStatus(menu).filledCount}/4`
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="hasPreviousRejection(menu)"
                                    class="mt-1.5 flex justify-center"
                                >
                                    <button
                                        type="button"
                                        @click.stop="openCatatanPenolakanModal(menu)"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 text-[10.5px] font-semibold transition-colors cursor-pointer"
                                        title="Lihat catatan penolakan dari Keuangan"
                                    >
                                        <MessageSquareText class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <span>Lihat Catatan</span>
                                    </button>
                                </div>
                            </td>

                            <!-- 7. Perubahan -->
                            <td class="py-4 px-4 text-center whitespace-nowrap">
                                <span
                                    v-if="getKeuanganRevisionCount(menu) > 0"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg border bg-amber-50 text-amber-800 border-amber-200 text-[11px] font-bold tabular-nums"
                                >
                                    {{ getKeuanganRevisionCount(menu) }} Kali
                                </span>
                                <span
                                    v-else
                                    class="text-[11px] font-medium text-slate-400 tabular-nums"
                                >
                                    0 Kali
                                </span>
                            </td>

                            <!-- 8. Aksi -->
                            <td class="py-4 px-4 text-center whitespace-nowrap min-w-[170px]">
                                <div
                                    class="flex items-center justify-center gap-1.5 flex-nowrap whitespace-nowrap"
                                >
                                    <!-- Tombol Lanjutkan / Ajukan khusus status Draft -->
                                    <template v-if="menu.status_wo === 'Draft'">
                                        <button
                                            v-if="isDraftComplete(menu)"
                                            type="button"
                                            @click.stop="openAjukanConfirmModal(menu)"
                                            class="h-8 px-2.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0 font-bold text-[11px]"
                                            :title="hasPreviousRejection(menu) ? 'Ajukan kembali Work Order yang telah diperbaiki ke Keuangan' : 'Seluruh data sudah terisi. Ajukan Work Order ke Keuangan'"
                                        >
                                            <Send class="h-3 w-3 shrink-0" aria-hidden="true" />
                                            <span>{{ hasPreviousRejection(menu) ? "Ajukan Kembali" : "Ajukan" }}</span>
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            @click.stop="handleEditWo(menu)"
                                            class="h-8 px-2.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0 font-bold text-[11px]"
                                            title="Lanjutkan melengkapi rancangan menu yang masih belum selesai"
                                        >
                                            <span>Lanjutkan</span>
                                            <ArrowRight class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        </button>
                                    </template>

                                    <!-- Tombol Perbaiki khusus status Ditolak / Ditolak Keuangan -->
                                    <button
                                        v-if="menu.status_wo === 'Ditolak' || menu.status_wo === 'Ditolak Keuangan'"
                                        type="button"
                                        @click.stop="handleEditWo(menu)"
                                        class="h-8 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-300 flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0 font-bold text-[11px]"
                                        title="Perbaiki rancangan menu yang ditolak Keuangan"
                                    >
                                        <Edit3 class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <span>Perbaiki</span>
                                    </button>

                                    <!-- Tombol Dokumen Wajib khusus Menu Manual -->
                                    <button
                                        v-if="getManualDokumenStatus(menu).isManual"
                                        type="button"
                                        @click.stop="openManualDokumenModal(menu)"
                                        :class="[
                                            'h-8 px-2.5 rounded-lg border flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0 font-bold text-[11px] tabular-nums',
                                            getManualDokumenStatus(menu).isComplete
                                                ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-300'
                                                : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-300',
                                        ]"
                                        :title="
                                            getManualDokumenStatus(menu).isComplete
                                                ? 'Kelengkapan dokumen manual (4/4)'
                                                : `Wajib lengkapi dokumen: ${getManualDokumenStatus(menu).missingLabels.join(', ')}`
                                        "
                                    >
                                        <FileText class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <span>Dokumen ({{ getManualDokumenStatus(menu).filledCount }}/4)</span>
                                    </button>

                                    <!-- Tombol Dropdown Aksi (Lihat, Edit, Duplikat, Hapus) -->
                                    <div class="relative shrink-0">
                                        <button
                                            type="button"
                                            @click.stop="toggleActionMenu(menu, $event)"
                                            class="h-8 px-2.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200/80 flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0 font-bold text-[11px]"
                                            :class="{ 'bg-slate-200 text-slate-900 border-slate-400': openActionMenuId === menu.id }"
                                            title="Pilihan Aksi Menu (Lihat, Edit, Duplikat, Hapus)"
                                        >
                                            <span>Aksi</span>
                                            <ChevronDown class="h-3 w-3 opacity-60 transition-transform duration-150" :class="{ 'rotate-180': openActionMenuId === menu.id }" />
                                        </button>
                                    </div>

                                    <!-- Divider Pemisah -->
                                    <span
                                        class="h-4 w-px bg-slate-200 mx-0.5 shrink-0"
                                    ></span>

                                    <div class="relative shrink-0">
                                        <button
                                            type="button"
                                            aria-label="Export dokumen menu (Excel, PDF)"
                                            @click.stop="toggleDownloadMenu(menu, $event)"
                                            class="h-9 px-2.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 flex items-center gap-1 shadow-2xs transition-colors cursor-pointer shrink-0"
                                            :class="{ 'bg-slate-200 text-slate-900 border-slate-400': openDownloadMenuId === menu.id }"
                                            title="Export Dokumen (Excel, PDF)"
                                        >
                                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                            <ChevronDown class="h-3 w-3 opacity-70" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="filteredDaftarMenu.length === 0">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-400 font-semibold"
                            >
                                <div
                                    class="flex flex-col items-center justify-center gap-2"
                                >
                                    <FileSpreadsheet
                                        class="h-8 w-8 text-slate-300"
                                    />
                                    <p>
                                        Tidak ada menu yang sesuai dengan filter
                                        pencarian.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODAL PREVIEW DETAIL LENGKAP WORK ORDER (PARTIAL STEP REVIEW RANCANG MENU) -->
        <GiziWorkOrderDetailModal
            :show="showDetailModal"
            :work-order="selectedMenu"
            :format-rupiah="formatRupiah"
            :format-tanggal-indo="formatTanggalIndo"
            @close="showDetailModal = false"
        />

        <!-- MODAL DUPLIKAT WORK ORDER -->
        <Modal
            :show="showDuplicateModal"
            max-width="lg"
            @close="showDuplicateModal = false"
        >
            <div v-if="menuToDuplicate" class="p-6 space-y-5">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="h-11 w-11 rounded-2xl bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0 shadow-xs"
                        >
                            <Copy class="h-5 w-5" />
                        </div>
                        <div>
                            <h4 class="text-base font-extrabold text-slate-900">
                                Duplikat Rancangan Menu
                            </h4>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Salin resep, sub-menu, porsi, dan sasaran ke tanggal distribusi baru.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal duplikat"
                        @click="showDuplicateModal = false"
                        class="h-9 w-9 rounded-lg hover:bg-slate-100 text-slate-600 hover:text-slate-900 flex items-center justify-center transition-colors cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <!-- Info Menu Sumber -->
                <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200/80 text-xs space-y-1.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        Menu Sumber:
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800 text-[13px]">
                            {{ menuToDuplicate.nama }}
                        </span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                            {{ menuToDuplicate.id }}
                        </span>
                    </div>
                    <div class="text-slate-500 text-[11px] flex items-center gap-2">
                        <span>Tanggal Distribusi Asal: <strong class="text-slate-700">{{ formatTanggalIndo(menuToDuplicate.tanggal) }}</strong></span>
                        <span>•</span>
                        <span>Status Asal: <strong class="text-slate-700">{{ menuToDuplicate.status_wo }}</strong></span>
                    </div>
                </div>

                <!-- Form Duplikasi -->
                <form @submit.prevent="executeDuplicateWo" class="space-y-4">
                    <!-- Pemilihan Tanggal Distribusi Interaktif (Kalender MBG) -->
                    <div>
                        <div class="flex items-center justify-between gap-1 mb-1.5">
                            <label class="text-xs font-bold text-slate-700 block truncate">
                                Tanggal Distribusi Baru <span class="text-rose-500">*</span>
                            </label>
                            <div class="flex items-center gap-1.5 shrink-0 text-[10.5px] font-bold">
                                <button
                                    type="button"
                                    @click="setDuplicateTanggalHariIni"
                                    :class="isDuplicateTodayTaken ? 'text-slate-400 cursor-not-allowed line-through' : 'text-indigo-600 hover:underline cursor-pointer'"
                                    :title="isDuplicateTodayTaken ? `Hari ini sudah ada WO: ${getDuplicateTakenWoInfo(duplicateTodayStr)?.nama_menu}` : 'Pilih Tanggal Hari Ini'"
                                >
                                    Hari Ini
                                </button>
                                <span class="text-slate-300">•</span>
                                <button
                                    type="button"
                                    @click="setDuplicateTanggalBesok"
                                    :class="isDuplicateTomorrowTaken ? 'text-slate-400 cursor-not-allowed line-through' : 'text-indigo-600 hover:underline cursor-pointer'"
                                    :title="isDuplicateTomorrowTaken ? `Besok sudah ada WO: ${getDuplicateTakenWoInfo(duplicateTomorrowStr)?.nama_menu}` : 'Pilih Tanggal Besok'"
                                >
                                    Besok
                                </button>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="toggleDuplicateDatePickerPopover"
                            class="w-full flex items-center justify-between gap-2 text-xs font-semibold rounded-xl border p-2.5 bg-white cursor-pointer transition-colors shadow-2xs hover:border-blue-400 text-left"
                            :class="[
                                currentDuplicateDateConflict
                                    ? 'border-rose-400 ring-2 ring-rose-200 bg-rose-50/30 text-rose-950'
                                    : 'border-slate-300 text-slate-800'
                            ]"
                            title="Klik untuk membuka/menutup kalender pemilihan tanggal"
                        >
                            <div class="flex items-center gap-2 truncate">
                                <Calendar class="h-4 w-4 shrink-0" :class="currentDuplicateDateConflict ? 'text-rose-600' : 'text-blue-700'" aria-hidden="true" />
                                <span class="font-bold truncate">
                                    {{ formatTanggalIndo(duplicateForm.tanggal_distribusi) }}
                                </span>
                                <span class="text-xs text-slate-600 font-mono hidden sm:inline">
                                    ({{ duplicateForm.tanggal_distribusi }})
                                </span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span
                                    v-if="currentDuplicateDateConflict"
                                    class="text-xs font-bold px-2 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-300"
                                >
                                    Sudah Ada WO
                                </span>
                                <span
                                    v-else
                                    class="text-xs font-semibold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300"
                                >
                                    Tersedia
                                </span>
                                <ChevronDown class="h-3.5 w-3.5 text-slate-600 transition-transform duration-200" :class="showDuplicateDatePickerPopover ? 'rotate-180 text-blue-700' : ''" aria-hidden="true" />
                            </div>
                        </button>

                        <div
                            v-if="showDuplicateDatePickerPopover"
                            class="mt-2.5 bg-slate-50 rounded-2xl border border-slate-200 p-3.5 space-y-3"
                        >
                            <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                                <button
                                    type="button"
                                    aria-label="Bulan sebelumnya"
                                    @click.stop="prevDuplicatePickerMonth"
                                    class="p-2 rounded-lg hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer"
                                    title="Bulan Sebelumnya"
                                >
                                    <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <div class="text-xs font-bold text-slate-800">
                                    {{ duplicatePickerMonthLabel }}
                                </div>
                                <button
                                    type="button"
                                    aria-label="Bulan berikutnya"
                                    @click.stop="nextDuplicatePickerMonth"
                                    class="p-2 rounded-lg hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer"
                                    title="Bulan Berikutnya"
                                >
                                    <ChevronRight class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>

                            <!-- Header Nama Hari (Sen - Min) -->
                            <div class="grid grid-cols-7 gap-1 text-center text-[10.5px] font-bold text-slate-500 uppercase">
                                <span class="py-1">Sen</span>
                                <span class="py-1">Sel</span>
                                <span class="py-1">Rab</span>
                                <span class="py-1">Kam</span>
                                <span class="py-1">Jum</span>
                                <span class="py-1 text-amber-600">Sab</span>
                                <span class="py-1 text-rose-600">Min</span>
                            </div>

                            <!-- Grid Tanggal Kalender -->
                            <div class="grid grid-cols-7 gap-1 text-center">
                                <button
                                    v-for="(day, dIdx) in duplicatePickerCalendarDays"
                                    :key="'dup-day-' + dIdx + '-' + day.dateStr"
                                    type="button"
                                    @click.stop="handleSelectDuplicatePickerDate(day)"
                                    :disabled="day.isTaken"
                                    :title="day.isTaken ? `SUDAH ADA WO: ${day.takenInfo.nama_menu} (${day.takenInfo.nomor_wo} - Status: ${day.takenInfo.status})` : `Pilih tanggal ${day.dateStr}`"
                                    class="h-9 relative rounded-xl text-xs font-bold transition flex flex-col items-center justify-center select-none"
                                    :class="[
                                        day.isTaken
                                            ? 'bg-rose-50/90 border border-rose-300 text-rose-600 cursor-not-allowed opacity-80'
                                            : day.isSelected
                                              ? 'bg-indigo-600 text-white font-extrabold shadow-md ring-2 ring-indigo-300'
                                              : day.isToday
                                                ? 'border border-indigo-500 text-indigo-600 hover:bg-indigo-50 cursor-pointer'
                                                : day.isCurrentMonth
                                                  ? 'text-slate-800 hover:bg-white hover:shadow-xs cursor-pointer'
                                                  : 'text-slate-300 hover:bg-slate-100 cursor-pointer'
                                    ]"
                                >
                                    <span :class="day.isTaken ? 'line-through text-rose-500 text-[11px]' : ''">
                                        {{ day.dayNumber }}
                                    </span>

                                    <!-- Indikator Tag Jika Sudah Ada WO -->
                                    <span
                                        v-if="day.isTaken"
                                        class="text-[7.5px] font-black text-rose-700 leading-none tracking-tighter"
                                    >
                                        WO ADA
                                    </span>
                                    <!-- Dot jika hari ini dan belum dipilih -->
                                    <span
                                        v-else-if="day.isToday && !day.isSelected"
                                        class="h-1 w-1 rounded-full bg-indigo-600 mt-0.5"
                                    ></span>
                                </button>
                            </div>

                            <!-- Legenda Popover -->
                            <div class="pt-2 border-t border-slate-200/80 space-y-1.5">
                                <div class="flex items-center justify-between text-[10px] text-slate-500 font-semibold px-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="h-2.5 w-2.5 rounded bg-rose-100 border border-rose-400"></span>
                                        <span>Sudah Ada WO (Terkunci)</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="h-2.5 w-2.5 rounded bg-indigo-600"></span>
                                        <span>Terpilih</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="h-2.5 w-2.5 rounded bg-white border border-slate-300"></span>
                                        <span>Tersedia</span>
                                    </div>
                                </div>
                                <p class="text-[9.5px] text-slate-400 leading-tight">
                                    * 1 tanggal hanya diperbolehkan 1 Work Order (termasuk status Draft).
                                </p>
                            </div>
                        </div>

                        <!-- Pesan Peringatan Jika Tanggal Sudah Memiliki WO (Conflict Alert) -->
                        <div
                            v-if="currentDuplicateDateConflict"
                            class="p-3 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-800 space-y-1 mt-2 shadow-2xs"
                        >
                            <div class="font-extrabold flex items-center gap-1.5 text-rose-900">
                                <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0" />
                                <span>Tanggal Ini Sudah Memiliki Work Order!</span>
                            </div>
                            <p class="text-[11px] leading-relaxed text-rose-700">
                                Tanggal <strong>{{ formatTanggalIndo(duplicateForm.tanggal_distribusi) }}</strong> sudah digunakan untuk menu <strong>"{{ currentDuplicateDateConflict.nama_menu }}"</strong> (Nomor: {{ currentDuplicateDateConflict.nomor_wo }} • Status: <span class="uppercase font-bold">{{ currentDuplicateDateConflict.status }}</span>). Silakan pilih tanggal lain yang masih tersedia pada kalender.
                            </p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama Menu Baru <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="duplicateForm.nama_menu"
                            placeholder="Masukkan nama menu..."
                            required
                            class="w-full text-xs font-medium border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white"
                        />
                    </div>

                    <div class="p-3 bg-indigo-50/60 rounded-xl border border-indigo-100 flex items-start gap-3">
                        <input
                            type="checkbox"
                            id="redirect_to_edit"
                            v-model="duplicateForm.redirect_to_edit"
                            class="h-4 w-4 text-indigo-600 rounded border-slate-300 focus:ring-indigo-500 mt-0.5 cursor-pointer"
                        />
                        <label for="redirect_to_edit" class="text-xs text-slate-700 cursor-pointer select-none">
                            <span class="font-bold text-slate-900 block">Langsung Buka Halaman Edit (Rancang Menu)</span>
                            <span class="text-slate-500 text-[11px] block mt-0.5">
                                Setelah menu berhasil diduplikasi sebagai Draft baru, otomatis arahkan browser ke perancang menu untuk penyesuaian porsi & resep.
                            </span>
                        </label>
                    </div>

                    <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showDuplicateModal = false"
                            class="w-full sm:w-auto px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl cursor-pointer transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isDuplicating || !!currentDuplicateDateConflict"
                            class="w-full sm:w-auto px-5 py-2.5 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-xs flex items-center justify-center gap-2 cursor-pointer transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <Copy class="h-4 w-4" />
                            <span>{{
                                isDuplicating ? "Menduplikat..." : "Duplikat Menu Sekarang"
                            }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- MODAL KONFIRMASI HAPUS WORK ORDER -->
        <Modal
            :show="showDeleteConfirmModal"
            max-width="md"
            @close="showDeleteConfirmModal = false"
        >
            <div v-if="menuToDelete" class="p-6 space-y-4">
                <div class="flex items-center gap-3">
                    <div
                        class="h-12 w-12 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0"
                    >
                        <Trash2 class="h-6 w-6" />
                    </div>
                    <div>
                        <h4 class="text-base font-extrabold text-slate-900">
                            Hapus Menu & Work Order?
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>
                </div>

                <div
                    class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 text-xs space-y-1"
                >
                    <p class="font-bold text-slate-800">
                        {{ menuToDelete.nama }}
                    </p>
                    <p class="text-slate-500 text-[11px]">
                        {{ menuToDelete.id }} •
                        {{ formatTanggalIndo(menuToDelete.tanggal) }}
                    </p>
                    <span
                        class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 mt-1"
                    >
                        Status: {{ menuToDelete.status_wo }}
                    </span>
                </div>

                <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                    <button
                        type="button"
                        @click="showDeleteConfirmModal = false"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDeleteWo"
                        :disabled="isDeleting"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-xl shadow-xs flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        <span>{{
                            isDeleting ? "Menghapus..." : "Ya, Hapus"
                        }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Floating Dropdown Download (Teleport to body agar tidak terpotong overflow tabel) -->
        <Teleport to="body">
            <template v-if="openDownloadMenuId && activeMenuForDownload">
                <!-- Overlay transparan untuk tutup dropdown -->
                <button
                    type="button"
                    aria-label="Tutup menu unduhan"
                    tabindex="-1"
                    class="fixed inset-0 z-[9998] cursor-default"
                    @click="closeDownloadMenu()"
                ></button>
                <div
                    class="fixed z-[9999] bg-white border border-slate-200 rounded-xl shadow-lg w-44 overflow-hidden text-left"
                    :style="{
                        top: `${downloadDropdownPos.top}px`,
                        right: `${downloadDropdownPos.right}px`,
                    }"
                >
                    <button
                        type="button"
                        @click="exportWorkOrderExcel(activeMenuForDownload, { pejabatSppg: props.pejabatSppg }); closeDownloadMenu()"
                        class="w-full flex items-center gap-2.5 px-3 py-2.5 text-[11.5px] font-semibold text-emerald-700 hover:bg-emerald-50 transition-colors cursor-pointer text-left"
                    >
                        <FileSpreadsheet class="h-3.5 w-3.5 shrink-0" />
                        Export Excel
                    </button>
                    <button
                        type="button"
                        @click="exportWorkOrderPdf(activeMenuForDownload, { pejabatSppg: props.pejabatSppg }); closeDownloadMenu()"
                        class="w-full flex items-center gap-2.5 px-3 py-2.5 text-[11.5px] font-semibold text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer text-left"
                    >
                        <FileText class="h-3.5 w-3.5 shrink-0" />
                        Export PDF
                    </button>
                </div>
            </template>
        </Teleport>

        <!-- Floating Dropdown Aksi (Teleport to body agar tidak terpotong overflow tabel) -->
        <Teleport to="body">
            <template v-if="openActionMenuId && activeMenuForAction">
                <!-- Overlay transparan untuk tutup dropdown -->
                <button
                    type="button"
                    aria-label="Tutup menu aksi"
                    tabindex="-1"
                    class="fixed inset-0 z-[9998] cursor-default"
                    @click="closeActionMenu()"
                ></button>
                <div
                    class="fixed z-[9999] bg-white border border-slate-200 rounded-xl shadow-lg w-48 overflow-hidden text-left"
                    :style="{
                        top: `${actionDropdownPos.top}px`,
                        right: `${actionDropdownPos.right}px`,
                    }"
                >
                    <div class="px-3 py-1.5 bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-500 uppercase tracking-wider flex items-center justify-between">
                        <span>Pilihan Aksi</span>
                        <span class="text-[9.5px] font-mono text-slate-400 font-normal">#{{ activeMenuForAction.id }}</span>
                    </div>

                    <div class="py-1">
                        <!-- 1. Lihat Detail -->
                        <button
                            type="button"
                            @click="openDetailModal(activeMenuForAction); closeActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 text-[11.5px] font-semibold text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer text-left"
                        >
                            <Eye class="h-3.5 w-3.5 shrink-0 text-blue-600" />
                            <span>Lihat Detail Menu</span>
                        </button>

                        <!-- 2. Edit Menu -->
                        <button
                            v-if="
                                activeMenuForAction.status_wo === 'Draft' ||
                                activeMenuForAction.status_wo
                                    .toLowerCase()
                                    .includes('ditolak')
                            "
                            type="button"
                            @click="handleEditWo(activeMenuForAction); closeActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 text-[11.5px] font-semibold text-amber-700 hover:bg-amber-50 transition-colors cursor-pointer text-left"
                        >
                            <Edit3 class="h-3.5 w-3.5 shrink-0 text-amber-600" />
                            <span>Edit Formulasi Menu</span>
                        </button>
                        <div
                            v-else
                            class="w-full flex items-center justify-between px-3 py-2 text-[11.5px] font-medium text-slate-400 bg-slate-50/50 cursor-not-allowed select-none"
                            :title="
                                activeMenuForAction.status_wo === 'Diajukan ke Keuangan'
                                    ? 'Sedang diverifikasi Keuangan (Terkunci)'
                                    : 'Telah disetujui Keuangan (Terkunci)'
                            "
                        >
                            <div class="flex items-center gap-2.5">
                                <Lock class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                                <span>Edit Formulasi</span>
                            </div>
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-500 uppercase">Terkunci</span>
                        </div>

                        <!-- 3. Duplikat Menu -->
                        <button
                            type="button"
                            @click="openDuplicateModal(activeMenuForAction); closeActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 text-[11.5px] font-semibold text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer text-left"
                        >
                            <Copy class="h-3.5 w-3.5 shrink-0 text-indigo-600" />
                            <span>Duplikat Menu Ini</span>
                        </button>

                        <!-- Divider sebelum Hapus -->
                        <div class="h-px bg-slate-100 my-1"></div>

                        <!-- 4. Hapus Menu -->
                        <button
                            v-if="
                                activeMenuForAction.status_wo === 'Draft' ||
                                activeMenuForAction.status_wo
                                    .toLowerCase()
                                    .includes('ditolak')
                            "
                            type="button"
                            @click="confirmDeleteWo(activeMenuForAction); closeActionMenu()"
                            class="w-full flex items-center gap-2.5 px-3 py-2 text-[11.5px] font-semibold text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer text-left"
                        >
                            <Trash2 class="h-3.5 w-3.5 shrink-0 text-rose-600" />
                            <span>Hapus Rancangan</span>
                        </button>
                        <div
                            v-else
                            class="w-full flex items-center justify-between px-3 py-2 text-[11.5px] font-medium text-slate-300 bg-slate-50/30 cursor-not-allowed select-none"
                            title="Menu berstatus selain Draft/Ditolak tidak dapat dihapus"
                        >
                            <div class="flex items-center gap-2.5">
                                <Trash2 class="h-3.5 w-3.5 shrink-0 text-slate-300" />
                                <span>Hapus Rancangan</span>
                            </div>
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-100 text-slate-400 uppercase">Terkunci</span>
                        </div>
                    </div>
                </div>
            </template>
        </Teleport>

        <!-- Modal Pop-Up Editor Manual Work Order -->
        <!-- MODAL CATATAN PENOLAKAN KEUANGAN -->
        <Modal
            :show="showCatatanModal"
            max-width="lg"
            @close="closeCatatanModal"
        >
            <div v-if="menuCatatanTarget" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="h-10 w-10 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                            <MessageSquareText class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">
                                Catatan Penolakan Keuangan
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                <span class="font-mono font-semibold text-slate-800">{{ menuCatatanTarget.id }}</span>
                                · {{ menuCatatanTarget.nama }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeCatatanModal"
                        aria-label="Tutup modal catatan penolakan"
                        class="h-8 w-8 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div
                    v-if="menuCatatanTarget.raw?.riwayat_verifikasi && menuCatatanTarget.raw.riwayat_verifikasi.length > 0"
                    class="space-y-2 max-h-64 overflow-y-auto pr-1"
                >
                    <div
                        v-for="(log, idx) in menuCatatanTarget.raw.riwayat_verifikasi"
                        :key="log.id || idx"
                        :class="[
                            'p-3 rounded-xl border text-xs space-y-1',
                            log.status === 'Ditolak' || log.status?.includes('Ditolak')
                                ? 'bg-rose-50/80 border-rose-200 text-rose-950'
                                : 'bg-slate-50 border-slate-200 text-slate-800',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2 font-bold">
                            <span>Status: {{ log.status || 'Verifikasi' }}</span>
                            <span class="text-[11px] font-normal opacity-75 tabular-nums">
                                {{ formatDateTimeIndo(log.timestamp || log.tanggal || log.created_at) }}
                            </span>
                        </div>
                        <p v-if="log.catatan" class="text-xs pl-2.5 border-l-2 border-current/30 italic">
                            "{{ log.catatan }}"
                        </p>
                        <p v-if="log.user_nama || log.verifikator || log.user_name" class="text-[11px] opacity-80">
                            Oleh: <strong>{{ log.user_nama || log.verifikator || log.user_name }}</strong>
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="menuCatatanTarget.raw?.catatan_keuangan"
                    class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-950 text-xs space-y-1"
                >
                    <p class="font-bold">Catatan Keuangan:</p>
                    <p class="italic">"{{ menuCatatanTarget.raw.catatan_keuangan }}"</p>
                </div>

                <div
                    v-else
                    class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 text-xs"
                >
                    Tidak ada catatan penolakan tertulis.
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="closeCatatanModal"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        @click="() => { const m = menuCatatanTarget; closeCatatanModal(); handleEditWo(m); }"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold cursor-pointer"
                    >
                        <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Perbaiki Menu</span>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL KELENGKAPAN DOKUMEN MENU MANUAL (STYLE BUKTI TRANSAKSI) -->
        <Modal
            :show="showManualDokumenModal"
            max-width="2xl"
            @close="closeManualDokumenModal"
        >
            <div v-if="manualDokumenMenu" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">
                            Dokumen Wajib Menu Manual
                        </h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            <span class="font-mono font-semibold text-slate-800">{{ manualDokumenMenu.id }}</span>
                            · {{ manualDokumenMenu.nama }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeManualDokumenModal"
                        aria-label="Tutup modal dokumen menu manual"
                        class="h-8 w-8 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <FileText class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>Dokumen Wajib (Excel / Word / PDF Maks. 100 KB)</span>
                        </div>
                        <span class="text-[10.5px] font-semibold text-slate-500">
                            PDF / Word / Excel &gt; 100 KB otomatis dikompres &le; 100 KB
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div
                            v-for="slot in MANUAL_DOKUMEN_SLOTS"
                            :key="slot.key"
                            class="rounded-xl border border-slate-200 bg-white p-2.5 flex flex-col justify-between gap-2"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ slot.label }}</span>
                                        <span
                                            v-if="!getManualSlotDisplayDoc(slot.key)"
                                            class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                        >
                                            Wajib
                                        </span>
                                    </div>
                                    <div
                                        v-if="getManualSlotDisplayDoc(slot.key)"
                                        class="mt-1 flex items-center gap-1 text-[10.5px] font-semibold text-emerald-700 truncate"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                                        <span class="truncate">
                                            {{ getManualSlotDisplayDoc(slot.key).name }}
                                            ({{ formatBytesReadable(getManualSlotDisplayDoc(slot.key).size || 0) }})
                                        </span>
                                    </div>
                                    <div
                                        v-else
                                        class="mt-1 text-[10.5px] text-slate-400"
                                    >
                                        Belum ada file terpilih
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                                <label
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-[11px] font-bold cursor-pointer transition-colors whitespace-nowrap"
                                    :class="{ 'opacity-60 pointer-events-none': Boolean(uploadingSlot) || isSavingManualDokumenBatch }"
                                >
                                    <Loader2 v-if="uploadingSlot === slot.key" class="h-3 w-3 animate-spin shrink-0" />
                                    <Upload v-else class="h-3 w-3 shrink-0" />
                                    <span>
                                        {{
                                            uploadingSlot === slot.key
                                                ? "Memproses..."
                                                : getManualSlotDisplayDoc(slot.key)
                                                  ? "Ganti File"
                                                  : "Upload File"
                                        }}
                                    </span>
                                    <input
                                        type="file"
                                        accept=".xls,.xlsx,.doc,.docx,.pdf"
                                        class="hidden"
                                        @change="handleManualDokumenFileChange(slot.key, $event)"
                                    />
                                </label>

                                <div
                                    v-if="getManualSlotDisplayDoc(slot.key)"
                                    class="flex items-center gap-1.5 ml-auto shrink-0"
                                >
                                    <button
                                        v-if="isManualDokumenPdf(getManualSlotDisplayDoc(slot.key))"
                                        type="button"
                                        @click="openManualPdfPreview(manualDokumenMenu, slot)"
                                        class="inline-flex items-center justify-center p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 cursor-pointer transition-colors"
                                        title="Lihat Preview PDF"
                                    >
                                        <Eye class="h-3.5 w-3.5" />
                                    </button>

                                    <a
                                        :href="getManualSlotDisplayDoc(slot.key).isLocal ? getManualSlotDisplayDoc(slot.key).previewUrl : getManualDokumenDownloadUrl(manualDokumenMenu, slot.key)"
                                        :download="getManualSlotDisplayDoc(slot.key).isLocal ? getManualSlotDisplayDoc(slot.key).name : ''"
                                        class="inline-flex items-center justify-center p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 transition-colors"
                                        title="Download"
                                    >
                                        <Download class="h-3.5 w-3.5" />
                                    </a>

                                    <button
                                        type="button"
                                        :disabled="Boolean(uploadingSlot) || isSavingManualDokumenBatch"
                                        @click="openDeleteManualDokumenConfirm(slot)"
                                        class="inline-flex items-center justify-center p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 cursor-pointer disabled:opacity-50 transition-colors"
                                        title="Hapus dokumen"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeManualDokumenModal"
                        :disabled="Boolean(uploadingSlot) || isSavingManualDokumenBatch"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submitSaveManualDokumenModal"
                        :disabled="Boolean(uploadingSlot) || isSavingManualDokumenBatch || !isManualDokumenDraftComplete"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Loader2 v-if="isSavingManualDokumenBatch" class="h-3.5 w-3.5 animate-spin" />
                        <span>{{ isSavingManualDokumenBatch ? "Menyimpan..." : "Simpan Dokumen" }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <Modal
            :show="showConfirmSaveManualDokumenModal"
            @close="showConfirmSaveManualDokumenModal = false"
            max-width="md"
        >
            <div v-if="manualDokumenMenu" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">Konfirmasi Simpan Dokumen</h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Apakah Anda yakin ingin menyimpan seluruh 4 dokumen wajib untuk
                            <span class="font-bold text-slate-800">{{ manualDokumenMenu.id }}</span>
                            ({{ manualDokumenMenu.nama }})?
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showConfirmSaveManualDokumenModal = false"
                        :disabled="isSavingManualDokumenBatch"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 cursor-pointer shrink-0 disabled:opacity-50"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showConfirmSaveManualDokumenModal = false"
                        :disabled="isSavingManualDokumenBatch"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeSaveManualDokumenBatch"
                        :disabled="isSavingManualDokumenBatch"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-5 py-2 text-xs font-black rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isSavingManualDokumenBatch" class="h-3.5 w-3.5 animate-spin" />
                        <span>{{ isSavingManualDokumenBatch ? "Menyimpan..." : "Ya, Simpan Dokumen" }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <Modal
            :show="showDeleteManualDokumenModal"
            @close="closeDeleteManualDokumenConfirm"
            max-width="sm"
        >
            <div class="p-5 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="h-9 w-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <Trash2 class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Konfirmasi Hapus Dokumen
                        </h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Yakin ingin menghapus dokumen <span class="font-bold text-slate-800">{{ deleteManualDokumenTarget.slotLabel }}</span>
                            (<span class="font-medium break-all">{{ deleteManualDokumenTarget.fileName }}</span>)?
                        </p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeDeleteManualDokumenConfirm"
                        :disabled="Boolean(uploadingSlot)"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmDeleteManualDokumen"
                        :disabled="Boolean(uploadingSlot)"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="Boolean(uploadingSlot)" class="h-3.5 w-3.5 animate-spin" />
                        <span>{{ Boolean(uploadingSlot) ? "Menghapus..." : "Ya, Hapus" }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <Modal
            :show="showCompressedConfirmModal"
            @close="closeCompressedConfirmModal"
            max-width="4xl"
        >
            <div class="p-4 sm:p-5 space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">
                            Preview Hasil Kompres PDF — {{ compressedConfirmState.slotLabel }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ukuran file dikompres otomatis dari
                            <span class="font-semibold text-slate-700">{{ formatBytesReadable(compressedConfirmState.originalSize) }}</span>
                            menjadi
                            <span class="font-semibold text-emerald-700">{{ formatBytesReadable(compressedConfirmState.finalSize) }}</span>.
                            Periksa keterbacaan dokumen di bawah sebelum mengunggah.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeCompressedConfirmModal"
                        :disabled="isUploadingCompressed"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer disabled:opacity-50"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div
                    v-if="compressedConfirmState.previewPages && compressedConfirmState.previewPages.length > 0"
                    class="w-full max-h-[68vh] overflow-y-auto rounded-lg border border-slate-200 bg-slate-100 p-3 space-y-3"
                >
                    <div
                        v-for="pg in compressedConfirmState.previewPages"
                        :key="pg.pageNum"
                        class="bg-white rounded shadow-sm border border-slate-200 overflow-hidden"
                    >
                        <div class="px-3 py-1 bg-slate-50 border-b border-slate-100 text-[10px] font-semibold text-slate-500">
                            Halaman {{ pg.pageNum }} dari {{ compressedConfirmState.previewPages.length }}
                        </div>
                        <img
                            :src="pg.dataUrl"
                            :alt="`Halaman ${pg.pageNum}`"
                            class="w-full h-auto block"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="closeCompressedConfirmModal"
                        :disabled="isUploadingCompressed"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer disabled:opacity-50"
                    >
                        Batal / Tidak Pakai
                    </button>
                    <button
                        type="button"
                        @click="confirmCompressedUpload"
                        :disabled="isUploadingCompressed"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isUploadingCompressed" class="h-3.5 w-3.5 animate-spin" />
                        <span>{{ isUploadingCompressed ? "Memproses..." : "Pakai Berkas" }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <Modal
            :show="showManualPdfPreviewModal"
            @close="closeManualPdfPreview"
            max-width="4xl"
        >
            <div class="p-4 sm:p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-slate-900 truncate">
                            {{ manualPdfPreviewTitle || "Preview Dokumen PDF" }}
                        </h3>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a
                            v-if="manualPdfPreviewUrl"
                            :href="manualPdfPreviewUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700"
                        >
                            Buka Tab Baru
                        </a>
                        <button
                            type="button"
                            @click="closeManualPdfPreview"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <div
                    v-if="manualPdfPreviewPages && manualPdfPreviewPages.length > 0"
                    class="w-full max-h-[75vh] overflow-y-auto rounded-lg border border-slate-200 bg-slate-100 p-3 space-y-3"
                >
                    <div
                        v-for="pg in manualPdfPreviewPages"
                        :key="pg.pageNum"
                        class="bg-white rounded shadow-sm border border-slate-200 overflow-hidden"
                    >
                        <div class="px-3 py-1 bg-slate-50 border-b border-slate-100 text-[10px] font-semibold text-slate-500">
                            Halaman {{ pg.pageNum }} dari {{ manualPdfPreviewPages.length }}
                        </div>
                        <img
                            :src="pg.dataUrl"
                            :alt="`Halaman ${pg.pageNum}`"
                            class="w-full h-auto block"
                        />
                    </div>
                </div>
                <iframe
                    v-else-if="manualPdfPreviewUrl"
                    :src="manualPdfPreviewUrl"
                    class="w-full h-[75vh] rounded-lg border border-slate-200 bg-slate-50"
                    title="Preview Dokumen PDF"
                />
            </div>
        </Modal>

        <WorkOrderManualEditModal
            :show="showManualModal"
            :work-order="selectedManualWo"
            @close="showManualModal = false; selectedManualWo = null"
            @saved="router.reload({ preserveScroll: true })"
        />

        <!-- Modal Konfirmasi Ajukan Work Order ke Keuangan -->
        <Modal :show="showAjukanModal" @close="closeAjukanModal" max-width="md">
            <div v-if="menuToAjukan" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-blue-50 border border-blue-200 text-blue-600 flex items-center justify-center shrink-0">
                            <Send class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                {{ hasPreviousRejection(menuToAjukan) ? "Konfirmasi Pengajuan Kembali Menu" : "Konfirmasi Pengajuan Menu" }}
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Pastikan seluruh rancangan menu sudah sesuai sebelum diajukan ke Keuangan (Pencatatan Transaksi).
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeAjukanModal"
                        aria-label="Tutup modal konfirmasi pengajuan"
                        class="h-8 w-8 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div
                    v-for="pb in [getPorsiBreakdown(menuToAjukan)]"
                    :key="'ajukan-pb-' + menuToAjukan.id"
                    class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs space-y-2"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Kode WO</span>
                        <span class="font-mono font-bold text-slate-900">{{ menuToAjukan.id }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Nama Menu</span>
                        <span class="font-bold text-slate-900 text-right">{{ menuToAjukan.nama }}</span>
                    </div>
                    <div
                        v-if="menuToAjukan.subMenus && menuToAjukan.subMenus.length > 0"
                        class="flex items-start justify-between gap-3"
                    >
                        <span class="text-slate-500 shrink-0">Sub Menu</span>
                        <span class="font-medium text-slate-700 text-right leading-snug">
                            {{ menuToAjukan.subMenus.join(", ") }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Tanggal Distribusi</span>
                        <span class="font-semibold text-slate-800">{{ formatTanggalIndo(menuToAjukan.tanggal) }}</span>
                    </div>

                    <div class="border-t border-slate-200 pt-2 mt-2 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 font-semibold">Total Sasaran</span>
                            <span class="font-bold text-slate-900 tabular-nums">
                                {{ pb.totalPm.toLocaleString("id-ID") }} PM
                                <span class="font-medium text-slate-600">
                                    ({{ pb.totalPk.toLocaleString("id-ID") }} PK / {{ pb.totalPb.toLocaleString("id-ID") }} PB)
                                </span>
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600">Porsi Normal</span>
                            <span class="font-semibold text-slate-800 tabular-nums">
                                {{ pb.normalPm.toLocaleString("id-ID") }} PM
                            </span>
                        </div>

                        <div v-if="pb.alergiList.length > 0" class="space-y-0.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1 text-amber-800 font-medium">
                                    <AlertTriangle class="h-3.5 w-3.5 text-amber-600 shrink-0" aria-hidden="true" />
                                    Porsi Alergi
                                </span>
                                <span class="font-semibold text-amber-800 tabular-nums">
                                    {{ pb.totalAlergi.toLocaleString("id-ID") }} PM
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-600 pl-4 leading-snug text-right">
                                {{
                                    pb.alergiList
                                        .map((a) => `${a.jenis} (${Number(a.jumlah).toLocaleString("id-ID")})`)
                                        .join(", ")
                                }}
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="pb.tambahanItems.length > 0"
                        class="border-t border-slate-200 pt-2 mt-2 space-y-1"
                    >
                        <div class="flex items-center justify-between gap-2 font-semibold text-slate-600">
                            <span>Porsi Tambahan</span>
                            <span class="tabular-nums">+{{ pb.tambahanTotal.toLocaleString("id-ID") }} porsi</span>
                        </div>
                        <div
                            v-for="item in pb.tambahanItems"
                            :key="item.key"
                            class="flex items-center justify-between gap-2 text-[11px]"
                        >
                            <span class="text-slate-600 pl-2">{{ item.label }}</span>
                            <span class="font-medium text-slate-800 tabular-nums">
                                {{ item.total.toLocaleString("id-ID") }}
                                <span class="text-slate-500 font-normal">
                                    ({{ item.pk }} PK / {{ item.pb }} PB)
                                </span>
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1.5 mt-1 border-t border-dashed border-slate-300">
                            <span class="font-bold text-slate-800">Total Produksi</span>
                            <span class="font-extrabold text-slate-900 tabular-nums">
                                {{ pb.totalProduksi.toLocaleString("id-ID") }} porsi
                            </span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        @click="closeAjukanModal"
                        :disabled="isSubmittingAjukan"
                        class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer disabled:opacity-60"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeAjukanWo"
                        :disabled="isSubmittingAjukan"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer disabled:opacity-60"
                    >
                        <Send class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{
                            isSubmittingAjukan
                                ? "Mengajukan..."
                                : hasPreviousRejection(menuToAjukan)
                                  ? "Ya, Ajukan Kembali ke Keuangan"
                                  : "Ya, Ajukan ke Keuangan"
                        }}</span>
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
