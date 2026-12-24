<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Deferred, Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useToast } from '@/Services/toast';
import OperationalSkeleton from '@/Components/Skeletons/OperationalSkeleton.vue';
import { useMediaSkeletonTracker } from '@/Services/mediaSkeletonState';
import { usePermissions } from '@/Services/permissions';
import {
    ShieldCheck,
    ShieldAlert,
    Shield,
    Clock,
    Calendar,
    Users,
    MapPin,
    Navigation,
    Save,
    Printer,
    CheckCircle2,
    AlertTriangle,
    RefreshCw,
    Map,
    Check,
    X,
    LogOut,
    LogIn,
    FileText,
    Trash2,
    UserCheck,
    ArrowRightLeft,
    QrCode,
    Copy,
    ExternalLink,
    Smartphone,
    Link as LinkIcon,
    Sun,
    Flame,
    Cloud,
    Wind,
    Snowflake,
    CloudRain,
    CloudLightning,
    Edit3,
    Plus,
    Eye,
    Radio,
    Download,
    ChevronDown,
    Truck,
    Camera,
} from 'lucide-vue-next';
import { exportKeamananPdf } from '@/Services/exportKeamananPdfHelper';
import PeriodDateFilterBar from '@/Components/PeriodDateFilterBar.vue';
import SimplePagination from '@/Components/SimplePagination.vue';
import KeamananMapModal from './Partials/KeamananMapModal.vue';
import KeamananPrintModal from './Partials/KeamananPrintModal.vue';
import KeamananIzinModal from './Partials/KeamananIzinModal.vue';
import KeamananQrModal from './Partials/KeamananQrModal.vue';
import KeamananChecklistModal from './Partials/KeamananChecklistModal.vue';
import KeamananSerahTerimaModal from './Partials/KeamananSerahTerimaModal.vue';
import KeamananLivePhotoBox from './Partials/KeamananLivePhotoBox.vue';

const props = defineProps({
    unitSppg: {
        type: Object,
        default: null,
    },
    bgnLogoUrl: {
        type: String,
        default: '/images/logo/BGN_LOGO_MAIN.png',
    },
    selectedTanggal: {
        type: String,
        default: () => new Date().toISOString().split('T')[0],
    },
    hariPertama: {
        type: String,
        default: '',
    },
    hariKedua: {
        type: String,
        default: '',
    },
    labelRentangOperasional: {
        type: String,
        default: '',
    },
    selectedShift: {
        type: String,
        default: '24 Jam',
    },
    mutasiAktif: {
        type: Object,
        default: null,
    },
    petugasKeamanan: {
        type: Array,
        default: () => [],
    },
    serahTerimasHariIni: {
        type: Array,
        default: () => [],
    },
    formPublicUrl: {
        type: String,
        default: null,
    },
    monitoringPublicUrl: {
        type: String,
        default: null,
    },
    tokenKeamanan: {
        type: String,
        default: null,
    },
    tokenMonitoring: {
        type: String,
        default: null,
    },
    riwayatList: {
        type: Object,
        default: () => ({ data: [] }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    pejabatSppg: {
        type: Object,
        default: () => ({}),
    },
    kopConfig: {
        type: Object,
        default: null,
    },
    periodeList: {
        type: Array,
        default: () => [],
    },
    todayDate: {
        type: String,
        default: '',
    },
    recordedDates: {
        type: Array,
        default: () => [],
    },
});

const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();

const { can, firstAllowedTab } = usePermissions();

// Tab Aktif: 'jurnal' | 'serah_terima' | 'izin' | 'kembali_jaga' | 'riwayat'
const activeTab = ref(
    firstAllowedTab(
        'keamanan',
        [
            { action: 'tab_jurnal', tab: 'jurnal' },
            { action: 'tab_serah_terima', tab: 'serah_terima' },
            { action: 'tab_izin', tab: 'izin' },
            { action: 'tab_kembali_jaga', tab: 'kembali_jaga' },
            { action: 'tab_riwayat', tab: 'riwayat' },
        ],
        'jurnal',
    ),
);

// Filter & Pilihan Tanggal (Sinkron PeriodDateFilterBar)
const filterTanggal = ref(props.selectedTanggal);
const filterShift = ref(props.selectedShift);
const activeTanggalMulai = ref(props.filters?.tanggal_mulai || props.todayDate || props.selectedTanggal || '');
const activeTanggalSelesai = ref(props.filters?.tanggal_selesai || props.todayDate || props.selectedTanggal || '');
const activeMode = ref(props.filters?.mode || 'hari_ini');
const activePeriodeId = ref(props.filters?.periode_id ? String(props.filters.periode_id) : '');
const isFilterAllTime = ref(Boolean(props.filters?.is_all_time || props.filters?.isAllTime));

watch(
    () => props.filters,
    (f) => {
        if (!f) return;
        activeTanggalMulai.value = f.tanggal_mulai || '';
        activeTanggalSelesai.value = f.tanggal_selesai || '';
        activeMode.value = f.mode || 'hari_ini';
        activePeriodeId.value = f.periode_id ? String(f.periode_id) : '';
        isFilterAllTime.value = Boolean(f.is_all_time || f.isAllTime);
        if (f.tanggal) filterTanggal.value = f.tanggal;
        if (f.shift) filterShift.value = f.shift;
    },
    { deep: true },
);

// 24 Interval Jam Patroli Siklus 24 Jam (06.00 WITA Hari Pertama s/d 06.00 WITA Hari Berikutnya)
const FIXED_24_INTERVALS = [
    { jam: '06.00 - 07.00 WITA', hour: 6, is_next_day: false },
    { jam: '07.00 - 08.00 WITA', hour: 7, is_next_day: false },
    { jam: '08.00 - 09.00 WITA', hour: 8, is_next_day: false },
    { jam: '09.00 - 10.00 WITA', hour: 9, is_next_day: false },
    { jam: '10.00 - 11.00 WITA', hour: 10, is_next_day: false },
    { jam: '11.00 - 12.00 WITA', hour: 11, is_next_day: false },
    { jam: '12.00 - 13.00 WITA', hour: 12, is_next_day: false },
    { jam: '13.00 - 14.00 WITA', hour: 13, is_next_day: false },
    { jam: '14.00 - 15.00 WITA', hour: 14, is_next_day: false },
    { jam: '15.00 - 16.00 WITA', hour: 15, is_next_day: false },
    { jam: '16.00 - 17.00 WITA', hour: 16, is_next_day: false },
    { jam: '17.00 - 18.00 WITA', hour: 17, is_next_day: false },
    { jam: '18.00 - 19.00 WITA', hour: 18, is_next_day: false },
    { jam: '19.00 - 20.00 WITA', hour: 19, is_next_day: false },
    { jam: '20.00 - 21.00 WITA', hour: 20, is_next_day: false },
    { jam: '21.00 - 22.00 WITA', hour: 21, is_next_day: false },
    { jam: '22.00 - 23.00 WITA', hour: 22, is_next_day: false },
    { jam: '23.00 - 00.00 WITA', hour: 23, is_next_day: false },
    { jam: '00.00 - 01.00 WITA', hour: 0, is_next_day: true },
    { jam: '01.00 - 02.00 WITA', hour: 1, is_next_day: true },
    { jam: '02.00 - 03.00 WITA', hour: 2, is_next_day: true },
    { jam: '03.00 - 04.00 WITA', hour: 3, is_next_day: true },
    { jam: '04.00 - 05.00 WITA', hour: 4, is_next_day: true },
    { jam: '05.00 - 06.00 WITA', hour: 5, is_next_day: true },
];

function formatIndoDate(dateStr) {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr + 'T00:00:00');
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    } catch {
        return dateStr;
    }
}

const formattedHariPertama = computed(() => {
    return formatIndoDate(props.hariPertama || props.selectedTanggal || form.value.tanggal);
});

const formattedHariKedua = computed(() => {
    if (props.hariKedua) return formatIndoDate(props.hariKedua);
    try {
        const base = props.hariPertama || props.selectedTanggal || form.value.tanggal;
        const d = new Date(base + 'T00:00:00');
        d.setDate(d.getDate() + 1);
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    } catch {
        return '';
    }
});

// State Form Mutasi Harian
const form = ref({
    tanggal: props.selectedTanggal,
    shift: props.selectedShift,
    petugas_id: props.mutasiAktif?.petugas_id || (props.petugasKeamanan[0]?.id || null),
    petugas_nama: props.mutasiAktif?.petugas_nama || (props.petugasKeamanan[0]?.nama || ''),
    status_keseluruhan: props.mutasiAktif?.status_keseluruhan || 'Aman',
    catatan_serah_terima: props.mutasiAktif?.catatan_serah_terima || '',
    details: [],
});

const toast = useToast();
const isSaving = ref(false);

// Inisialisasi daftar 24 Jam Patroli Siklus 06.00 s/d 06.00 WITA
function init24JamDetails() {
    const existingDetails = props.mutasiAktif?.details || [];
    const detailsGrouped = {};

    existingDetails.forEach((d) => {
        if (d.jam) {
            const key = d.jam.trim();
            const groupKey = `${d.is_next_day ? 'next_' : 'cur_'}${key}`;
            if (!detailsGrouped[groupKey]) detailsGrouped[groupKey] = [];
            detailsGrouped[groupKey].push(d);

            if (!detailsGrouped[key]) detailsGrouped[key] = [];
            detailsGrouped[key].push(d);
        }
    });

    form.value.details = FIXED_24_INTERVALS.map((intObj) => {
        const intervalStr = intObj.jam;
        const hourPrefix = String(intObj.hour).padStart(2, '0');
        const legacyFormat = `${hourPrefix}:00`;

        const groupKey = `${intObj.is_next_day ? 'next_' : 'cur_'}${intervalStr}`;
        const legacyGroupKey = `${intObj.is_next_day ? 'next_' : 'cur_'}${legacyFormat}`;

        const list = detailsGrouped[groupKey] || detailsGrouped[legacyGroupKey] || detailsGrouped[intervalStr] || detailsGrouped[legacyFormat] || [];

        // Filter jika list bercampur antara Hari Pertama dan Hari Berikutnya
        const filteredList = list.filter((item) => {
            if (typeof item.is_next_day !== 'undefined') {
                return !!item.is_next_day === intObj.is_next_day;
            }
            return true;
        });

        const activeList = filteredList.length > 0 ? filteredList : list;

        // Urutkan laporan berdasarkan waktu_cek atau id secara kronologis
        activeList.sort((a, b) => (a.waktu_cek || '').localeCompare(b.waktu_cek || '') || (a.id - b.id));

        const reports = activeList.map((item) => {
            const isRep = !!(item.waktu_cek || item.data_pengecekan || item.latitude || (item.petugas_id && item.uraian_kejadian));
            return {
                id: item.id || null,
                jam: intervalStr,
                is_next_day: intObj.is_next_day,
                hour: intObj.hour,
                is_reported: isRep,
                waktu_cek: item.waktu_cek || '',
                petugas_id: item.petugas_id || null,
                petugas_nama: item.petugas_nama || item.petugas?.nama || '',
                kondisi: item.kondisi || (isRep ? 'Aman' : ''),
                uraian_kejadian: item.uraian_kejadian || '',
                data_pengecekan: item.data_pengecekan || null,
                latitude: item.latitude ? Number(item.latitude) : null,
                longitude: item.longitude ? Number(item.longitude) : null,
                lokasi_nama: item.lokasi_nama || 'Pos Penjagaan SPPG',
                foto_uuid: item.foto_uuid || null,
                foto_url: item.foto_url || null,
                tipe_laporan: item.tipe_laporan || (item.is_klarifikasi ? 'klarifikasi' : ''),
                kategori_label: item.kategori_label || '',
                is_klarifikasi: Boolean(item.is_klarifikasi),
                klarifikasi_alasan: item.klarifikasi_alasan || '',
                waktu_klarifikasi_label: item.waktu_klarifikasi_label || '',
            };
        });

        const isReported = reports.length > 0;
        const hasRegularReport = reports.some((r) => !r.is_klarifikasi && r.tipe_laporan !== 'klarifikasi');
        const isKlarifikasiOnly = isReported && !hasRegularReport;
        const primary = reports[reports.length - 1] || null;

        return {
            jam: intervalStr,
            is_next_day: intObj.is_next_day,
            hour: intObj.hour,
            is_reported: isReported,
            has_regular_report: hasRegularReport,
            is_klarifikasi_only: isKlarifikasiOnly,
            report_count: reports.length,
            reports: reports,
            // Fallback fields jika dipanggil langsung:
            id: primary?.id || null,
            waktu_cek: primary?.waktu_cek || '',
            petugas_id: primary?.petugas_id || null,
            petugas_nama: primary?.petugas_nama || '',
            kondisi: reports.some((r) => r.kondisi === 'Tidak Aman') ? 'Tidak Aman' : (primary?.kondisi || (isReported ? 'Aman' : '')),
            uraian_kejadian: primary?.uraian_kejadian || '',
            data_pengecekan: primary?.data_pengecekan || null,
            latitude: primary?.latitude || null,
            longitude: primary?.longitude || null,
            lokasi_nama: primary?.lokasi_nama || 'Pos Penjagaan SPPG',
            foto_uuid: primary?.foto_uuid || null,
            foto_url: primary?.foto_url || null,
            tipe_laporan: primary?.tipe_laporan || '',
            kategori_label: primary?.kategori_label || '',
            is_klarifikasi: Boolean(primary?.is_klarifikasi),
            klarifikasi_alasan: primary?.klarifikasi_alasan || '',
            waktu_klarifikasi_label: primary?.waktu_klarifikasi_label || '',
        };
    });
}

// Bantuan Badge Cuaca dengan Ikon
function getCuacaBadge(cuaca) {
    switch (cuaca) {
        case 'Cerah': return { label: 'Cerah', icon: Sun, color: 'text-amber-700 bg-amber-50 border-amber-200' };
        case 'Panas': return { label: 'Panas', icon: Flame, color: 'text-orange-700 bg-orange-50 border-orange-200' };
        case 'Berawan': return { label: 'Berawan', icon: Cloud, color: 'text-slate-700 bg-slate-100 border-slate-200' };
        case 'Berangin': return { label: 'Berangin', icon: Wind, color: 'text-teal-800 bg-teal-50 border-teal-200' };
        case 'Mendung': return { label: 'Mendung', icon: Cloud, color: 'text-slate-800 bg-slate-200 border-slate-300' };
        case 'Dingin': return { label: 'Dingin', icon: Snowflake, color: 'text-sky-700 bg-sky-50 border-sky-200' };
        case 'Hujan': return { label: 'Hujan', icon: CloudRain, color: 'text-blue-700 bg-blue-50 border-blue-200' };
        case 'Badai': return { label: 'Badai', icon: CloudLightning, color: 'text-purple-800 bg-purple-50 border-purple-200' };
        default: return { label: cuaca || 'Cerah', icon: Sun, color: 'text-amber-700 bg-amber-50 border-amber-200' };
    }
}

// Ekstrak insight dan ringkasan dari JSON data_pengecekan
function getDetailInsights(item) {
    if (!item.is_reported) return null;
    const dp = item.data_pengecekan;
    if (!dp) {
        return {
            cuaca: null,
            cuacaBadge: null,
            allAreasSafe: item.kondisi === 'Aman',
            unsafeAreas: [],
            highlights: [],
            catatanTambahan: '',
        };
    }

    const cuaca = dp.cuaca || 'Cerah';
    const cuacaBadge = getCuacaBadge(cuaca);
    const unsafeAreas = (dp.lingkungan_kerja || [])
        .filter((a) => a.status === 'Tidak Aman')
        .map((a) => a.label);

    const highlights = [];
    const routineActivities = [];
    (dp.pengecekan_umum || []).forEach((u) => {
        const isRoutine =
            u.key === 'kunjungan_tamu' ||
            u.key === 'kedatangan_supplier' ||
            (u.label &&
                (u.label.toLowerCase().includes('tamu') ||
                    u.label.toLowerCase().includes('supplier')));

        if (u.status === 'Ada') {
            if (isRoutine) {
                routineActivities.push({
                    key: u.key,
                    label: u.label,
                    status: u.status,
                    uraian: u.uraian,
                });
            } else {
                highlights.push({
                    key: u.key,
                    label: u.label,
                    status: u.status,
                    uraian: u.uraian,
                });
            }
        } else if (u.status === 'Tidak Aman') {
            highlights.push({
                key: u.key,
                label: u.label,
                status: u.status,
                uraian: u.uraian,
            });
        }
    });

    return {
        cuaca,
        cuacaBadge,
        allAreasSafe: unsafeAreas.length === 0 && highlights.length === 0,
        unsafeAreas,
        highlights,
        routineActivities,
        catatanTambahan: dp.catatan_tambahan || '',
    };
}

function formatWaktuWita(val) {
    if (!val) return '-';
    const clean = String(val).replace(/\s*WITA/gi, '').trim();
    return clean ? `${clean} WITA` : '-';
}

// Modal Edit / Input Manual Cepat untuk Supervisor
const showManualEditModal = ref(false);
const isSavingManual = ref(false);
const isLocatingModal = ref(false);
const manualForm = ref({
    index: null,
    jam: '',
    petugas_id: null,
    petugas_nama: '',
    kondisi: 'Aman',
    cuaca: 'Cerah',
    uraian_kejadian: '',
    latitude: null,
    longitude: null,
    lokasi_nama: 'Pos Penjagaan SPPG',
    foto: null,
    existingFotoUrl: '',
});
const activeFotoLightbox = ref({
    show: false,
    url: '',
    title: '',
});

function openFotoLightbox(url, title = 'Dokumentasi Foto Langsung Keamanan') {
    if (!url) return;
    activeFotoLightbox.value = { show: true, url, title };
}

function openManualEdit(it, idx) {
    const defaultPet = props.petugasKeamanan[0] || null;
    manualForm.value = {
        index: idx,
        jam: it.jam,
        is_next_day: it.is_next_day || false,
        petugas_id: it.petugas_id || defaultPet?.id || null,
        petugas_nama: it.petugas_nama || defaultPet?.nama || '',
        kondisi: it.kondisi || 'Aman',
        cuaca: it.data_pengecekan?.cuaca || 'Cerah',
        uraian_kejadian: it.uraian_kejadian || 'Situasi terpantau aman terkendali, area steril dan kondusif.',
        latitude: it.latitude || null,
        longitude: it.longitude || null,
        lokasi_nama: it.lokasi_nama || 'Pos Penjagaan SPPG',
        foto: null,
        existingFotoUrl: it.foto_url || '',
    };
    showManualEditModal.value = true;
}

const keamananConfirmAction = ref({
    show: false,
    title: '',
    message: '',
    onConfirm: null,
});

function openKeamananConfirm(title, message, onConfirm) {
    keamananConfirmAction.value = { show: true, title, message, onConfirm };
}

function executeKeamananConfirm() {
    const fn = keamananConfirmAction.value.onConfirm;
    keamananConfirmAction.value.show = false;
    if (typeof fn === 'function') fn();
}

function fetchGpsForManual() {
    if (!navigator.geolocation) {
        toast.error('Browser Anda tidak mendukung deteksi GPS.');
        return;
    }
    isLocatingModal.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            manualForm.value.latitude = Number(pos.coords.latitude.toFixed(7));
            manualForm.value.longitude = Number(pos.coords.longitude.toFixed(7));
            isLocatingModal.value = false;
        },
        (err) => {
            isLocatingModal.value = false;
            toast.error(`Gagal mengambil GPS: ${err.message || 'Izin akses lokasi ditolak.'}`);
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
}

function submitManualEdit() {
    if (!manualForm.value.petugas_id) {
        toast.error('Pilih nama petugas yang bertugas jaga.');
        return;
    }
    if (!manualForm.value.foto && !manualForm.value.existingFotoUrl) {
        toast.error('Dokumentasi foto langsung dari kamera wajib diambil (maks. 100 KB).');
        return;
    }
    isSavingManual.value = true;
    router.post(
        route('keamanan.quick-check'),
        {
            tanggal: form.value.tanggal,
            shift: form.value.shift,
            jam: manualForm.value.jam,
            is_next_day: manualForm.value.is_next_day || false,
            petugas_id: manualForm.value.petugas_id,
            kondisi: manualForm.value.kondisi,
            uraian_kejadian: manualForm.value.uraian_kejadian,
            latitude: manualForm.value.latitude,
            longitude: manualForm.value.longitude,
            lokasi_nama: manualForm.value.lokasi_nama,
            foto: manualForm.value.foto,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSavingManual.value = false;
                showManualEditModal.value = false;
            },
            onError: (err) => {
                isSavingManual.value = false;
                toast.error(Object.values(err)[0] || 'Gagal menyimpan laporan patroli.');
            },
        }
    );
}

// Modal View Map Leaflet
const showMapModal = ref(false);
const activeMapItem = ref(null);
const mapModalTitle = ref('Titik Koordinat Lokasi Patroli Keamanan');
const mapTargetContext = ref('row'); // 'row' | 'izin_modal'

// Modal Checklist Rincian Pengecekan
const showChecklistModal = ref(false);
const activeChecklistDetail = ref(null);

function openChecklistModal(detail) {
    activeChecklistDetail.value = detail;
    showChecklistModal.value = true;
}

function openMapModal(item, title = 'Titik Koordinat Lokasi Patroli Keamanan', targetContext = 'row') {
    activeMapItem.value = item;
    mapModalTitle.value = title;
    mapTargetContext.value = targetContext;
    showMapModal.value = true;
}

function openIzinRouteMap(iz) {
    openMapModal(
        {
            ...iz,
            isRoute: true,
            jam: iz.waktu_keluar,
        },
        `Rute & Titik Fase Izin: ${iz.petugas_nama} (${iz.lokasi_tujuan})`
    );
}

function calculateIzinDurations(iz) {
    function parseToMinutes(tStr) {
        if (!tStr) return null;
        const clean = tStr.replace(/[^0-9:\.]/g, '').replace('.', ':');
        const parts = clean.split(':');
        if (parts.length >= 2) {
            return parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
        }
        return null;
    }

    const mIzin = parseToMinutes(iz.waktu_izin || iz.waktu_keluar);
    const mKeluar = parseToMinutes(iz.waktu_keluar);
    const mKembali = parseToMinutes(iz.waktu_kembali);

    let durasiKeluarMenit = iz.durasi_keluar_menit;
    let durasiTotalMenit = iz.durasi_total_menit;

    if (!durasiKeluarMenit && mKeluar !== null && mKembali !== null) {
        let diff = mKembali - mKeluar;
        if (diff < 0) diff += 1440;
        durasiKeluarMenit = diff;
    }

    if (!durasiTotalMenit && mIzin !== null && mKembali !== null) {
        let diff = mKembali - mIzin;
        if (diff < 0) diff += 1440;
        durasiTotalMenit = diff;
    }

    function formatText(menit) {
        if (!menit || menit <= 0) return '-';
        const jam = Math.floor(menit / 60);
        const sisa = menit % 60;
        if (jam > 0 && sisa > 0) return `${jam} Jam ${sisa} Menit`;
        if (jam > 0) return `${jam} Jam`;
        return `${sisa} Menit`;
    }

    return {
        durasiKeluarText: formatText(durasiKeluarMenit),
        durasiTotalText: formatText(durasiTotalMenit),
        durasiKeluarMenit,
        durasiTotalMenit,
    };
}

const izinModalRef = ref(null);

function handleUpdateCoords({ item, latitude, longitude, lokasi_nama }) {
    if (mapTargetContext.value === 'izin_modal' && izinModalRef.value) {
        izinModalRef.value.updateCoordsFromMap({
            target: item?._targetField,
            latitude,
            longitude,
            lokasi_nama,
        });
    } else if (item) {
        item.latitude = latitude;
        item.longitude = longitude;
        if (lokasi_nama) item.lokasi_nama = lokasi_nama;
    }
}

// Handler Download Laporan PDF (Hari Ini / Tanggal / Per Periode / Rentang Tanggal)
const isDownloadingPdf = ref(false);
const pdfProgressLabel = ref('');
const showDownloadDropdown = ref(false);
const showDownloadModal = ref(false);
const downloadModalMode = ref('periode'); // 'periode' | 'rentang'

const todayIsoStr = computed(() => {
    try {
        return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Makassar' }).format(new Date());
    } catch {
        return new Date().toISOString().split('T')[0];
    }
});

const formattedTodayIndo = computed(() => formatIndoDate(todayIsoStr.value));

const defaultPeriodeId = computed(() => {
    const active = props.periodeList.find((p) => p.status === 'aktif');
    return active?.id || props.periodeList[0]?.id || null;
});

const selectedDownloadPeriodeId = ref(null);
const downloadStartDate = ref(props.selectedTanggal || todayIsoStr.value);
const downloadEndDate = ref(props.selectedTanggal || todayIsoStr.value);

watch(
    () => props.periodeList,
    () => {
        if (!selectedDownloadPeriodeId.value && defaultPeriodeId.value) {
            selectedDownloadPeriodeId.value = defaultPeriodeId.value;
        }
    },
    { immediate: true },
);

function openDownloadRangeModal(mode = 'periode') {
    showDownloadDropdown.value = false;
    downloadModalMode.value = mode;
    if (mode === 'periode' && !selectedDownloadPeriodeId.value && defaultPeriodeId.value) {
        selectedDownloadPeriodeId.value = defaultPeriodeId.value;
    }
    if (mode === 'rentang') {
        const base = filterTanggal.value || props.selectedTanggal || todayIsoStr.value;
        if (!downloadStartDate.value) downloadStartDate.value = base;
        if (!downloadEndDate.value) downloadEndDate.value = base;
    }
    showDownloadModal.value = true;
}

async function downloadPdfByMode(mode) {
    showDownloadDropdown.value = false;

    const currentDate = filterTanggal.value || props.selectedTanggal;
    const isUsingCurrentView =
        mode === 'tanggal_aktif' || (mode === 'hari_ini' && currentDate === todayIsoStr.value);

    isDownloadingPdf.value = true;
    pdfProgressLabel.value = isUsingCurrentView ? 'Menyiapkan PDF...' : 'Mengambil data...';

    try {
        if (isUsingCurrentView) {
            await exportKeamananPdf({
                unitSppg: props.unitSppg,
                kopConfig: props.kopConfig || props.unitSppg?.setting_kop_dokumen || null,
                selectedTanggal: currentDate,
                hariPertama: props.hariPertama,
                hariKedua: props.hariKedua,
                details24Jam: form.value.details,
                serahTerimas: props.serahTerimasHariIni,
                izins: izinsHariIni.value,
                petugasKeamanan: props.petugasKeamanan,
                pejabatSppg: props.pejabatSppg,
                onProgress: ({ label }) => {
                    if (label) pdfProgressLabel.value = label;
                },
            });
            return;
        }

        const params = new URLSearchParams({
            mode,
            shift: filterShift.value || '24 Jam',
        });

        if (mode === 'periode') {
            if (!selectedDownloadPeriodeId.value) {
                toast.warning('Silakan pilih periode terlebih dahulu.');
                return;
            }
            params.set('periode_id', String(selectedDownloadPeriodeId.value));
        } else if (mode === 'rentang') {
            if (!downloadStartDate.value || !downloadEndDate.value) {
                toast.warning('Silakan pilih tanggal mulai dan tanggal selesai.');
                return;
            }
            params.set('start_date', downloadStartDate.value);
            params.set('end_date', downloadEndDate.value);
        } else if (mode === 'hari_ini') {
            params.set('tanggal', todayIsoStr.value);
        }

        const res = await fetch(`${route('keamanan.export-data')}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const data = await res.json();
        if (!res.ok) {
            throw new Error(data?.message || 'Gagal memuat data laporan keamanan.');
        }

        showDownloadModal.value = false;

        await exportKeamananPdf({
            unitSppg: props.unitSppg,
            kopConfig: props.kopConfig || props.unitSppg?.setting_kop_dokumen || null,
            selectedTanggal: data.start_date,
            days: data.days || [],
            periodeInfo: data.periode || null,
            rangeInfo: { start_date: data.start_date, end_date: data.end_date },
            petugasKeamanan: data.petugasKeamanan || props.petugasKeamanan,
            pejabatSppg: data.pejabatSppg || props.pejabatSppg,
            onProgress: ({ label }) => {
                if (label) pdfProgressLabel.value = label;
            },
        });
    } catch (err) {
        toast.error('Terjadi kesalahan saat mengunduh PDF: ' + (err?.message || 'kesalahan sistem'));
    } finally {
        isDownloadingPdf.value = false;
        pdfProgressLabel.value = '';
    }
}

function handleDocumentClick(e) {
    if (!e.target?.closest?.('[data-download-dropdown]')) {
        showDownloadDropdown.value = false;
    }
}

// Modal Cetak Dokumen
const showPrintModal = ref(false);

// Modal Izin Keluar
const showIzinModal = ref(false);
const izinModalMode = ref('create'); // 'create' | 'kembali'
const selectedIzinData = ref(null);

function openCreateIzinModal() {
    izinModalMode.value = 'create';
    selectedIzinData.value = null;
    showIzinModal.value = true;
}

function openKembaliIzinModal(iz) {
    izinModalMode.value = 'kembali';
    selectedIzinData.value = iz;
    showIzinModal.value = true;
}

function openEditIzinModal(iz) {
    izinModalMode.value = 'edit';
    selectedIzinData.value = iz;
    showIzinModal.value = true;
}

// Modal Serah Terima
const showSerahTerimaModal = ref(false);
const selectedSerahTerima = ref(null);

function openEditSerahTerima(st) {
    selectedSerahTerima.value = st;
    showSerahTerimaModal.value = true;
}

function deleteSerahTerima(id) {
    openKeamananConfirm(
        'Hapus Laporan Serah Terima?',
        'Apakah Anda yakin ingin menghapus catatan laporan serah terima ini?',
        () => router.delete(route('keamanan.serah-terima.destroy', id), { preserveScroll: true })
    );
}

function handleOpenMapFromIzin({ item, title, target }) {
    openMapModal(item, title, 'izin_modal');
}

function deleteIzin(id) {
    openKeamananConfirm(
        'Hapus Catatan Izin Keluar?',
        'Apakah Anda yakin ingin menghapus catatan izin keluar ini?',
        () => router.delete(route('keamanan.izin.destroy', id), { preserveScroll: true })
    );
}

// Perubahan Filter Tanggal / Shift
function buildFilterParams(extra = {}) {
    const params = {
        mode: activeMode.value,
        periode_id: activePeriodeId.value,
        shift: filterShift.value,
        ...extra,
    };
    if (isFilterAllTime.value) {
        params.is_all_time = 1;
    } else {
        if (activeTanggalMulai.value) params.tanggal_mulai = activeTanggalMulai.value;
        if (activeTanggalSelesai.value) params.tanggal_selesai = activeTanggalSelesai.value;
    }
    if (filterTanggal.value) {
        params.tanggal = filterTanggal.value;
    }
    return params;
}

function handleDateFilterChange(payload) {
    if (!payload) return;
    activeTanggalMulai.value = payload.start || '';
    activeTanggalSelesai.value = payload.end || '';
    activeMode.value = payload.mode || 'hari_ini';
    activePeriodeId.value = payload.periodeId || '';
    isFilterAllTime.value = Boolean(payload.isAllTime);
    if (!payload.isAllTime && payload.start) {
        filterTanggal.value = payload.start;
    }
    router.get(route('keamanan.index'), buildFilterParams(), {
        preserveState: false,
        preserveScroll: true,
    });
}

function onFilterChange() {
    activeMode.value = 'rentang';
    activeTanggalMulai.value = filterTanggal.value;
    activeTanggalSelesai.value = filterTanggal.value;
    isFilterAllTime.value = false;
    router.get(
        route('keamanan.index'),
        buildFilterParams({
            tanggal: filterTanggal.value,
            shift: filterShift.value,
        }),
        { preserveState: false, preserveScroll: true }
    );
}

function onPetugasHeaderChange() {
    const pet = props.petugasKeamanan.find((p) => p.id === form.value.petugas_id);
    if (pet) {
        form.value.petugas_nama = pet.nama;
    }
}

// Simpan Formulir Mutasi ke Database
function submitForm() {
    isSaving.value = true;

    const flatDetails = [];
    form.value.details.forEach((item) => {
        if (item.reports && item.reports.length > 0) {
            item.reports.forEach((r) => {
                flatDetails.push({
                    ...r,
                    is_next_day: typeof r.is_next_day !== 'undefined' ? r.is_next_day : item.is_next_day,
                });
            });
        } else {
            flatDetails.push({
                ...item,
                is_next_day: item.is_next_day,
            });
        }
    });

    router.post(
        route('keamanan.store'),
        {
            tanggal: form.value.tanggal,
            shift: form.value.shift,
            petugas_id: form.value.petugas_id,
            petugas_nama: form.value.petugas_nama,
            status_keseluruhan: form.value.status_keseluruhan,
            catatan_serah_terima: form.value.catatan_serah_terima,
            details: flatDetails,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isSaving.value = false;
                toast.success('Laporan Mutasi Keamanan 24 Jam berhasil disimpan ke database!');
            },
            onError: () => {
                isSaving.value = false;
            },
        }
    );
}

// Hapus Dokumen Mutasi
function deleteMutasi(id) {
    openKeamananConfirm(
        'Hapus Laporan Mutasi?',
        'Apakah Anda yakin ingin menghapus data laporan mutasi keamanan tanggal ini?',
        () => router.delete(route('keamanan.destroy', id), { preserveScroll: true })
    );
}

// Computed Realtime Sinkron Form Mandiri
const totalJamCount = computed(() => form.value.details.length);
const totalReportedCount = computed(() => form.value.details.filter((d) => d.has_regular_report ?? (d.is_reported && !d.is_klarifikasi)).length);
const totalAllReports = computed(() => {
    return form.value.details.reduce((acc, d) => acc + (d.reports?.length || (d.is_reported ? 1 : 0)), 0);
});
const totalAmanCount = computed(() => {
    return form.value.details.reduce((acc, d) => {
        if (!d.reports || d.reports.length === 0) {
            return acc + (d.is_reported && d.kondisi === 'Aman' ? 1 : 0);
        }
        return acc + d.reports.filter((r) => r.kondisi === 'Aman').length;
    }, 0);
});
const totalTidakAmanCount = computed(() => {
    return form.value.details.reduce((acc, d) => {
        if (!d.reports || d.reports.length === 0) {
            return acc + (d.is_reported && d.kondisi === 'Tidak Aman' ? 1 : 0);
        }
        return acc + d.reports.filter((r) => r.kondisi === 'Tidak Aman').length;
    }, 0);
});
const reportedPercent = computed(() => Math.round((totalReportedCount.value / 24) * 100));

const witaClockTick = ref(Date.now());

function formatJamLabel(val) {
    const n = Number(val ?? 0);
    if (!Number.isFinite(n)) return '0';
    return Number.isInteger(n) ? String(n) : n.toFixed(1).replace('.', ',');
}

function getCurrentWitaEpochMs() {
    void witaClockTick.value;
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Makassar',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).formatToParts(new Date());
        const get = (t) => Number(parts.find((p) => p.type === t)?.value || 0);
        return Date.UTC(get('year'), get('month') - 1, get('day'), get('hour') % 24, get('minute'), get('second'));
    } catch {
        return Date.now() + 8 * 3600 * 1000;
    }
}

function getSlotDateIso(slot) {
    const baseStr = props.hariPertama || props.selectedTanggal || form.value.tanggal || todayIsoStr.value;
    if (!slot?.is_next_day) return baseStr;
    if (props.hariKedua) return props.hariKedua;
    try {
        const d = new Date(baseStr + 'T00:00:00');
        d.setDate(d.getDate() + 1);
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    } catch {
        return baseStr;
    }
}

function isDetailSlotPast(slot) {
    const dateIso = getSlotDateIso(slot);
    if (!dateIso || typeof slot?.hour !== 'number') return false;
    const [y, m, d] = dateIso.split('-').map((n) => Number(n));
    if (!y || !m || !d) return false;
    const slotEndUtc = Date.UTC(y, m - 1, d, slot.hour, 0, 0) + 3600 * 1000;
    return getCurrentWitaEpochMs() >= slotEndUtc;
}

const siklusStatsSummary = computed(() => {
    const slots = form.value.details || [];
    const jumlahPetugas = Math.max(1, props.petugasKeamanan.length || 0);
    const targetJam = 24 % jumlahPetugas === 0 ? 24 / jumlahPetugas : Number((24 / jumlahPetugas).toFixed(1));

    let terisi = 0;
    let terlewat = 0;
    let diklarifikasi = 0;
    let sisaBelum = 0;

    for (const s of slots) {
        const hasRegular = Boolean(s.has_regular_report ?? (s.is_reported && !s.is_klarifikasi));
        if (hasRegular) {
            terisi++;
        } else if (isDetailSlotPast(s)) {
            terlewat++;
            if (s.is_klarifikasi_only || s.is_klarifikasi) {
                diklarifikasi++;
            }
        } else {
            sisaBelum++;
        }
    }

    return {
        terisi,
        terlewat,
        diklarifikasi,
        sisaBelum,
        jumlahPetugas,
        targetJam,
    };
});

const petugasKerjaStats = computed(() => {
    const slots = form.value.details || [];
    const list = props.petugasKeamanan || [];
    const jumlahPetugas = Math.max(1, list.length);
    const targetJam = 24 % jumlahPetugas === 0 ? 24 / jumlahPetugas : Number((24 / jumlahPetugas).toFixed(1));

    return list.map((pet) => {
        const petId = Number(pet.id);
        let jamSudah = 0;
        let jamDiklarifikasi = 0;
        let sisaSesiSiklus = 0;

        for (const slot of slots) {
            const reps = Array.isArray(slot.reports) && slot.reports.length > 0
                ? slot.reports
                : (slot.is_reported ? [slot] : []);

            const worked = reps.some((r) => {
                if (Number(r.petugas_id) !== petId) return false;
                if (r.is_klarifikasi || r.tipe_laporan === 'klarifikasi') return false;
                if (r.tipe_laporan === 'serah_terima') {
                    return String(r.kategori_label || '').toLowerCase().includes('masuk jaga');
                }
                return true;
            });

            const clarified = reps.some(
                (r) => Number(r.petugas_id) === petId && (r.is_klarifikasi || r.tipe_laporan === 'klarifikasi'),
            );

            if (worked) {
                jamSudah++;
            } else if (!isDetailSlotPast(slot)) {
                sisaSesiSiklus++;
            }

            if (clarified) {
                jamDiklarifikasi++;
            }
        }

        const jamBelum = Math.max(0, Number((targetJam - jamSudah).toFixed(1)));
        const jamTerlewat = Math.max(0, Number((jamBelum - sisaSesiSiklus).toFixed(1)));
        const persen = targetJam > 0 ? Math.min(100, Math.round((jamSudah / targetJam) * 100)) : 0;

        return {
            id: pet.id,
            nama: pet.nama,
            jabatan: pet.jabatan || 'Petugas Keamanan',
            jumlahPetugas,
            targetJam,
            jamSudah,
            jamBelum,
            jamTerlewat,
            jamDiklarifikasi,
            sisaSesiSiklus,
            persen,
        };
    });
});

const izinsHariIni = computed(() => props.mutasiAktif?.izins || []);
const countIzinSedangKeluar = computed(() => izinsHariIni.value.filter((i) => i.status === 'Sedang Keluar').length);

const keluarJagasHariIni = computed(() => {
    return izinsHariIni.value.filter((i) => {
        return i.status === 'Sedang Keluar' || (i.waktu_keluar && !i.keperluan?.startsWith('Kembali ke Pos Penjagaan SPPG'));
    });
});

const kembaliJagasHariIni = computed(() => {
    return izinsHariIni.value.filter((i) => {
        return i.waktu_kembali || i.status === 'Sudah Kembali' || (i.lat_kembali && i.lng_kembali);
    });
});

// ─── PAGINATION SEMUA TAB LAPORAN ──────────────────────────────────────────
const REPORT_PER_PAGE = 10;
const pageJurnal = ref(1);
const pageSerahTerima = ref(1);
const pageIzin = ref(1);
const pageKembaliJaga = ref(1);

function slicePaged(items, page) {
    const arr = Array.isArray(items) ? items : [];
    const totalPages = Math.max(1, Math.ceil(arr.length / REPORT_PER_PAGE));
    const safePage = Math.min(Math.max(1, page || 1), totalPages);
    const offset = (safePage - 1) * REPORT_PER_PAGE;
    return {
        items: arr.slice(offset, offset + REPORT_PER_PAGE),
        offset,
        total: arr.length,
    };
}

const paginatedJurnal = computed(() => slicePaged(form.value.details, pageJurnal.value));
const paginatedSerahTerima = computed(() => slicePaged(props.serahTerimasHariIni, pageSerahTerima.value));
const paginatedKeluarJaga = computed(() => slicePaged(keluarJagasHariIni.value, pageIzin.value));
const paginatedKembaliJaga = computed(() => slicePaged(kembaliJagasHariIni.value, pageKembaliJaga.value));

function goToRiwayatPage(page) {
    router.get(
        route('keamanan.index'),
        buildFilterParams({ page }),
        { preserveState: true, preserveScroll: true }
    );
}

function getDistanceFromSppg(lat, lng) {
    if (!lat || !lng) return null;
    const sppgLat = props.unitSppg?.latitude ? Number(props.unitSppg.latitude) : null;
    const sppgLng = props.unitSppg?.longitude ? Number(props.unitSppg.longitude) : null;
    if (sppgLat === null || sppgLng === null || isNaN(sppgLat) || isNaN(sppgLng)) return null;

    const latNum = Number(lat);
    const lngNum = Number(lng);
    if (isNaN(latNum) || isNaN(lngNum)) return null;

    const R = 6371000;
    const toRad = (deg) => (deg * Math.PI) / 180;
    const dLat = toRad(latNum - sppgLat);
    const dLng = toRad(lngNum - sppgLng);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRad(sppgLat)) * Math.cos(toRad(latNum)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    const distanceMeter = Math.round(R * c);

    if (distanceMeter >= 1000) {
        const km = (distanceMeter / 1000).toFixed(2).replace('.', ',');
        return `${km} km`;
    }
    return `${distanceMeter} m`;
}

const formattedTanggalAktif = computed(() => {
    if (!form.value.tanggal) return '-';
    try {
        const d = new Date(form.value.tanggal + 'T00:00:00');
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    } catch {
        return form.value.tanggal;
    }
});

// State Modal QR & Link
const showQrModal = ref(false);
const isLinkCopied = ref(false);
const isRefreshing = ref(false);

function copyPublicLink() {
    if (!props.formPublicUrl) return;
    navigator.clipboard.writeText(props.formPublicUrl).then(() => {
        isLinkCopied.value = true;
        setTimeout(() => {
            isLinkCopied.value = false;
        }, 3000);
    });
}

function openPublicForm() {
    if (props.formPublicUrl) {
        window.open(props.formPublicUrl, '_blank', 'noopener,noreferrer');
    }
}

// Handler Link Monitoring Keamanan Realtime
const isMonitoringLinkCopied = ref(false);
const showMonitoringQrModal = ref(false);

function copyMonitoringLink() {
    if (!props.monitoringPublicUrl) return;
    navigator.clipboard.writeText(props.monitoringPublicUrl).then(() => {
        isMonitoringLinkCopied.value = true;
        setTimeout(() => {
            isMonitoringLinkCopied.value = false;
        }, 3000);
    });
}

function openMonitoringPage() {
    if (props.monitoringPublicUrl) {
        window.open(props.monitoringPublicUrl, '_blank', 'noopener,noreferrer');
    }
}

function refreshData() {
    isRefreshing.value = true;
    router.reload({
        only: ['mutasiAktif', 'stats', 'riwayatList'],
        preserveScroll: true,
        onFinish: () => {
            isRefreshing.value = false;
            init24JamDetails();
        },
    });
}

function regenerateToken() {
    openKeamananConfirm(
        'Buat Ulang Link Form Keamanan?',
        'Link sebelumnya tidak akan dapat digunakan lagi setelah link baru diterbitkan.',
        () => router.post(route('keamanan.regenerate-token'), {}, { preserveScroll: true })
    );
}

function regenerateMonitoringToken() {
    openKeamananConfirm(
        'Buat Ulang Link Monitoring?',
        'Perangkat layar TV/pos atau pihak yang membuka link sebelumnya tidak akan menampilkan data lagi sampai link diperbarui.',
        () => router.post(route('keamanan.regenerate-monitoring-token'), {}, { preserveScroll: true })
    );
}

// Watch data mutasi aktif dari server (termasuk update dari link mandiri HP satpam)
watch(
    () => props.mutasiAktif,
    () => {
        init24JamDetails();
    },
    { deep: true }
);

// Auto-polling ringan setiap 20 detik agar inputan satpam dari HP langsung muncul otomatis
let pollInterval = null;

onMounted(() => {
    init24JamDetails();
    document.addEventListener('click', handleDocumentClick);
    pollInterval = setInterval(() => {
        witaClockTick.value = Date.now();
        router.reload({
            only: ['mutasiAktif', 'stats'],
            preserveScroll: true,
        });
    }, 20000);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    if (pollInterval) {
        clearInterval(pollInterval);
        pollInterval = null;
    }
});
</script>

<template>
    <AppLayout title="Keamanan - SIPEGE">
        <Head title="Keamanan - SIPEGE" />

        <Deferred :data="['mutasiAktif', 'petugasKeamanan', 'riwayatList', 'stats', 'pejabatSppg']">
            <template #fallback>
                <OperationalSkeleton variant="keamanan" />
            </template>

            <div class="space-y-5 pb-12">
            <!-- HEADER UTAMA -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3.5">
                    <div class="flex items-start sm:items-center gap-3">
                        <div class="h-11 w-11 sm:h-12 sm:w-12 rounded-2xl bg-slate-900 text-emerald-400 flex items-center justify-center shrink-0 shadow-xs border border-slate-800">
                            <ShieldCheck class="h-5 w-5 sm:h-6 sm:w-6 stroke-[2.2]" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight">
                                    Laporan Mutasi Keamanan SPPG
                                </h1>
                                <span class="px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                    {{ formattedTanggalAktif }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Laporan, Dokumentasi Foto &amp; Monitoring Petugas Keamanan
                            </p>
                        </div>
                    </div>

                    <!-- Tombol Aksi Header: Download Dropdown (Hari Ini / Periode / Rentang) -->
                    <div class="relative w-full sm:w-auto" data-download-dropdown>
                        <button
                            type="button"
                            @click.stop="showDownloadDropdown = !showDownloadDropdown"
                            :disabled="isDownloadingPdf"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            title="Export Laporan Mutasi Keamanan (PDF)"
                        >
                            <Download class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>{{ isDownloadingPdf ? (pdfProgressLabel || 'Menyiapkan...') : 'Export' }}</span>
                            <ChevronDown
                                class="h-3.5 w-3.5 text-slate-400 shrink-0 transition-transform duration-150"
                                :class="showDownloadDropdown ? 'rotate-180' : ''"
                            />
                        </button>

                        <div
                            v-if="showDownloadDropdown"
                            class="absolute right-0 mt-2 w-full sm:w-72 bg-white rounded-2xl border border-slate-200 shadow-xl py-1.5 z-40 text-left"
                        >
                            <div class="px-3.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                Pilih Cakupan Laporan PDF
                            </div>
                            <button
                                type="button"
                                @click="downloadPdfByMode('hari_ini')"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 flex items-start gap-2.5 transition-colors cursor-pointer"
                            >
                                <Clock class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Hari Ini</div>
                                    <div class="text-[11px] text-slate-500 truncate">{{ formattedTodayIndo }}</div>
                                </div>
                            </button>
                            <button
                                v-if="filterTanggal && filterTanggal !== todayIsoStr"
                                type="button"
                                @click="downloadPdfByMode('tanggal_aktif')"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 flex items-start gap-2.5 transition-colors cursor-pointer"
                            >
                                <Calendar class="h-4 w-4 text-emerald-600 shrink-0 mt-0.5" />
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Tanggal Dipilih</div>
                                    <div class="text-[11px] text-slate-500 truncate">{{ formattedTanggalAktif }}</div>
                                </div>
                            </button>
                            <div class="my-1 border-t border-slate-100"></div>
                            <button
                                type="button"
                                @click="openDownloadRangeModal('periode')"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 flex items-start gap-2.5 transition-colors cursor-pointer"
                            >
                                <FileText class="h-4 w-4 text-indigo-600 shrink-0 mt-0.5" />
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Per Periode</div>
                                    <div class="text-[11px] text-slate-500">Unduh laporan 1 periode operasional</div>
                                </div>
                            </button>
                            <button
                                type="button"
                                @click="openDownloadRangeModal('rentang')"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 flex items-start gap-2.5 transition-colors cursor-pointer"
                            >
                                <Calendar class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Pilih Rentang Tanggal</div>
                                    <div class="text-[11px] text-slate-500">Tentukan tanggal mulai &amp; selesai</div>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 2 KOTAK LINK PUBLIK RESMI SPPG (FORMULIR INPUT & LIVE MONITORING) - Clean White Cards -->
                <div class="mt-5 grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                    <!-- LINK 1: FORMULIR INPUT PETUGAS KEAMANAN (HP SATPAM) -->
                    <div v-if="props.formPublicUrl" class="p-4 bg-white rounded-2xl border border-slate-200 shadow-xs space-y-2.5 hover:border-emerald-300 transition-colors">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                                <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center shrink-0">
                                    <Smartphone class="h-4.5 w-4.5" />
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-xs sm:text-sm font-black text-slate-900 leading-tight">
                                        Formulir Laporan Petugas Keamanan
                                    </h3>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        Dibuka petugas keamanan tiap 1 jam di HP
                                    </p>
                                </div>
                            </div>
                            <span class="self-start sm:self-center px-2.5 py-0.5 rounded-full text-[9.5px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                                Form Input
                            </span>
                        </div>

                        <div class="flex items-center bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5">
                            <LinkIcon class="h-3.5 w-3.5 text-emerald-600 mr-2 shrink-0" />
                            <input
                                type="text"
                                readonly
                                :value="props.formPublicUrl"
                                class="w-full bg-transparent border-none p-0 text-[11px] font-mono font-bold text-slate-800 focus:ring-0 select-all truncate"
                            />
                        </div>

                        <div class="grid grid-cols-2 sm:flex sm:items-center gap-1.5 sm:flex-wrap pt-0.5">
                            <button
                                type="button"
                                @click="copyPublicLink"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-2 sm:py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shadow-xs transition-colors"
                            >
                                <Check v-if="isLinkCopied" class="h-3.5 w-3.5 shrink-0" />
                                <Copy v-else class="h-3.5 w-3.5 shrink-0" />
                                <span>{{ isLinkCopied ? 'Tersalin!' : 'Salin Link' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="openPublicForm"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-2 sm:py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 cursor-pointer transition-colors"
                            >
                                <ExternalLink class="h-3.5 w-3.5 text-slate-500 shrink-0" />
                                <span>Buka Form</span>
                            </button>

                            <button
                                type="button"
                                @click="showQrModal = true"
                                class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:py-1.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 cursor-pointer transition-colors shadow-2xs"
                            >
                                <QrCode class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                <span>QR Code</span>
                            </button>

                            <button
                                type="button"
                                @click="regenerateToken"
                                class="p-1.5 text-slate-400 hover:text-rose-600 text-[10.5px] underline cursor-pointer sm:ml-auto text-center sm:text-right transition-colors"
                                title="Buat ulang link jika ingin mengganti URL"
                            >
                                Buat Ulang
                            </button>
                        </div>
                    </div>

                    <!-- LINK 2: MONITORING KEAMANAN REALTIME (COMMAND CENTER / TV / PIMPINAN) -->
                    <div v-if="props.monitoringPublicUrl" class="p-4 bg-white rounded-2xl border border-slate-200 shadow-xs space-y-2.5 hover:border-indigo-300 transition-colors">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                                <div class="h-9 w-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 flex items-center justify-center shrink-0">
                                    <Radio class="h-4.5 w-4.5" />
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-xs sm:text-sm font-black text-slate-900 leading-tight">
                                        Monitoring Petugas Keamanan
                                    </h3>
                                    <p class="text-[11px] text-slate-600 mt-0.5">
                                        Laporan terkini tiap petugas &amp; peta posisi
                                    </p>
                                </div>
                            </div>
                            <span class="self-start sm:self-center px-2.5 py-0.5 rounded-md text-[9.5px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200 shrink-0">
                                Live Display
                            </span>
                        </div>

                        <div class="flex items-center bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5">
                            <LinkIcon class="h-3.5 w-3.5 text-indigo-600 mr-2 shrink-0" />
                            <input
                                type="text"
                                readonly
                                :value="props.monitoringPublicUrl"
                                class="w-full bg-transparent border-none p-0 text-[11px] font-mono font-bold text-slate-800 focus:ring-0 select-all truncate"
                            />
                        </div>

                        <div class="grid grid-cols-2 sm:flex sm:items-center gap-1.5 sm:flex-wrap pt-0.5">
                            <button
                                type="button"
                                @click="copyMonitoringLink"
                                class="inline-flex items-center justify-center gap-1.5 px-2.5 sm:px-3 py-2 sm:py-1.5 rounded-xl text-[11px] sm:text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white cursor-pointer shadow-xs transition-colors whitespace-nowrap"
                            >
                                <Check v-if="isMonitoringLinkCopied" class="h-3.5 w-3.5 shrink-0" />
                                <Copy v-else class="h-3.5 w-3.5 shrink-0" />
                                <span>{{ isMonitoringLinkCopied ? 'Tersalin!' : 'Salin Link' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="openMonitoringPage"
                                class="inline-flex items-center justify-center gap-1.5 px-2.5 sm:px-3 py-2 sm:py-1.5 rounded-xl text-[11px] sm:text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 cursor-pointer transition-colors whitespace-nowrap"
                                title="Buka layar live monitoring (cocok untuk TV pos / pimpinan)"
                            >
                                <ExternalLink class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                                <span>Layar Monitor</span>
                            </button>

                            <button
                                type="button"
                                @click="showMonitoringQrModal = true"
                                class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:py-1.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 cursor-pointer transition-colors shadow-2xs"
                            >
                                <QrCode class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                                <span>QR Code</span>
                            </button>

                            <button
                                type="button"
                                @click="regenerateMonitoringToken"
                                class="p-1.5 text-slate-400 hover:text-rose-600 text-[10.5px] underline cursor-pointer sm:ml-auto text-center sm:text-right transition-colors"
                                title="Buat ulang link jika ingin mengganti URL monitoring"
                            >
                                Buat Ulang
                            </button>
                        </div>
                    </div>
                </div>

                <!-- FILTER BAR & TABS -->
                <div class="mt-4 pt-4 border-t border-slate-100 flex flex-col gap-3">
                    <!-- Baris 1: Filter Tanggal (Kiri 50%) & Info Siklus 24 Jam (Kanan 50%) -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-stretch">
                        <PeriodDateFilterBar
                            :periodes="periodeList"
                            :start-date="activeTanggalMulai"
                            :end-date="activeTanggalSelesai"
                            :mode="activeMode"
                            :periode-id="activePeriodeId"
                            :is-all-time="isFilterAllTime"
                            :marked-dates="props.recordedDates"
                            :auto-init="false"
                            compact
                            class="h-full"
                            @change="handleDateFilterChange"
                        />
                        <div class="h-full flex items-center gap-2.5 px-3.5 py-2.5 sm:px-4 rounded-2xl text-xs font-bold bg-sky-50/80 text-sky-800 border border-sky-200 shadow-2xs">
                            <Clock class="h-4 w-4 text-sky-600 shrink-0" />
                            <span class="leading-snug">Siklus 24 Jam: {{ formattedHariPertama }} (06.00) s/d {{ formattedHariKedua }} (06.00)</span>
                        </div>
                    </div>

                    <!-- Baris 2: Tab Switcher (Single-row clean horizontal scroll on smaller viewports) -->
                    <div class="pt-3 border-t border-slate-100 w-full overflow-x-auto pb-0.5">
                        <div class="inline-flex flex-nowrap items-center p-1 bg-slate-100/90 rounded-xl border border-slate-200 text-xs shadow-2xs gap-1 whitespace-nowrap">
                            <!-- 1. TAB PENGECEKAN -->
                            <button
                                v-if="can('keamanan', 'tab_jurnal')"
                                type="button"
                                @click="activeTab = 'jurnal'"
                                :class="[
                                    activeTab === 'jurnal'
                                        ? 'bg-white text-slate-900 font-bold shadow-xs border border-slate-200'
                                        : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                    'px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shrink-0'
                                ]"
                            >
                                <Clock class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                <span>Pengecekan</span>
                            </button>

                            <!-- 2. TAB SERAH TERIMA -->
                            <button
                                v-if="can('keamanan', 'tab_serah_terima')"
                                type="button"
                                @click="activeTab = 'serah_terima'"
                                :class="[
                                    activeTab === 'serah_terima'
                                        ? 'bg-white text-slate-900 font-bold shadow-xs border border-slate-200'
                                        : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                    'px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shrink-0'
                                ]"
                            >
                                <ArrowRightLeft class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                                <span>Serah Terima ({{ serahTerimasHariIni.length }})</span>
                            </button>

                            <!-- 3. TAB KELUAR JAGA -->
                            <button
                                v-if="can('keamanan', 'tab_izin')"
                                type="button"
                                @click="activeTab = 'izin'"
                                :class="[
                                    activeTab === 'izin'
                                        ? 'bg-white text-slate-900 font-bold shadow-xs border border-slate-200'
                                        : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                    'px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer relative shrink-0'
                                ]"
                            >
                                <LogOut class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                                <span>Keluar Jaga ({{ keluarJagasHariIni.length }})</span>
                                <span
                                    v-if="countIzinSedangKeluar > 0"
                                    class="h-2 w-2 rounded-xs bg-amber-500 absolute top-0.5 right-0.5"
                                ></span>
                            </button>

                            <!-- 4. TAB KEMBALI JAGA -->
                            <button
                                v-if="can('keamanan', 'tab_kembali_jaga')"
                                type="button"
                                @click="activeTab = 'kembali_jaga'"
                                :class="[
                                    activeTab === 'kembali_jaga'
                                        ? 'bg-white text-slate-900 font-bold shadow-xs border border-slate-200'
                                        : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                    'px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shrink-0'
                                ]"
                            >
                                <LogIn class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                <span>Kembali Jaga ({{ kembaliJagasHariIni.length }})</span>
                            </button>

                            <!-- 5. TAB RIWAYAT -->
                            <button
                                v-if="can('keamanan', 'tab_riwayat')"
                                type="button"
                                @click="activeTab = 'riwayat'"
                                :class="[
                                    activeTab === 'riwayat'
                                        ? 'bg-white text-slate-900 font-bold shadow-xs border border-slate-200'
                                        : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                    'px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shrink-0'
                                ]"
                            >
                                <Calendar class="h-3.5 w-3.5 text-blue-600 shrink-0" />
                                <span>Riwayat ({{ riwayatList.total || riwayatList.data?.length || 0 }})</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 1: FORMULIR JURNAL 24 JAM FIXED -->
            <div v-show="activeTab === 'jurnal'" class="space-y-5">
                <!-- 4 KPI SUMMARY CARDS -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <!-- 1. Progres Laporan 24 Jam -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                                <span>Progres Tugas Jaga (06.00 - 06.00 WITA)</span>
                                <Clock class="h-4 w-4 text-emerald-500 shrink-0" />
                            </div>
                            <div class="text-base sm:text-lg font-black text-slate-900">
                                {{ totalReportedCount }} / 24 Jam
                                <span class="text-xs font-bold text-emerald-600 ml-1">({{ reportedPercent }}%)</span>
                            </div>
                            <!-- Progress Bar -->
                            <div class="w-full bg-slate-100 rounded-full h-1.5 mt-2 overflow-hidden">
                                <div
                                    class="bg-emerald-500 h-1.5 rounded-full transition-all duration-500"
                                    :style="{ width: reportedPercent + '%' }"
                                ></div>
                            </div>
                        </div>
                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200">
                                Belum: {{ siklusStatsSummary.sisaBelum }} Jam
                            </span>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-md border"
                                :class="
                                    siklusStatsSummary.terlewat > 0
                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                        : 'bg-slate-50 text-slate-500 border-slate-200'
                                "
                            >
                                Terlewat: {{ siklusStatsSummary.terlewat }} Jam
                            </span>
                            <span
                                v-if="siklusStatsSummary.diklarifikasi > 0"
                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-orange-50 text-orange-800 border border-orange-200"
                            >
                                {{ siklusStatsSummary.diklarifikasi }} Diklarifikasi
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-50 text-blue-800 border border-blue-200">
                                Target: {{ formatJamLabel(siklusStatsSummary.targetJam) }} Jam/Org (24 ÷ {{ siklusStatsSummary.jumlahPetugas }})
                            </span>
                        </div>
                    </div>

                    <!-- 2. Status Lingkungan Terlapor -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
                        <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                            <span>Status Lingkungan</span>
                            <ShieldCheck v-if="totalTidakAmanCount === 0" class="h-4 w-4 text-emerald-500" />
                            <ShieldAlert v-else class="h-4 w-4 text-rose-500" />
                        </div>
                        <div
                            class="text-base sm:text-lg font-black"
                            :class="totalReportedCount === 0 ? 'text-slate-400' : (totalTidakAmanCount === 0 ? 'text-emerald-700' : 'text-rose-700')"
                        >
                            {{ totalReportedCount === 0 ? 'Belum Ada Laporan' : (totalTidakAmanCount === 0 ? '✓ AMAN TERKENDALI' : `⚠️ ${totalTidakAmanCount} Jam Insiden`) }}
                        </div>
                        <span class="text-[10.5px] text-slate-400 mt-1 block">
                            {{ totalAmanCount }} jam aman dari {{ totalReportedCount }} jam terlapor
                        </span>
                    </div>

                    <!-- 3. Petugas Divisi Keamanan -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
                        <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                            <span>Petugas Keamanan</span>
                            <Users class="h-4 w-4 text-blue-500" />
                        </div>
                        <div class="text-sm sm:text-base font-bold text-slate-900 truncate">
                            {{ petugasKeamanan.map(p => p.nama).join(' & ') || '2 Petugas Jaga' }}
                        </div>
                        <span class="text-[10.5px] text-blue-700 font-semibold mt-1 block">
                            {{ petugasKeamanan.length }} Petugas Jaga Resmi Terdaftar
                        </span>
                    </div>

                <!-- 4. Izin Keluar Hari Ini -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
                        <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                            <span>Izin Keluar Hari Ini</span>
                            <LogOut class="h-4 w-4 text-amber-600" />
                        </div>
                        <div class="text-base sm:text-lg font-black text-slate-900">
                            {{ izinsHariIni.length }} Izin Tercatat
                        </div>
                        <span class="text-[10.5px] mt-1 block font-semibold" :class="countIzinSedangKeluar > 0 ? 'text-amber-700' : 'text-emerald-700'">
                            {{ countIzinSedangKeluar > 0 ? `⚠️ ${countIzinSedangKeluar} Masih Di Luar Pos` : '✓ Semua Sudah di Pos' }}
                        </span>
                    </div>
                </div>

                <!-- REKAP JAM KERJA PER PETUGAS KEAMANAN (SIKLUS 24 JAM) -->
                <div
                    v-if="petugasKerjaStats.length > 0"
                    class="grid grid-cols-1 md:grid-cols-2 gap-3.5"
                >
                    <div
                        v-for="pk in petugasKerjaStats"
                        :key="'kpi-kerja-' + pk.id"
                        class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs space-y-2.5"
                    >
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="h-8 w-8 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center font-black text-xs shrink-0">
                                    {{ pk.nama.charAt(0) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-black text-slate-900 truncate">{{ pk.nama }}</div>
                                    <div class="text-[10px] text-slate-500">Jam Kerja Siklus Ini (24 ÷ {{ pk.jumlahPetugas }} Petugas)</div>
                                </div>
                            </div>
                            <span
                                class="text-xs font-black font-mono px-2 py-0.5 rounded-lg border whitespace-nowrap"
                                :class="
                                    pk.jamBelum <= 0
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : pk.jamTerlewat > 0
                                          ? 'bg-rose-50 text-rose-700 border-rose-200'
                                          : 'bg-blue-50 text-blue-700 border-blue-200'
                                "
                            >
                                {{ formatJamLabel(pk.jamSudah) }} / {{ formatJamLabel(pk.targetJam) }} Jam ({{ pk.persen }}%)
                            </span>
                        </div>

                        <div class="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                            <div
                                class="h-1.5 rounded-full transition-all duration-500"
                                :class="
                                    pk.jamBelum <= 0
                                        ? 'bg-emerald-500'
                                        : pk.jamTerlewat > 0
                                          ? 'bg-amber-500'
                                          : 'bg-blue-600'
                                "
                                :style="{ width: Math.min(100, pk.persen || 0) + '%' }"
                            ></div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div class="rounded-xl bg-slate-50 border border-emerald-200/80 px-2.5 py-1.5 text-center">
                                <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Sudah Kerja</span>
                                <span class="block text-xs font-black text-emerald-700 mt-0.5">{{ formatJamLabel(pk.jamSudah) }} Jam</span>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-blue-200/80 px-2.5 py-1.5 text-center">
                                <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Harus Dipenuhi</span>
                                <span class="block text-xs font-black text-blue-700 mt-0.5">{{ formatJamLabel(pk.targetJam) }} Jam</span>
                            </div>
                            <div
                                class="rounded-xl bg-slate-50 border px-2.5 py-1.5 text-center"
                                :class="pk.jamBelum > 0 ? 'border-amber-200' : 'border-slate-200'"
                            >
                                <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Lagi Belum</span>
                                <span
                                    class="block text-xs font-black mt-0.5"
                                    :class="pk.jamBelum > 0 ? 'text-amber-700' : 'text-emerald-700'"
                                >
                                    {{ formatJamLabel(pk.jamBelum) }} Jam
                                </span>
                            </div>
                            <div
                                class="rounded-xl border px-2.5 py-1.5 text-center"
                                :class="pk.jamTerlewat > 0 ? 'border-rose-200 bg-rose-50/60' : 'border-slate-200 bg-slate-50'"
                            >
                                <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Terlewat</span>
                                <span
                                    class="block text-xs font-black mt-0.5"
                                    :class="pk.jamTerlewat > 0 ? 'text-rose-700' : 'text-slate-600'"
                                >
                                    {{ formatJamLabel(pk.jamTerlewat) }} Jam
                                </span>
                            </div>
                        </div>

                        <p
                            v-if="pk.jamBelum <= 0"
                            class="text-[10.5px] font-bold text-emerald-700"
                        >
                            ✓ Target jam kerja ({{ formatJamLabel(pk.targetJam) }} jam) pada siklus ini sudah terpenuhi.
                        </p>
                        <p
                            v-else-if="pk.jamTerlewat > 0"
                            class="text-[10.5px] font-semibold text-rose-700"
                        >
                            ⚠ Tersisa {{ pk.sisaSesiSiklus }} sesi jam lagi di siklus ini, {{ formatJamLabel(pk.jamTerlewat) }} jam target sudah terlewat.
                        </p>
                    </div>
                </div>

                <!-- TABEL 24 BARIS MUTLAK JURNAL PENGECEKAN TIAP JAM (HASIL FORM PETUGAS) -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                    <!-- Sub-bar Aksi Tabel -->
                    <div class="p-3.5 sm:p-4 bg-slate-50/80 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h4 class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2">
                                    <Clock class="h-4 w-4 text-emerald-600 shrink-0" />
                                    <span>Jurnal Tugas Jaga Siklus 24 Jam (06.00 - 06.00 WITA)</span>
                                </h4>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 whitespace-nowrap">
                                    {{ totalReportedCount }} / 24 Terisi
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                Siklus: <strong class="text-slate-800">{{ labelRentangOperasional || (formattedHariPertama + ' s/d ' + formattedHariKedua) }}</strong>. Menampilkan laporan yang dikirimkan petugas keamanan setiap jam.
                            </p>
                        </div>

                        <!-- Status Auto-Sync & Refresh -->
                        <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2">
                            <span class="inline-flex items-center gap-1.5 text-[10.5px] font-semibold text-slate-600 bg-white px-2.5 py-1.5 rounded-xl border border-slate-200">
                                <span class="h-2 w-2 rounded-xs bg-emerald-500 shrink-0"></span>
                                <span>Auto-Sync (20s)</span>
                            </span>

                            <button
                                type="button"
                                @click="refreshData"
                                :disabled="isRefreshing"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 shadow-2xs cursor-pointer transition-colors whitespace-nowrap"
                                title="Segarkan data inputan terbaru dari petugas"
                            >
                                <RefreshCw class="h-3.5 w-3.5 text-slate-500 shrink-0" :class="isRefreshing ? 'animate-spin' : ''" />
                                <span>{{ isRefreshing ? 'Menyegarkan...' : 'Segarkan Data' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Mobile Card View Jurnal 24 Jam -->
                    <div class="md:hidden divide-y divide-slate-200">
                        <div
                            v-for="(it, idx) in paginatedJurnal.items"
                            :key="'mob-jurnal-' + it.jam"
                            class="p-3.5 space-y-2.5"
                            :class="it.is_reported ? (it.kondisi === 'Tidak Aman' ? 'bg-rose-50/40' : 'bg-white') : 'bg-slate-50/50 text-slate-500'"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-[11px] font-black text-slate-400">#{{ paginatedJurnal.offset + idx + 1 }}</span>
                                        <span class="inline-block px-2 py-0.5 rounded-lg bg-slate-100 font-mono font-bold text-slate-900 text-[11px] border border-slate-200">
                                            {{ it.jam }}
                                        </span>
                                        <span
                                            v-if="it.is_next_day"
                                            class="px-1.5 py-0.5 rounded text-[9px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200"
                                        >
                                            {{ formattedHariKedua }}
                                        </span>
                                        <span
                                            v-else
                                            class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600 border border-slate-200"
                                        >
                                            {{ formattedHariPertama }}
                                        </span>
                                    </div>
                                    <div v-if="it.is_reported" class="text-[11px] font-bold text-emerald-700 flex items-center gap-1">
                                        <CheckCircle2 class="h-3 w-3 shrink-0" />
                                        <span>{{ it.reports && it.reports.length > 1 ? `${it.reports.length} Laporan Masuk` : `Terlapor: ${formatWaktuWita(it.waktu_cek)}` }}</span>
                                    </div>
                                    <div v-else class="text-[10.5px] text-slate-400 font-semibold flex items-center gap-1">
                                        <Clock class="h-3 w-3 shrink-0" />
                                        <span>Menunggu Laporan</span>
                                    </div>
                                </div>

                                <div v-if="it.is_reported" class="shrink-0 flex flex-col items-end gap-1">
                                    <span
                                        v-if="it.kondisi === 'Tidak Aman'"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-extrabold"
                                    >
                                        <AlertTriangle class="h-2.5 w-2.5" />
                                        <span>Tidak Aman</span>
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-extrabold"
                                    >
                                        <Check class="h-2.5 w-2.5" />
                                        <span>Aman</span>
                                    </span>
                                    <span
                                        v-if="it.data_pengecekan?.cuaca"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9.5px] font-bold border"
                                        :class="getCuacaBadge(it.data_pengecekan.cuaca).color"
                                    >
                                        <component :is="getCuacaBadge(it.data_pengecekan.cuaca).icon" class="h-2.5 w-2.5" />
                                        <span>{{ it.data_pengecekan.cuaca }}</span>
                                    </span>
                                </div>
                            </div>

                            <template v-if="it.is_reported">
                                <div v-if="!it.reports || it.reports.length <= 1" class="space-y-2">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <span class="font-bold text-slate-900 truncate">{{ it.petugas_nama || 'Petugas Keamanan' }}</span>
                                        <span v-if="it.lokasi_nama" class="text-[10.5px] text-slate-500 truncate max-w-[160px]">{{ it.lokasi_nama }}</span>
                                    </div>

                                    <div v-if="it.data_pengecekan" class="space-y-1.5">
                                        <span
                                            v-if="getDetailInsights(it)?.allAreasSafe"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold"
                                        >
                                            <Check class="h-3 w-3 text-emerald-600" />
                                            <span>21/21 Area Kerja Aman</span>
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-rose-50 text-rose-800 border border-rose-300 text-[10px] font-bold"
                                        >
                                            <AlertTriangle class="h-3 w-3 text-rose-600 shrink-0" />
                                            <span>{{ getDetailInsights(it)?.unsafeAreas.length }} Bermasalah: {{ getDetailInsights(it)?.unsafeAreas.join(', ') }}</span>
                                        </span>

                                        <p v-if="getDetailInsights(it)?.catatanTambahan" class="text-[11px] text-slate-700 bg-amber-50/70 p-2 rounded-lg border border-amber-200/80">
                                            <strong>Catatan:</strong> {{ getDetailInsights(it)?.catatanTambahan }}
                                        </p>
                                    </div>
                                    <p v-else class="text-xs text-slate-700">
                                        {{ it.uraian_kejadian || 'Situasi aman terkendali, area steril dan terpantau normal.' }}
                                    </p>

                                    <div v-if="it.foto_url" class="pt-1">
                                        <button
                                            type="button"
                                            @click="openFotoLightbox(it.foto_url, `Dokumentasi Foto • ${it.jam} (${it.petugas_nama || 'Petugas'})`)"
                                            class="relative block w-full h-36 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 shadow-2xs cursor-pointer"
                                        >
                                            <img
                                                :src="it.foto_url"
                                                :alt="`Foto ${it.jam}`"
                                                width="320"
                                                height="144"
                                                class="w-full h-full object-cover"
                                            />
                                            <span class="absolute bottom-1.5 right-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-950/75 text-white text-[10px] font-bold">
                                                <Camera class="h-3 w-3 text-emerald-400" />
                                                Perbesar
                                            </span>
                                        </button>
                                    </div>

                                    <div v-if="it.data_pengecekan || (it.latitude && it.longitude)" class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                        <button
                                            v-if="it.data_pengecekan"
                                            type="button"
                                            @click="openChecklistModal(it)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold cursor-pointer whitespace-nowrap"
                                        >
                                            <FileText class="h-3 w-3 shrink-0" />
                                            <span>Rincian Checklist</span>
                                        </button>
                                        <button
                                            v-if="it.latitude && it.longitude"
                                            type="button"
                                            @click="openMapModal(it, `Koordinat Tugas Jaga Jam ${it.jam}`, 'row')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold cursor-pointer whitespace-nowrap"
                                        >
                                            <Map class="h-3 w-3 text-emerald-400 shrink-0" />
                                            <span>Lihat Peta</span>
                                        </button>
                                    </div>
                                </div>

                                <div v-else class="space-y-2">
                                    <div
                                        v-for="(rep, rIdx) in it.reports"
                                        :key="'mob-rep-' + (rep.id || rIdx)"
                                        class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5"
                                    >
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-bold text-blue-900">#{{ rIdx + 1 }} • {{ rep.petugas_nama || 'Petugas' }} ({{ formatWaktuWita(rep.waktu_cek) }})</span>
                                            <span class="text-[10px] font-bold" :class="rep.kondisi === 'Tidak Aman' ? 'text-rose-700' : 'text-emerald-700'">{{ rep.kondisi || 'Aman' }}</span>
                                        </div>
                                        <div v-if="rep.foto_url" class="pt-0.5">
                                            <button
                                                type="button"
                                                @click="openFotoLightbox(rep.foto_url, `Dokumentasi Foto • ${rep.petugas_nama || 'Petugas'} (${formatWaktuWita(rep.waktu_cek)})`)"
                                                class="relative block w-full h-32 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 shadow-2xs cursor-pointer"
                                            >
                                                <img
                                                    :src="rep.foto_url"
                                                    :alt="`Foto ${rep.petugas_nama || 'Petugas'}`"
                                                    width="320"
                                                    height="128"
                                                    class="w-full h-full object-cover"
                                                />
                                                <span class="absolute bottom-1.5 right-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-950/75 text-white text-[10px] font-bold">
                                                    <Camera class="h-3 w-3 text-emerald-400" />
                                                    Perbesar
                                                </span>
                                            </button>
                                        </div>
                                        <div v-if="rep.data_pengecekan || (rep.latitude && rep.longitude)" class="flex flex-wrap gap-1.5 pt-0.5">
                                            <button
                                                v-if="rep.data_pengecekan"
                                                type="button"
                                                @click="openChecklistModal(rep)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10.5px] font-bold cursor-pointer whitespace-nowrap"
                                            >
                                                <FileText class="h-3 w-3 shrink-0" />
                                                <span>Checklist</span>
                                            </button>
                                            <button
                                                v-if="rep.latitude && rep.longitude"
                                                type="button"
                                                @click="openMapModal(rep, `Koordinat Laporan #${rIdx + 1} (${rep.jam})`, 'row')"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-900 text-white text-[10.5px] font-bold cursor-pointer whitespace-nowrap"
                                            >
                                                <MapPin class="h-3 w-3 text-emerald-400 shrink-0" />
                                                <span>Lihat Peta</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Tabel Isi 24 Jam Monitoring -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse min-w-[1050px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10px]">
                                    <th class="py-2.5 px-3 w-10 text-center">No</th>
                                    <th class="py-2.5 px-3 w-48">Rentang Jam &amp; Waktu</th>
                                    <th class="py-2.5 px-3 w-48">Petugas Melapor</th>
                                    <th class="py-2.5 px-3 w-36 text-center">Cuaca &amp; Kondisi</th>
                                    <th class="py-2.5 px-3 min-w-[300px]">Rincian Pengecekan &amp; Temuan</th>
                                    <th class="py-2.5 px-3 w-36 text-center">Dokumentasi Foto</th>
                                    <th class="py-2.5 px-3 w-48 text-center">Titik Lokasi (GPS)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-800">
                                <tr
                                    v-for="(it, idx) in paginatedJurnal.items"
                                    :key="it.jam"
                                    :class="[
                                        'transition-colors',
                                        it.is_reported
                                            ? (it.kondisi === 'Tidak Aman' ? 'bg-rose-50/50 hover:bg-rose-50/80' : 'bg-white hover:bg-slate-50/80')
                                            : 'bg-slate-50/40 text-slate-400 hover:bg-slate-50/70'
                                    ]"
                                >
                                    <!-- No -->
                                    <td class="py-3 px-3 text-center font-bold text-slate-500 align-top">
                                        {{ paginatedJurnal.offset + idx + 1 }}
                                    </td>

                                    <!-- Rentang Jam & Waktu Pengecekan Realtime -->
                                    <td class="py-3 px-3 align-top">
                                        <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-100 font-mono font-bold text-slate-900 text-[11px] border border-slate-200 whitespace-nowrap">
                                            {{ it.jam }}
                                        </span>
                                        <!-- Badge Indikator Hari Pertama / Hari Berikutnya -->
                                        <div class="mt-1.5 flex flex-col items-start gap-1">
                                            <span
                                                v-if="it.is_next_day"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase tracking-wide bg-indigo-100 text-indigo-800 border border-indigo-200 whitespace-nowrap"
                                            >
                                                Hari Berikutnya
                                            </span>
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold border whitespace-nowrap"
                                                :class="it.is_next_day ? 'bg-indigo-50 text-indigo-900 border-indigo-200' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                            >
                                                {{ it.is_next_day ? formattedHariKedua : formattedHariPertama }}
                                            </span>
                                        </div>
                                        <div v-if="it.is_reported" class="mt-1.5 space-y-0.5">
                                            <div v-if="it.reports && it.reports.length > 1" class="flex items-center gap-1">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-blue-100 text-blue-800 border border-blue-200 whitespace-nowrap">
                                                    <CheckCircle2 class="h-3 w-3 text-blue-600 shrink-0" />
                                                    <span>{{ it.reports.length }} Laporan Masuk</span>
                                                </span>
                                            </div>
                                            <div v-else class="flex items-center gap-1 text-[10.5px] font-bold text-emerald-700 whitespace-nowrap">
                                                <CheckCircle2 class="h-3 w-3 text-emerald-600 shrink-0" />
                                                <span>Terlapor: {{ formatWaktuWita(it.waktu_cek) }}</span>
                                            </div>
                                        </div>
                                        <div v-else class="mt-1.5 flex items-center gap-1 text-[10.5px] text-slate-400 font-semibold whitespace-nowrap">
                                            <Clock class="h-3 w-3 shrink-0" />
                                            <span>Menunggu Laporan</span>
                                        </div>
                                    </td>

                                    <!-- Petugas yang Mengisi Form -->
                                    <td class="py-3 px-3 align-top">
                                        <template v-if="it.is_reported">
                                            <!-- Jika 1 laporan -->
                                            <div v-if="!it.reports || it.reports.length <= 1" class="flex items-center gap-2">
                                                <div class="h-8 w-8 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center font-black text-xs shrink-0">
                                                    <Users class="h-4 w-4" />
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="font-bold text-slate-900 block text-xs truncate">{{ it.petugas_nama || 'Petugas Keamanan' }}</span>
                                                        <span v-if="it.tipe_laporan === 'izin_keluar'" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-amber-50 text-amber-800 border border-amber-300">Izin Keluar</span>
                                                        <span v-else-if="it.tipe_laporan === 'sedang_diluar'" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-sky-50 text-sky-800 border border-sky-300">Sedang di Luar</span>
                                                        <span v-else-if="it.tipe_laporan === 'kembali_jaga'" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-300">Kembali Jaga</span>
                                                        <span v-else-if="it.tipe_laporan === 'serah_terima'" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-300">{{ it.kategori_label || 'Serah Terima' }}</span>
                                                        <span v-else-if="it.tipe_laporan === 'klarifikasi' || it.is_klarifikasi" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-orange-100 text-orange-800 border border-orange-300">Klarifikasi Terlambat</span>
                                                        <span v-if="it.is_klarifikasi && it.tipe_laporan !== 'klarifikasi'" class="px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-orange-100 text-orange-800 border border-orange-300">Klarifikasi Terlambat</span>
                                                    </div>
                                                    <span class="text-[10px] text-slate-400 block truncate">Divisi Keamanan</span>
                                                </div>
                                            </div>

                                            <!-- Jika lebih dari 1 laporan dalam rentang waktu yang sama -->
                                            <div v-else class="space-y-1.5">
                                                <div
                                                    v-for="(rep, rIdx) in it.reports"
                                                    :key="rep.id || rIdx"
                                                    class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-50 border border-slate-200/80"
                                                >
                                                    <div class="h-6 w-6 rounded-md bg-blue-100 text-blue-800 flex items-center justify-center font-bold text-[10px] shrink-0">
                                                        #{{ rIdx + 1 }}
                                                    </div>
                                                    <div class="min-w-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="font-bold text-slate-900 text-xs truncate">{{ rep.petugas_nama || 'Petugas' }}</span>
                                                            <span v-if="rep.tipe_laporan === 'izin_keluar'" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-amber-50 text-amber-800 border border-amber-300">Izin Keluar</span>
                                                            <span v-else-if="rep.tipe_laporan === 'sedang_diluar'" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-sky-50 text-sky-800 border border-sky-300">Sedang di Luar</span>
                                                            <span v-else-if="rep.tipe_laporan === 'kembali_jaga'" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-300">Kembali Jaga</span>
                                                            <span v-else-if="rep.tipe_laporan === 'serah_terima'" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-300">{{ rep.kategori_label || 'Serah Terima' }}</span>
                                                            <span v-else-if="rep.tipe_laporan === 'klarifikasi' || rep.is_klarifikasi" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-orange-100 text-orange-800 border border-orange-300">Klarifikasi Terlambat</span>
                                                            <span v-if="rep.is_klarifikasi && rep.tipe_laporan !== 'klarifikasi'" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-orange-100 text-orange-800 border border-orange-300">Klarifikasi Terlambat</span>
                                                        </div>
                                                        <span class="text-[9.5px] text-slate-500 font-mono block">Pukul {{ formatWaktuWita(rep.waktu_cek) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                        <template v-else>
                                            <span class="text-slate-400 italic text-[11px]">- (Menunggu Jadwal)</span>
                                        </template>
                                    </td>

                                    <!-- Cuaca & Kondisi -->
                                    <td class="py-3 px-3 text-center align-top">
                                        <template v-if="it.is_reported">
                                            <!-- Jika 1 laporan -->
                                            <div v-if="!it.reports || it.reports.length <= 1" class="flex flex-col items-center gap-1">
                                                <!-- Badge Cuaca -->
                                                <div
                                                    v-if="it.data_pengecekan?.cuaca"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10.5px] font-bold border"
                                                    :class="getCuacaBadge(it.data_pengecekan.cuaca).color"
                                                >
                                                    <component :is="getCuacaBadge(it.data_pengecekan.cuaca).icon" class="h-3 w-3 shrink-0" />
                                                    <span>{{ it.data_pengecekan.cuaca }}</span>
                                                </div>

                                                <!-- Status Kondisi -->
                                                <span
                                                    v-if="it.kondisi === 'Tidak Aman'"
                                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-rose-100 text-rose-800 border border-rose-300 text-[10.5px] font-extrabold"
                                                >
                                                    <AlertTriangle class="h-3 w-3 shrink-0" />
                                                    <span>Tidak Aman</span>
                                                </span>
                                                <span
                                                    v-else
                                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10.5px] font-extrabold"
                                                >
                                                    <Check class="h-3 w-3 shrink-0" />
                                                    <span>Aman</span>
                                                </span>
                                            </div>

                                            <!-- Jika lebih dari 1 laporan -->
                                            <div v-else class="space-y-1.5">
                                                <div
                                                    v-for="(rep, rIdx) in it.reports"
                                                    :key="rep.id || rIdx"
                                                    class="flex flex-col items-center gap-1 p-1.5 rounded-lg bg-slate-50 border border-slate-200/80"
                                                >
                                                    <div
                                                        v-if="rep.data_pengecekan?.cuaca"
                                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9.5px] font-bold border"
                                                        :class="getCuacaBadge(rep.data_pengecekan.cuaca).color"
                                                    >
                                                        <component :is="getCuacaBadge(rep.data_pengecekan.cuaca).icon" class="h-2.5 w-2.5 shrink-0" />
                                                        <span>{{ rep.data_pengecekan.cuaca }}</span>
                                                    </div>
                                                    <span
                                                        v-if="rep.kondisi === 'Tidak Aman'"
                                                        class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9.5px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300"
                                                    >
                                                        <AlertTriangle class="h-2.5 w-2.5 shrink-0" />
                                                        <span>Tidak Aman</span>
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9.5px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300"
                                                    >
                                                        <Check class="h-2.5 w-2.5 shrink-0" />
                                                        <span>Aman</span>
                                                    </span>
                                                </div>
                                            </div>
                                        </template>
                                        <template v-else>
                                            <span class="text-slate-300 font-mono text-xs">-</span>
                                        </template>
                                    </td>

                                    <!-- Rincian Pengecekan & Uraian Kejadian -->
                                    <td class="py-3 px-3 align-top">
                                        <template v-if="it.is_reported">
                                            <!-- Jika 1 laporan -->
                                            <div v-if="!it.reports || it.reports.length <= 1" class="space-y-1.5">
                                                <div v-if="it.data_pengecekan" class="space-y-1.5">
                                                    <!-- Status 21 Area Lingkungan Kerja -->
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span
                                                            v-if="getDetailInsights(it)?.allAreasSafe"
                                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10.5px] font-bold"
                                                        >
                                                            <Check class="h-3 w-3 text-emerald-600 shrink-0" />
                                                            <span>21/21 Area Kerja Aman</span>
                                                        </span>
                                                        <span
                                                            v-else
                                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-rose-50 text-rose-800 border border-rose-300 text-[10.5px] font-bold"
                                                        >
                                                            <AlertTriangle class="h-3 w-3 text-rose-600 shrink-0" />
                                                            <span>{{ getDetailInsights(it)?.unsafeAreas.length }} Area Bermasalah: {{ getDetailInsights(it)?.unsafeAreas.join(', ') }}</span>
                                                        </span>
                                                    </div>

                                                    <!-- Aktivitas Rutin (Kedatangan Supplier / Kunjungan Tamu - BUKAN Kendala) -->
                                                    <div v-if="getDetailInsights(it)?.routineActivities?.length > 0" class="flex flex-wrap gap-1">
                                                        <span
                                                            v-for="(r, rIdx) in getDetailInsights(it)?.routineActivities"
                                                            :key="'rout-' + rIdx"
                                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200"
                                                        >
                                                            <Truck v-if="r.key === 'kedatangan_supplier' || r.label?.toLowerCase().includes('supplier')" class="h-3 w-3 text-sky-600" />
                                                            <Users v-else class="h-3 w-3 text-sky-600" />
                                                            <span>{{ r.label }}: {{ r.uraian || 'Tercatat' }}</span>
                                                        </span>
                                                    </div>

                                                    <!-- Highlights Pengecekan Umum Kendala / Perhatian Khusus -->
                                                    <div v-if="getDetailInsights(it)?.highlights.length > 0" class="flex flex-wrap gap-1">
                                                        <span
                                                            v-for="(h, hIdx) in getDetailInsights(it)?.highlights"
                                                            :key="hIdx"
                                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-300"
                                                        >
                                                            <AlertTriangle class="h-3 w-3" />
                                                            <span>{{ h.label }}: {{ h.status }} {{ h.uraian ? '(' + h.uraian + ')' : '' }}</span>
                                                        </span>
                                                    </div>

                                                    <!-- Catatan Tambahan Petugas -->
                                                    <p
                                                        v-if="getDetailInsights(it)?.catatanTambahan"
                                                        class="text-[11px] text-slate-700 bg-amber-50/70 px-2.5 py-1.5 rounded-lg border border-amber-200/80 leading-snug"
                                                    >
                                                        <strong>Catatan:</strong> {{ getDetailInsights(it)?.catatanTambahan }}
                                                    </p>

                                                    <!-- Tombol Buka Modal Checklist Lengkap (Foto tersedia di kolom Dokumentasi Foto) -->
                                                    <div>
                                                        <button
                                                            type="button"
                                                            @click="openChecklistModal(it)"
                                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[10.5px] font-bold cursor-pointer transition-colors shadow-2xs whitespace-nowrap"
                                                        >
                                                            <FileText class="h-3 w-3 shrink-0" />
                                                            <span>Rincian Checklist Form</span>
                                                        </button>
                                                    </div>
                                                </div>

                                                <!-- Tampilan Klarifikasi Terlambat -->
                                                <div
                                                    v-else-if="it.tipe_laporan === 'klarifikasi' || it.is_klarifikasi"
                                                    class="p-2.5 rounded-xl bg-orange-50/80 border border-orange-200 space-y-1 text-xs"
                                                >
                                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                                        <span class="font-black text-orange-900">
                                                            Klarifikasi Terlambat • {{ it.klarifikasi_alasan || 'Terlambat Melapor' }}
                                                        </span>
                                                        <span v-if="it.waktu_klarifikasi_label" class="text-[10px] font-mono font-bold text-orange-800 bg-white px-2 py-0.5 rounded border border-orange-200">
                                                            Dikirim: {{ it.waktu_klarifikasi_label }}
                                                        </span>
                                                    </div>
                                                    <p class="text-slate-800 leading-relaxed">{{ it.uraian_kejadian }}</p>
                                                </div>

                                                <!-- Fallback jika hanya teks uraian -->
                                                <p v-else class="text-xs text-slate-800 font-medium leading-relaxed">
                                                    {{ it.uraian_kejadian || 'Situasi aman terkendali, area steril dan terpantau normal.' }}
                                                </p>
                                            </div>

                                            <!-- Jika lebih dari 1 laporan dalam rentang waktu yang sama -->
                                            <div v-else class="space-y-2">
                                                <div
                                                    v-for="(rep, rIdx) in it.reports"
                                                    :key="rep.id || rIdx"
                                                    class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1.5"
                                                >
                                                    <div class="flex items-center justify-between gap-2 border-b border-slate-200/60 pb-1">
                                                        <span class="text-[10.5px] font-extrabold text-blue-900 flex items-center gap-1.5">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-blue-600 shrink-0"></span>
                                                            <span>Laporan #{{ rIdx + 1 }} • {{ rep.petugas_nama || 'Petugas' }} (Pukul {{ formatWaktuWita(rep.waktu_cek) }})</span>
                                                        </span>
                                                        <button
                                                            v-if="rep.data_pengecekan"
                                                            type="button"
                                                            @click="openChecklistModal(rep)"
                                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[10px] font-bold cursor-pointer transition-colors shadow-2xs shrink-0 whitespace-nowrap"
                                                        >
                                                            <FileText class="h-3 w-3 shrink-0" />
                                                            <span>Checklist</span>
                                                        </button>
                                                    </div>

                                                    <div v-if="rep.data_pengecekan" class="space-y-1">
                                                        <!-- Area Status -->
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span
                                                                v-if="getDetailInsights(rep)?.allAreasSafe"
                                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold"
                                                            >
                                                                <Check class="h-2.5 w-2.5 text-emerald-600 shrink-0" />
                                                                <span>21/21 Area Aman</span>
                                                            </span>
                                                            <span
                                                                v-else
                                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-800 border border-rose-300 text-[10px] font-bold"
                                                            >
                                                                <AlertTriangle class="h-2.5 w-2.5 text-rose-600 shrink-0" />
                                                                <span>{{ getDetailInsights(rep)?.unsafeAreas.length }} Masalah: {{ getDetailInsights(rep)?.unsafeAreas.join(', ') }}</span>
                                                            </span>
                                                        </div>

                                                        <!-- Highlights -->
                                                        <div v-if="getDetailInsights(rep)?.highlights.length > 0" class="flex flex-wrap gap-1">
                                                            <span
                                                                v-for="(h, hIdx) in getDetailInsights(rep)?.highlights"
                                                                :key="hIdx"
                                                                class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200"
                                                            >
                                                                ⚠️ {{ h.label }}: {{ h.status }} {{ h.uraian ? '(' + h.uraian + ')' : '' }}
                                                            </span>
                                                        </div>

                                                        <!-- Catatan -->
                                                        <p
                                                            v-if="getDetailInsights(rep)?.catatanTambahan"
                                                            class="text-[10.5px] text-slate-700 bg-amber-50/70 px-2 py-1 rounded-lg border border-amber-200/80 leading-snug"
                                                        >
                                                            <strong>Catatan:</strong> {{ getDetailInsights(rep)?.catatanTambahan }}
                                                        </p>
                                                    </div>
                                                    <div v-else class="text-xs text-slate-700">
                                                        {{ rep.uraian_kejadian || 'Situasi aman terkendali, area steril dan terpantau normal.' }}
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        <!-- Jika Jam Ini Belum Dilaporkan Petugas -->
                                        <template v-else>
                                            <span class="text-slate-400 italic text-xs flex items-center gap-1.5">
                                                <Clock class="h-3.5 w-3.5 shrink-0 opacity-50" />
                                                <span>Belum ada laporan dari formulir mandiri keamanan untuk rentang waktu ini.</span>
                                            </span>
                                        </template>
                                    </td>

                                    <!-- Dokumentasi Foto Langsung per Jam -->
                                    <td class="py-3 px-3 text-center align-top">
                                        <template v-if="it.is_reported">
                                            <div v-if="!it.reports || it.reports.length <= 1" class="flex justify-center">
                                                <button
                                                    v-if="it.foto_url"
                                                    type="button"
                                                    @click="openFotoLightbox(it.foto_url, `Dokumentasi Foto • ${it.jam} (${it.petugas_nama || 'Petugas'})`)"
                                                    class="group relative w-28 h-20 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 hover:ring-2 hover:ring-emerald-400 transition-all cursor-pointer shadow-2xs"
                                                    title="Klik untuk memperbesar foto"
                                                >
                                                    <div
                                                        v-if="isMediaPending(it.foto_url)"
                                                        class="absolute inset-0 bg-slate-200"
                                                    ></div>
                                                    <img
                                                        :ref="(el) => syncCachedMediaEl(el, it.foto_url)"
                                                        :src="it.foto_url"
                                                        :alt="`Foto ${it.jam}`"
                                                        width="112"
                                                        height="80"
                                                        class="w-full h-full object-cover"
                                                        @load="markMediaLoaded(it.foto_url)"
                                                        @error="markMediaError(it.foto_url)"
                                                    />
                                                    <span class="absolute bottom-1 right-1 inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-slate-950/75 text-white text-[9px] font-bold">
                                                        <Camera class="h-2.5 w-2.5 text-emerald-400" aria-hidden="true" />
                                                        <span>Lihat</span>
                                                    </span>
                                                </button>
                                                <span v-else class="text-xs text-slate-600 italic">Tanpa foto</span>
                                            </div>

                                            <div v-else class="flex flex-col items-center gap-1.5">
                                                <template v-for="(rep, rIdx) in it.reports" :key="'tbl-foto-' + (rep.id || rIdx)">
                                                    <button
                                                        v-if="rep.foto_url"
                                                        type="button"
                                                        @click="openFotoLightbox(rep.foto_url, `Dokumentasi Foto • ${rep.petugas_nama || 'Petugas'} (${formatWaktuWita(rep.waktu_cek)})`)"
                                                        class="group relative w-28 h-16 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 hover:ring-2 hover:ring-emerald-400 transition-colors cursor-pointer shadow-2xs"
                                                        :title="`Laporan #${rIdx + 1} (${rep.petugas_nama || 'Petugas'})`"
                                                    >
                                                        <img
                                                            :src="rep.foto_url"
                                                            :alt="`Foto #${rIdx + 1}`"
                                                            width="112"
                                                            height="64"
                                                            class="w-full h-full object-cover"
                                                        />
                                                        <span class="absolute top-1 left-1 px-1 py-0.5 rounded bg-slate-950/75 text-white text-[9px] font-bold">
                                                            #{{ rIdx + 1 }}
                                                        </span>
                                                    </button>
                                                </template>
                                                <span
                                                    v-if="!it.reports.some((r) => r.foto_url)"
                                                    class="text-[10px] text-slate-400 italic"
                                                >
                                                    Tanpa foto
                                                </span>
                                            </div>
                                        </template>
                                        <span v-else class="text-slate-300">-</span>
                                    </td>

                                    <!-- Titik Koordinat Lokasi -->
                                    <td class="py-3 px-3 text-center align-top">
                                        <template v-if="it.is_reported">
                                            <!-- Jika 1 laporan -->
                                            <div v-if="!it.reports || it.reports.length <= 1">
                                                <template v-if="it.latitude && it.longitude">
                                                    <div class="flex flex-col items-center gap-1">
                                                        <span class="text-[11px] font-bold text-slate-900 truncate max-w-[170px]" :title="it.lokasi_nama">
                                                            {{ it.lokasi_nama || 'Pos Penjagaan SPPG' }}
                                                        </span>
                                                        <div class="font-mono text-[10px] text-slate-700 bg-slate-100 px-2 py-0.5 rounded border border-slate-200 font-bold truncate max-w-[150px]">
                                                            📍 {{ Number(it.latitude).toFixed(5) }}, {{ Number(it.longitude).toFixed(5) }}
                                                        </div>
                                                        <button
                                                            type="button"
                                                            @click="openMapModal(it, `Koordinat Tugas Jaga Jam ${it.jam}`, 'row')"
                                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10.5px] font-bold bg-slate-900 hover:bg-slate-800 text-white shadow-2xs transition-colors cursor-pointer mt-0.5 whitespace-nowrap"
                                                            title="Buka titik koordinat pada Peta Google"
                                                        >
                                                            <Map class="h-3 w-3 text-emerald-400 shrink-0" />
                                                            <span>Lihat Peta</span>
                                                        </button>
                                                    </div>
                                                </template>
                                                <template v-else>
                                                    <span class="text-[10px] text-slate-400 italic">Belum ada lokasi</span>
                                                </template>
                                            </div>

                                            <!-- Jika lebih dari 1 laporan -->
                                            <div v-else class="space-y-1.5">
                                                <div
                                                    v-for="(rep, rIdx) in it.reports"
                                                    :key="rep.id || rIdx"
                                                    class="flex flex-col items-center gap-1 p-1.5 rounded-lg bg-slate-50 border border-slate-200/80"
                                                >
                                                    <span class="text-[10px] font-extrabold text-slate-800 truncate max-w-[150px]" :title="rep.lokasi_nama">
                                                        #{{ rIdx + 1 }}. {{ rep.lokasi_nama || 'Pos Penjagaan' }}
                                                    </span>
                                                    <button
                                                        v-if="rep.latitude && rep.longitude"
                                                        type="button"
                                                        @click="openMapModal(rep, `Koordinat Laporan #${rIdx + 1} (${rep.jam})`, 'row')"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-[9.5px] font-bold cursor-pointer transition-colors shadow-2xs"
                                                    >
                                                        <MapPin class="h-2.5 w-2.5 text-rose-500 shrink-0" />
                                                        <span>Peta ({{ Number(rep.latitude).toFixed(4) }}, {{ Number(rep.longitude).toFixed(4) }})</span>
                                                    </button>
                                                    <span v-else class="text-[9.5px] text-slate-400 italic">Tanpa GPS</span>
                                                </div>
                                            </div>
                                        </template>
                                        <template v-else>
                                            <span class="text-slate-300 italic text-[11px]">-</span>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination & Footer Tabel Log -->
                    <SimplePagination
                        :current-page="pageJurnal"
                        :total-items="paginatedJurnal.total"
                        :per-page="REPORT_PER_PAGE"
                        item-label="jam pengecekan"
                        @update:current-page="pageJurnal = $event"
                    />
                    <div class="p-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span>Siklus: <strong>24 Baris Mutlak</strong></span>
                            <span>•</span>
                            <span class="text-emerald-700 font-bold">✓ {{ totalReportedCount }} Jam Telah Dilaporkan ({{ reportedPercent }}%)</span>
                            <span>•</span>
                            <span class="text-emerald-700 font-bold">{{ totalAmanCount }} Jam Aman</span>
                            <span v-if="totalTidakAmanCount > 0" class="text-rose-700 font-bold">• ⚠️ {{ totalTidakAmanCount }} Insiden</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 2: LOG LAPORAN SERAH TERIMA JAGA KEAMANAN               -->
            <!-- ============================================================ -->
            <div v-show="activeTab === 'serah_terima'" class="space-y-4">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                    <div class="p-4 bg-indigo-50/60 border-b border-indigo-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <ArrowRightLeft class="h-4 w-4 text-indigo-600" />
                                <span>Laporan &amp; Log Serah Terima Jaga Keamanan</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Catatan serah terima tugas penjagaan (Masuk Jaga &amp; Lepas Jaga), kelengkapan inventaris, dan titik posisi petugas.
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-white text-indigo-700 border border-indigo-200 shadow-2xs self-start sm:self-auto">
                            Total: {{ serahTerimasHariIni.length }} Laporan Hari Ini
                        </span>
                    </div>

                    <!-- Mobile Card View Serah Terima -->
                    <div class="md:hidden divide-y divide-slate-200">
                        <div
                            v-for="(st, idx) in paginatedSerahTerima.items"
                            :key="'mob-st-' + (st.id || idx)"
                            class="p-3.5 space-y-2.5"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">{{ st.petugas_nama || st.petugas?.nama || 'Petugas Keamanan' }}</div>
                                    <div class="text-[10.5px] text-slate-500 font-mono mt-0.5">{{ st.waktu }} WITA</div>
                                </div>
                                <span
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold shrink-0"
                                    :class="st.jenis === 'Masuk Jaga' ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : 'bg-slate-200 text-slate-800 border border-slate-300'"
                                >
                                    {{ st.jenis }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-700 bg-slate-50 p-2 rounded-lg border border-slate-200/80">
                                {{ st.catatan || 'Tidak ada catatan tambahan.' }}
                            </p>
                            <div class="text-[11px] text-slate-600 flex items-center gap-1.5 flex-wrap">
                                <MapPin class="h-3 w-3 text-emerald-600 shrink-0" />
                                <span>{{ st.lokasi_nama || 'Pos Penjagaan SPPG' }}</span>
                                <a
                                    v-if="st.latitude && st.longitude"
                                    :href="`https://www.google.com/maps?q=${st.latitude},${st.longitude}`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-indigo-600 font-mono text-[10px] underline"
                                >
                                    ({{ st.latitude }}, {{ st.longitude }})
                                </a>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                <button
                                    v-if="st.foto_url"
                                    type="button"
                                    @click="openFotoLightbox(st.foto_url, `Foto Serah Terima (${st.jenis}) • ${st.petugas_nama || 'Petugas'}`)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 cursor-pointer"
                                >
                                    <Camera class="h-3 w-3" />
                                    <span>Foto</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openEditSerahTerima(st)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 border border-amber-200 cursor-pointer"
                                >
                                    <Edit3 class="h-3 w-3" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    @click="deleteSerahTerima(st.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 cursor-pointer"
                                >
                                    <Trash2 class="h-3 w-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                        <div v-if="serahTerimasHariIni.length === 0" class="py-10 px-4 text-center text-xs text-slate-400 italic">
                            Belum ada catatan laporan serah terima jaga untuk tanggal ini.
                        </div>
                    </div>

                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse min-w-[700px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10.5px]">
                                    <th class="py-2.5 px-3 w-12 text-center">No</th>
                                    <th class="py-2.5 px-3 w-36">Waktu (WITA)</th>
                                    <th class="py-2.5 px-3 w-36">Jenis Serah Terima</th>
                                    <th class="py-2.5 px-3 min-w-[160px]">Nama Petugas</th>
                                    <th class="py-2.5 px-3 min-w-[200px]">Catatan / Keterangan</th>
                                    <th class="py-2.5 px-3 min-w-[160px]">Lokasi &amp; Koordinat</th>
                                    <th class="py-2.5 px-3 w-48 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-800">
                                <tr
                                    v-for="(st, idx) in paginatedSerahTerima.items"
                                    :key="st.id || idx"
                                    class="hover:bg-slate-50/80 transition-colors"
                                >
                                    <td class="py-3 px-3 text-center font-bold text-slate-500">
                                        {{ paginatedSerahTerima.offset + idx + 1 }}
                                    </td>
                                    <td class="py-3 px-3 font-mono font-bold text-slate-900">
                                        {{ st.waktu }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <span
                                            class="inline-block px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold"
                                            :class="st.jenis === 'Masuk Jaga' ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : 'bg-slate-200 text-slate-800 border border-slate-300'"
                                        >
                                            {{ st.jenis }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3">
                                        <span class="font-bold text-slate-900 block">
                                            {{ st.petugas_nama || st.petugas?.nama || 'Petugas Keamanan' }}
                                        </span>
                                        <span class="text-[10px] text-blue-700 font-semibold">
                                            {{ st.petugas?.jabatan || 'Petugas Keamanan' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-slate-700 leading-relaxed">
                                        {{ st.catatan || '-' }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="font-medium text-slate-800">{{ st.lokasi_nama || 'Pos Penjagaan SPPG' }}</div>
                                        <div v-if="st.latitude && st.longitude" class="text-[10px] text-slate-400 font-mono mt-0.5 flex items-center gap-1">
                                            <MapPin class="h-3 w-3 text-emerald-600" />
                                            <a
                                                :href="`https://www.google.com/maps?q=${st.latitude},${st.longitude}`"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-indigo-600 hover:underline"
                                            >
                                                {{ st.latitude }}, {{ st.longitude }}
                                            </a>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <div class="inline-flex items-center justify-center gap-1.5 flex-nowrap">
                                            <button
                                                v-if="st.foto_url"
                                                type="button"
                                                @click="openFotoLightbox(st.foto_url, `Foto Serah Terima (${st.jenis}) • ${st.petugas_nama || 'Petugas'}`)"
                                                class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 cursor-pointer transition-colors whitespace-nowrap"
                                                title="Lihat Foto Serah Terima"
                                            >
                                                <Camera class="h-3 w-3 shrink-0" />
                                                <span>Foto</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openEditSerahTerima(st)"
                                                class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 cursor-pointer transition-colors whitespace-nowrap"
                                                title="Edit Laporan Serah Terima Ini"
                                            >
                                                <Edit3 class="h-3 w-3 shrink-0" />
                                                <span>Edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="deleteSerahTerima(st.id)"
                                                class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer transition-colors whitespace-nowrap"
                                                title="Hapus Laporan Serah Terima Ini"
                                            >
                                                <Trash2 class="h-3 w-3 shrink-0" />
                                                <span>Hapus</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="serahTerimasHariIni.length === 0">
                                    <td colspan="7" class="py-10 text-center text-slate-400 italic">
                                        Belum ada catatan laporan serah terima jaga untuk tanggal ini. Petugas dapat mengirimkan serah terima dari formulir mandiri di HP.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <SimplePagination
                        :current-page="pageSerahTerima"
                        :total-items="paginatedSerahTerima.total"
                        :per-page="REPORT_PER_PAGE"
                        item-label="laporan serah terima"
                        @update:current-page="pageSerahTerima = $event"
                    />
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 3: LOG IZIN KELUAR PENJAGAAN & DINAS LUAR                -->
            <!-- ============================================================ -->
            <div v-show="activeTab === 'izin'" class="space-y-4">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                    <div class="p-4 bg-amber-50/60 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <LogOut class="h-4 w-4 text-amber-600" />
                                <span>Jurnal Mutasi Izin Keluar Penjagaan &amp; Pelaporan Petugas</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Mencatat alur fase pengajuan izin, waktu keluar, lokasi tujuan, waktu kembali, dan perhitungan waktu durasi keluar.
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="openCreateIzinModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-xs transition-colors cursor-pointer self-start sm:self-auto"
                        >
                            <LogOut class="h-3.5 w-3.5" />
                            <span>+ Catat Izin Keluar Penjagaan</span>
                        </button>
                    </div>

                    <!-- Mobile Card View Izin Keluar -->
                    <div class="md:hidden divide-y divide-slate-200">
                        <div
                            v-for="(iz, izIdx) in paginatedKeluarJaga.items"
                            :key="'mob-iz-' + iz.id"
                            class="p-3.5 space-y-2.5"
                            :class="iz.status === 'Sedang Keluar' ? 'bg-amber-50/40' : 'bg-white'"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">{{ paginatedKeluarJaga.offset + izIdx + 1 }}. {{ iz.petugas_nama }}</div>
                                    <div class="text-[10.5px] text-slate-500 mt-0.5">Keluar: <span class="font-mono font-bold text-amber-800">{{ iz.waktu_keluar }}</span></div>
                                </div>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                    :class="iz.status === 'Sudah Kembali' ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : 'bg-amber-100 text-amber-800 border border-amber-300'"
                                >
                                    {{ iz.status }}
                                </span>
                            </div>
                            <div class="text-xs bg-slate-50 p-2.5 rounded-xl border border-slate-200 space-y-1">
                                <div><span class="text-slate-500">Tujuan:</span> <strong class="text-slate-900">{{ iz.lokasi_tujuan }}</strong></div>
                                <div class="text-slate-600 italic">{{ iz.keperluan }}</div>
                                <div v-if="iz.status === 'Sudah Kembali'" class="text-emerald-700 font-semibold pt-0.5">
                                    Kembali {{ iz.waktu_kembali }} • {{ calculateIzinDurations(iz).durasiKeluarText }}
                                </div>
                            </div>
                            <p v-if="iz.laporan_kegiatan" class="text-[11px] text-slate-700 bg-white p-2 rounded-lg border border-slate-200">
                                {{ iz.laporan_kegiatan }}
                            </p>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="openIzinRouteMap(iz)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-blue-700 bg-blue-50 border border-blue-200 cursor-pointer"
                                >
                                    <Map class="h-3 w-3" />
                                    <span>Rute Peta</span>
                                </button>
                                <button
                                    v-if="iz.foto_keluar_url"
                                    type="button"
                                    @click="openFotoLightbox(iz.foto_keluar_url, `Foto Keluar Jaga • ${iz.petugas_nama}`)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-amber-800 bg-amber-50 border border-amber-200 cursor-pointer"
                                >
                                    <Camera class="h-3 w-3" />
                                    <span>Foto Keluar</span>
                                </button>
                                <button
                                    v-if="iz.foto_kembali_url"
                                    type="button"
                                    @click="openFotoLightbox(iz.foto_kembali_url, `Foto Kembali Jaga • ${iz.petugas_nama}`)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 cursor-pointer"
                                >
                                    <Camera class="h-3 w-3" />
                                    <span>Foto Kembali</span>
                                </button>
                                <button
                                    v-if="iz.status === 'Sedang Keluar'"
                                    type="button"
                                    @click="openKembaliIzinModal(iz)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white bg-emerald-600 cursor-pointer"
                                >
                                    <LogIn class="h-3 w-3" />
                                    <span>Konfirmasi Kembali</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openEditIzinModal(iz)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 border border-amber-200 cursor-pointer"
                                >
                                    <Edit3 class="h-3 w-3" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    @click="deleteIzin(iz.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 cursor-pointer"
                                >
                                    <Trash2 class="h-3 w-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                        <div v-if="keluarJagasHariIni.length === 0" class="py-10 px-4 text-center text-xs text-slate-400 italic">
                            Belum ada catatan izin keluar penjagaan untuk tanggal ini.
                        </div>
                    </div>

                    <!-- Tabel Daftar Izin Keluar -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse min-w-[1050px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10.5px]">
                                    <th class="py-2.5 px-3 w-10 text-center">No</th>
                                    <th class="py-2.5 px-3 w-36">Petugas Jaga</th>
                                    <th class="py-2.5 px-3 w-52">Fase 1: Waktu &amp; Pos Izin</th>
                                    <th class="py-2.5 px-3 w-52">Fase 2: Keluar Penjagaan</th>
                                    <th class="py-2.5 px-3 min-w-[200px]">Fase 3: Tempat Izin &amp; Keperluan</th>
                                    <th class="py-2.5 px-3 w-52">Fase 4: Waktu Kembali</th>
                                    <th class="py-2.5 px-3 w-40 text-center">Hitungan Waktu</th>
                                    <th class="py-2.5 px-3 min-w-[200px]">Pelaporan Kegiatan Petugas</th>
                                    <th class="py-2.5 px-3 w-44 text-center">Peta &amp; Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-800">
                                <tr
                                    v-for="(iz, izIdx) in paginatedKeluarJaga.items"
                                    :key="iz.id"
                                    :class="iz.status === 'Sedang Keluar' ? 'bg-amber-50/40 hover:bg-amber-50/70' : 'hover:bg-slate-50/80'"
                                    class="transition-colors"
                                >
                                    <!-- No -->
                                    <td class="py-3 px-3 text-center font-bold text-slate-500">
                                        {{ paginatedKeluarJaga.offset + izIdx + 1 }}
                                    </td>

                                    <!-- Petugas Jaga -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-slate-900">{{ iz.petugas_nama }}</div>
                                        <span class="text-[10px] text-blue-700 font-semibold">Divisi Keamanan</span>
                                    </td>

                                    <!-- Fase 1: Waktu & Pos Pengajuan Izin -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-blue-900 font-mono">{{ iz.waktu_izin || iz.waktu_keluar }}</div>
                                        <div class="text-[11px] text-slate-600 mt-0.5">{{ iz.lokasi_izin || iz.lokasi_awal || 'Pos Penjagaan' }}</div>
                                        <div v-if="iz.lat_izin && iz.lng_izin" class="flex items-center gap-1 font-mono text-[9px] text-blue-700 mt-1">
                                            <MapPin class="h-3 w-3 shrink-0" />
                                            <span>{{ Number(iz.lat_izin).toFixed(5) }}, {{ Number(iz.lng_izin).toFixed(5) }}</span>
                                        </div>
                                    </td>

                                    <!-- Fase 2: Waktu & Pos Keluar -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-amber-900 font-mono">{{ iz.waktu_keluar }}</div>
                                        <div class="text-[11px] text-slate-600 mt-0.5">{{ iz.lokasi_awal || 'Pos Penjagaan' }}</div>
                                        <div v-if="iz.lat_awal && iz.lng_awal" class="flex items-center gap-1 font-mono text-[9px] text-amber-700 mt-1">
                                            <MapPin class="h-3 w-3 shrink-0" />
                                            <span>{{ Number(iz.lat_awal).toFixed(5) }}, {{ Number(iz.lng_awal).toFixed(5) }}</span>
                                        </div>
                                    </td>

                                    <!-- Fase 3: Tempat Izin & Keperluan -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-slate-900">{{ iz.lokasi_tujuan }}</div>
                                        <div class="text-slate-600 text-[11px] mt-0.5 italic">{{ iz.keperluan }}</div>
                                        <div v-if="iz.lat_tujuan && iz.lng_tujuan" class="flex items-center gap-1 font-mono text-[9px] text-rose-600 mt-1">
                                            <MapPin class="h-3 w-3 shrink-0" />
                                            <span>Tujuan: {{ Number(iz.lat_tujuan).toFixed(5) }}, {{ Number(iz.lng_tujuan).toFixed(5) }}</span>
                                        </div>
                                    </td>

                                    <!-- Fase 4: Waktu Kembali -->
                                    <td class="py-3 px-3">
                                        <template v-if="iz.status === 'Sudah Kembali'">
                                            <div class="font-bold text-emerald-800 font-mono">{{ iz.waktu_kembali }}</div>
                                            <div class="text-[11px] text-slate-600 mt-0.5">{{ iz.lokasi_kembali || 'Pos Penjagaan' }}</div>
                                            <div v-if="iz.lat_kembali && iz.lng_kembali" class="flex items-center gap-1 font-mono text-[9px] text-emerald-700 mt-1">
                                                <MapPin class="h-3 w-3 shrink-0" />
                                                <span>{{ Number(iz.lat_kembali).toFixed(5) }}, {{ Number(iz.lng_kembali).toFixed(5) }}</span>
                                            </div>
                                        </template>
                                        <div v-else class="text-amber-700 font-bold text-[11px] flex items-center gap-1">
                                            <Clock class="h-3.5 w-3.5 animate-spin" />
                                            <span>Sedang di Luar</span>
                                        </div>
                                    </td>

                                    <!-- Perhitungan Waktu -->
                                    <td class="py-3 px-3 text-center">
                                        <template v-if="iz.status === 'Sudah Kembali'">
                                            <div class="inline-block p-1.5 bg-emerald-50 rounded-xl border border-emerald-200">
                                                <span class="block text-[10px] text-emerald-700 font-semibold">Durasi Keluar:</span>
                                                <span class="font-extrabold text-xs text-emerald-950">
                                                    {{ calculateIzinDurations(iz).durasiKeluarText }}
                                                </span>
                                            </div>
                                        </template>
                                        <div v-else class="inline-block px-2 py-1 bg-amber-50 rounded-lg border border-amber-200 text-amber-800 text-[10.5px] font-bold">
                                            Sedang Bertugas
                                        </div>
                                    </td>

                                    <!-- Pelaporan Kegiatan Petugas -->
                                    <td class="py-3 px-3">
                                        <div v-if="iz.laporan_kegiatan" class="text-slate-800 whitespace-pre-line text-xs font-medium bg-slate-50 p-2 rounded-lg border border-slate-200">
                                            {{ iz.laporan_kegiatan }}
                                        </div>
                                        <div v-else class="text-slate-400 italic text-[11px]">
                                            Menunggu kepulangan petugas untuk pelaporan.
                                        </div>
                                    </td>

                                    <!-- Peta & Aksi -->
                                    <td class="py-3 px-3 text-center">
                                        <div class="flex flex-col items-center gap-1.5">
                                            <!-- Tombol Lihat Titik & Rute (Style Google) -->
                                            <button
                                                type="button"
                                                @click="openIzinRouteMap(iz)"
                                                class="w-full px-2.5 py-1.5 rounded-lg text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 shadow-2xs transition-colors cursor-pointer flex items-center justify-center gap-1"
                                                title="Lihat seluruh titik point lokasi fase izin hingga kembali di peta style Google"
                                            >
                                                <Map class="h-3.5 w-3.5" />
                                                <span>Lihat Titik &amp; Rute</span>
                                            </button>

                                            <div v-if="iz.foto_keluar_url || iz.foto_diluar_url || iz.foto_kembali_url" class="flex flex-wrap gap-1 w-full justify-center">
                                                <button
                                                    v-if="iz.foto_keluar_url"
                                                    type="button"
                                                    @click="openFotoLightbox(iz.foto_keluar_url, `Foto Keluar Jaga • ${iz.petugas_nama}`)"
                                                    class="px-2 py-1 rounded-md text-[10px] font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 cursor-pointer inline-flex items-center gap-1"
                                                >
                                                    <Camera class="h-3 w-3" />
                                                    <span>Keluar</span>
                                                </button>
                                                <button
                                                    v-if="iz.foto_diluar_url && iz.foto_diluar_url !== iz.foto_keluar_url"
                                                    type="button"
                                                    @click="openFotoLightbox(iz.foto_diluar_url, `Foto di Luar Pos • ${iz.petugas_nama}`)"
                                                    class="px-2 py-1 rounded-md text-[10px] font-bold text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 cursor-pointer inline-flex items-center gap-1"
                                                >
                                                    <Camera class="h-3 w-3" />
                                                    <span>Luar</span>
                                                </button>
                                                <button
                                                    v-if="iz.foto_kembali_url"
                                                    type="button"
                                                    @click="openFotoLightbox(iz.foto_kembali_url, `Foto Kembali Jaga • ${iz.petugas_nama}`)"
                                                    class="px-2 py-1 rounded-md text-[10px] font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 cursor-pointer inline-flex items-center gap-1"
                                                >
                                                    <Camera class="h-3 w-3" />
                                                    <span>Kembali</span>
                                                </button>
                                            </div>

                                            <!-- Tombol Konfirmasi Kembali jika status masih Sedang Keluar -->
                                            <button
                                                v-if="iz.status === 'Sedang Keluar'"
                                                type="button"
                                                @click="openKembaliIzinModal(iz)"
                                                class="w-full px-2.5 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-2xs transition-colors cursor-pointer flex items-center justify-center gap-1 whitespace-nowrap"
                                                title="Petugas telah kembali, klik untuk mencatat kepulangan dan pelaporan"
                                            >
                                                <LogIn class="h-3 w-3 shrink-0" />
                                                <span>Konfirmasi Kembali</span>
                                            </button>

                                            <!-- Tombol Aksi Edit & Hapus -->
                                            <div class="flex items-center justify-center gap-1.5 w-full mt-1">
                                                <button
                                                    type="button"
                                                    @click="openEditIzinModal(iz)"
                                                    class="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 cursor-pointer transition-colors"
                                                    title="Edit data izin ini"
                                                >
                                                    <Edit3 class="h-3 w-3" />
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="deleteIzin(iz.id)"
                                                    class="inline-flex items-center justify-center gap-1 px-2 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer transition-colors"
                                                    title="Hapus data izin ini"
                                                >
                                                    <Trash2 class="h-3 w-3" />
                                                    <span>Hapus</span>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="keluarJagasHariIni.length === 0">
                                    <td colspan="9" class="py-10 text-center text-slate-400 italic">
                                        Belum ada catatan izin keluar penjagaan untuk tanggal ini. Klik <strong>"+ Catat Izin Keluar Penjagaan"</strong> untuk menambahkan.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <SimplePagination
                        :current-page="pageIzin"
                        :total-items="paginatedKeluarJaga.total"
                        :per-page="REPORT_PER_PAGE"
                        item-label="izin keluar jaga"
                        @update:current-page="pageIzin = $event"
                    />
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 4: LOG LAPORAN KEMBALI JAGA & PENGECEKAN TERAKHIR        -->
            <!-- ============================================================ -->
            <div v-show="activeTab === 'kembali_jaga'" class="space-y-4">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                    <div class="p-4 bg-emerald-50/60 border-b border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <LogIn class="h-4 w-4 text-emerald-600" />
                                <span>Jurnal Laporan Kembali Jaga &amp; Pengecekan Terakhir Petugas</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Mencatat laporan petugas saat kembali ke pos penjagaan atau checkpoint patroli terakhir beserta titik koordinat GPS dan jarak ke SPPG.
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-white text-emerald-700 border border-emerald-200 shadow-2xs self-start sm:self-auto">
                            Total: {{ kembaliJagasHariIni.length }} Laporan Kembali
                        </span>
                    </div>

                    <!-- Mobile Card View Kembali Jaga -->
                    <div class="md:hidden divide-y divide-slate-200">
                        <div
                            v-for="(kj, kjIdx) in paginatedKembaliJaga.items"
                            :key="'mob-kj-' + (kj.id || kjIdx)"
                            class="p-3.5 space-y-2.5"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">{{ paginatedKembaliJaga.offset + kjIdx + 1 }}. {{ kj.petugas_nama }}</div>
                                    <div class="text-[10.5px] text-emerald-800 font-mono font-bold mt-0.5">
                                        {{ kj.waktu_kembali || '-' }} ({{ kj.tanggal_kembali || filterTanggal }})
                                    </div>
                                </div>
                                <span v-if="kj.durasi_keluar_menit" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ kj.durasi_keluar_menit }} mnt
                                </span>
                            </div>
                            <div class="text-xs text-slate-700">
                                <strong>Posisi:</strong> {{ kj.lokasi_kembali || kj.lokasi_awal || 'Pos Penjagaan' }}
                            </div>
                            <p v-if="kj.laporan_kegiatan" class="text-[11px] text-slate-700 bg-slate-50 p-2 rounded-lg border border-slate-200">
                                {{ kj.laporan_kegiatan }}
                            </p>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-if="kj.foto_kembali_url"
                                    type="button"
                                    @click="openFotoLightbox(kj.foto_kembali_url, `Foto Kembali Jaga • ${kj.petugas_nama}`)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-sky-700 bg-sky-50 border border-sky-200 cursor-pointer whitespace-nowrap"
                                >
                                    <Camera class="h-3 w-3 shrink-0" />
                                    <span>Foto</span>
                                </button>
                                <button
                                    v-if="kj.lat_kembali && kj.lng_kembali"
                                    type="button"
                                    @click="openMapModal({ latitude: kj.lat_kembali, longitude: kj.lng_kembali, lokasi_nama: kj.lokasi_kembali, petugas_nama: kj.petugas_nama, jam: kj.waktu_kembali, isRoute: false }, `Titik Lokasi Kembali: ${kj.petugas_nama}`)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 cursor-pointer whitespace-nowrap"
                                >
                                    <MapPin class="h-3 w-3 shrink-0" />
                                    <span>Peta</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openEditIzinModal(kj)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 cursor-pointer"
                                >
                                    <Edit3 class="h-3 w-3" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    @click="deleteIzin(kj.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 cursor-pointer"
                                >
                                    <Trash2 class="h-3 w-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                        <div v-if="kembaliJagasHariIni.length === 0" class="py-10 px-4 text-center text-xs text-slate-400 italic">
                            Belum ada catatan laporan kembali jaga untuk tanggal ini.
                        </div>
                    </div>

                    <!-- Tabel Daftar Kembali Jaga -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse min-w-[950px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10.5px]">
                                    <th class="py-2.5 px-3 w-10 text-center">No</th>
                                    <th class="py-2.5 px-3 w-44">Nama Petugas Jaga</th>
                                    <th class="py-2.5 px-3 w-36">Waktu Kembali</th>
                                    <th class="py-2.5 px-3 min-w-[200px]">Tempat Posisi Pengecekan Terakhir</th>
                                    <th class="py-2.5 px-3 w-64">Titik Koordinat GPS &amp; Jarak SPPG</th>
                                    <th class="py-2.5 px-3 min-w-[180px]">Keterangan / Laporan</th>
                                    <th class="py-2.5 px-3 w-48 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-800">
                                <tr
                                    v-for="(kj, kjIdx) in paginatedKembaliJaga.items"
                                    :key="kj.id || kjIdx"
                                    class="hover:bg-slate-50/80 transition-colors"
                                >
                                    <!-- No -->
                                    <td class="py-3 px-3 text-center font-bold text-slate-500">
                                        {{ paginatedKembaliJaga.offset + kjIdx + 1 }}
                                    </td>

                                    <!-- Petugas Jaga -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-slate-900">{{ kj.petugas_nama }}</div>
                                        <span class="text-[10px] text-blue-700 font-semibold">Divisi Keamanan</span>
                                    </td>

                                    <!-- Waktu Kembali -->
                                    <td class="py-3 px-3">
                                        <div class="font-mono font-bold text-emerald-900">{{ kj.waktu_kembali || '-' }}</div>
                                        <div class="text-[10.5px] text-slate-500">{{ kj.tanggal_kembali || filterTanggal }}</div>
                                    </td>

                                    <!-- Tempat Posisi Pengecekan Terakhir -->
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-slate-900">{{ kj.lokasi_kembali || kj.lokasi_awal || 'Pos Penjagaan' }}</div>
                                        <div v-if="kj.durasi_keluar_menit" class="text-[10.5px] text-emerald-700 font-semibold mt-0.5">
                                            Durasi: {{ kj.durasi_keluar_menit }} menit
                                        </div>
                                    </td>

                                    <!-- Titik Koordinat GPS & Jarak SPPG -->
                                    <td class="py-3 px-3">
                                        <div v-if="kj.lat_kembali && kj.lng_kembali" class="space-y-1">
                                            <div class="flex items-center gap-1 font-mono text-[10.5px] text-emerald-800 font-bold">
                                                <MapPin class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                                <span>{{ Number(kj.lat_kembali).toFixed(5) }}, {{ Number(kj.lng_kembali).toFixed(5) }}</span>
                                            </div>
                                            <div
                                                v-if="getDistanceFromSppg(kj.lat_kembali, kj.lng_kembali)"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-semibold"
                                            >
                                                <Navigation class="h-2.5 w-2.5 text-emerald-600" />
                                                <span>Jarak ke SPPG: {{ getDistanceFromSppg(kj.lat_kembali, kj.lng_kembali) }}</span>
                                            </div>
                                        </div>
                                        <span v-else class="text-slate-400 italic text-[11px]">- Tidak ada GPS -</span>
                                    </td>

                                    <!-- Keterangan / Laporan -->
                                    <td class="py-3 px-3">
                                        <div v-if="kj.laporan_kegiatan" class="text-slate-800 text-xs font-medium bg-slate-50 p-2 rounded-lg border border-slate-200">
                                            {{ kj.laporan_kegiatan }}
                                        </div>
                                        <div v-else class="text-slate-400 italic text-[11px]">
                                            Tidak ada catatan tambahan.
                                        </div>
                                    </td>

                                    <!-- Aksi -->
                                    <td class="py-3 px-3 text-center">
                                        <div class="inline-flex items-center justify-center gap-1.5 flex-wrap">
                                            <button
                                                v-if="kj.foto_kembali_url"
                                                type="button"
                                                @click="openFotoLightbox(kj.foto_kembali_url, `Foto Kembali Jaga • ${kj.petugas_nama}`)"
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Lihat Foto Kembali Jaga"
                                            >
                                                <Camera class="h-3 w-3 shrink-0" />
                                                <span>Foto</span>
                                            </button>
                                            <button
                                                v-if="kj.lat_kembali && kj.lng_kembali"
                                                type="button"
                                                @click="openMapModal({
                                                    latitude: kj.lat_kembali,
                                                    longitude: kj.lng_kembali,
                                                    lokasi_nama: kj.lokasi_kembali,
                                                    petugas_nama: kj.petugas_nama,
                                                    jam: kj.waktu_kembali,
                                                    isRoute: false
                                                }, `Titik Lokasi Kembali: ${kj.petugas_nama} (${kj.lokasi_kembali})`)"
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Lihat Titik Pengecekan Terakhir di Peta"
                                            >
                                                <MapPin class="h-3 w-3 text-emerald-600 shrink-0" />
                                                <span>Peta</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openEditIzinModal(kj)"
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Edit Data Kembali Jaga Ini"
                                            >
                                                <Edit3 class="h-3 w-3 shrink-0" />
                                                <span>Edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="deleteIzin(kj.id)"
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Hapus Data Ini"
                                            >
                                                <Trash2 class="h-3 w-3 shrink-0" />
                                                <span>Hapus</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="kembaliJagasHariIni.length === 0">
                                    <td colspan="7" class="py-10 text-center text-slate-400 italic">
                                        Belum ada catatan laporan kembali jaga untuk tanggal ini. Petugas dapat mengirimkan laporan dari formulir mandiri di HP pada tab "Kembali Jaga".
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <SimplePagination
                        :current-page="pageKembaliJaga"
                        :total-items="paginatedKembaliJaga.total"
                        :per-page="REPORT_PER_PAGE"
                        item-label="laporan kembali jaga"
                        @update:current-page="pageKembaliJaga = $event"
                    />
                </div>
            </div>

            <!-- TAB 4: RIWAYAT / ARSIP MUTASI KEAMANAN -->
            <div v-show="activeTab === 'riwayat'" class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="p-4 bg-slate-50/70 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">
                            Arsip &amp; Riwayat Buku Mutasi Keamanan SPPG
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Daftar buku mutasi keamanan harian yang telah tersimpan di database.
                        </p>
                    </div>
                </div>

                <!-- Mobile Card View Riwayat -->
                <div class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="(m, idx) in riwayatList.data"
                        :key="'mob-riw-' + m.id"
                        class="p-3.5 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <div class="font-bold text-slate-900 text-xs">{{ (riwayatList.from || 1) + idx }}. {{ m.tanggal }}</div>
                                <div class="text-[11px] text-slate-500">{{ m.shift }} • {{ m.petugas_nama || m.petugas?.nama || 'Petugas Keamanan' }}</div>
                            </div>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold shrink-0"
                                :class="m.status_keseluruhan === 'Tidak Aman' ? 'bg-rose-100 text-rose-800 border border-rose-300' : 'bg-emerald-100 text-emerald-800 border border-emerald-300'"
                            >
                                {{ m.status_keseluruhan === 'Tidak Aman' ? '⚠️ Insiden' : '✓ Aman' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-slate-600">
                            <span>{{ m.details?.length || 0 }} Cek • {{ m.izins?.length || 0 }} Izin Keluar</span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="() => { filterTanggal = m.tanggal; filterShift = m.shift; onFilterChange(); activeTab = 'jurnal'; }"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 border border-amber-200 cursor-pointer"
                                >
                                    <Edit3 class="h-3 w-3" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    @click="deleteMutasi(m.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 cursor-pointer"
                                >
                                    <Trash2 class="h-3 w-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-if="!riwayatList.data || riwayatList.data.length === 0" class="py-8 px-4 text-center text-xs text-slate-400 italic">
                        Belum ada data riwayat mutasi keamanan yang tersimpan.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-xs text-left border-collapse min-w-[700px]">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10.5px]">
                                <th class="py-2.5 px-3 w-12 text-center">No</th>
                                <th class="py-2.5 px-3 w-36">Tanggal</th>
                                <th class="py-2.5 px-3 w-32">Siklus Patroli</th>
                                <th class="py-2.5 px-3 min-w-[180px]">Koordinator Jaga</th>
                                <th class="py-2.5 px-3 w-28 text-center">Jumlah Cek</th>
                                <th class="py-2.5 px-3 w-28 text-center">Izin Keluar</th>
                                <th class="py-2.5 px-3 w-32 text-center">Status Lingkungan</th>
                                <th class="py-2.5 px-3 w-32 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-800">
                            <tr
                                v-for="(m, idx) in riwayatList.data"
                                :key="m.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <td class="py-3 px-3 text-center font-bold text-slate-500">
                                    {{ (riwayatList.from || 1) + idx }}
                                </td>
                                <td class="py-3 px-3 font-bold text-slate-900">
                                    {{ m.tanggal }}
                                </td>
                                <td class="py-3 px-3 font-semibold text-slate-700">
                                    {{ m.shift }}
                                </td>
                                <td class="py-3 px-3">
                                    <span class="font-bold text-slate-900 block">
                                        {{ m.petugas_nama || m.petugas?.nama || 'Petugas Keamanan' }}
                                    </span>
                                    <span class="text-[10px] text-blue-700 font-semibold">
                                        Divisi Keamanan
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-center font-semibold text-slate-700">
                                    {{ m.details?.length || 0 }} Baris
                                </td>
                                <td class="py-3 px-3 text-center font-semibold text-slate-700">
                                    {{ m.izins?.length || 0 }} Izin
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span
                                        class="inline-block px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold"
                                        :class="m.status_keseluruhan === 'Tidak Aman' ? 'bg-rose-100 text-rose-800 border border-rose-300' : 'bg-emerald-100 text-emerald-800 border border-emerald-300'"
                                    >
                                        {{ m.status_keseluruhan === 'Tidak Aman' ? '⚠️ Insiden' : '✓ Aman' }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="() => { filterTanggal = m.tanggal; filterShift = m.shift; onFilterChange(); activeTab = 'jurnal'; }"
                                            class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 cursor-pointer transition-colors"
                                            title="Buka & Edit Laporan Mutasi Ini"
                                        >
                                            <Edit3 class="h-3 w-3" />
                                            <span>Edit</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteMutasi(m.id)"
                                            class="inline-flex items-center justify-center gap-1 px-2 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer transition-colors"
                                            title="Hapus Laporan Mutasi Ini"
                                        >
                                            <Trash2 class="h-3 w-3" />
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!riwayatList.data || riwayatList.data.length === 0">
                                <td colspan="8" class="py-8 text-center text-slate-400 italic">
                                    Belum ada data riwayat mutasi keamanan yang tersimpan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <SimplePagination
                    :current-page="riwayatList.current_page || 1"
                    :total-items="riwayatList.total || 0"
                    :per-page="riwayatList.per_page || 10"
                    item-label="riwayat mutasi"
                    @update:current-page="goToRiwayatPage"
                />
            </div>
        </div>
        </Deferred>

        <!-- MODAL VIEW MAP LEAFLET -->
        <KeamananMapModal
            :show="showMapModal"
            :title="mapModalTitle"
            :item="activeMapItem"
            :readonly="mapTargetContext !== 'izin_modal'"
            @close="showMapModal = false"
            @update-coords="handleUpdateCoords"
        />

        <!-- MODAL CATAT / KONFIRMASI IZIN KELUAR PENJAGAAN -->
        <KeamananIzinModal
            ref="izinModalRef"
            :show="showIzinModal"
            :mode="izinModalMode"
            :izin="selectedIzinData"
            :tanggal="form.tanggal"
            :shift="form.shift"
            :petugas-keamanan="props.petugasKeamanan"
            :sppg-name="props.unitSppg?.nama || ''"
            :sppg-address="props.unitSppg?.alamat_lengkap || ''"
            :logo-url="props.bgnLogoUrl"
            @close="showIzinModal = false"
            @open-map="handleOpenMapFromIzin"
        />

        <!-- MODAL EDIT LAPORAN SERAH TERIMA JAGA -->
        <KeamananSerahTerimaModal
            :show="showSerahTerimaModal"
            :serah-terima="selectedSerahTerima"
            :petugas-keamanan="props.petugasKeamanan"
            :sppg-name="props.unitSppg?.nama || ''"
            :sppg-address="props.unitSppg?.alamat_lengkap || ''"
            :logo-url="props.bgnLogoUrl"
            @close="showSerahTerimaModal = false"
        />

        <!-- MODAL CETAK LAPORAN BERITA ACARA KEAMANAN (24 JAM) -->
        <KeamananPrintModal
            :show="showPrintModal"
            :mutasi="props.mutasiAktif ? { ...props.mutasiAktif, details: form.details } : form"
            :unit-sppg="props.unitSppg"
            :pejabat-sppg="props.pejabatSppg"
            :petugas-keamanan="props.petugasKeamanan"
            @close="showPrintModal = false"
        />

        <!-- MODAL QR CODE UNTUK LINK FORM PETUGAS -->
        <KeamananQrModal
            :show="showQrModal"
            :url="props.formPublicUrl || ''"
            title="QR Code Formulir Petugas Keamanan"
            subtitle="Scan pakai HP satpam untuk langsung mengisi patroli"
            :unit-sppg="props.unitSppg"
            @close="showQrModal = false"
        />

        <!-- MODAL QR CODE UNTUK LINK MONITORING KEAMANAN -->
        <KeamananQrModal
            :show="showMonitoringQrModal"
            :url="props.monitoringPublicUrl || ''"
            title="QR Code Layar Monitoring Keamanan Realtime"
            subtitle="Scan untuk membuka dashboard live monitoring laporan tiap petugas"
            :unit-sppg="props.unitSppg"
            @close="showMonitoringQrModal = false"
        />

        <!-- MODAL CHECKLIST DETAIL 21 AREA & UMUM -->
        <KeamananChecklistModal
            :show="showChecklistModal"
            :detail="activeChecklistDetail"
            @close="showChecklistModal = false"
        />

        <Teleport to="body">
            <div
                v-if="showManualEditModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="keamanan-manual-modal-title"
                @keydown.esc="showManualEditModal = false"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                style="z-index: 99999;"
            >
                <div class="relative w-full max-w-lg bg-white rounded-3xl shadow-lg border border-slate-200 overflow-hidden flex flex-col max-h-[90vh]">
                    <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="h-9 w-9 rounded-xl bg-emerald-900/60 text-emerald-300 flex items-center justify-center border border-emerald-400/30">
                                <Clock class="h-5 w-5" aria-hidden="true" />
                            </div>
                            <div>
                                <h3 id="keamanan-manual-modal-title" class="text-sm font-bold">
                                    Input / Koreksi Laporan Patroli
                                </h3>
                                <p class="text-xs text-slate-300 font-mono">
                                    Rentang: {{ manualForm.jam }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            aria-label="Tutup modal koreksi laporan patroli"
                            @click="showManualEditModal = false"
                            class="h-10 w-10 rounded-xl bg-slate-800 hover:bg-slate-700 text-white flex items-center justify-center cursor-pointer transition-colors"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="p-5 overflow-y-auto space-y-3.5 text-xs">
                        <!-- Petugas Jaga -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Petugas Jaga <span class="text-rose-500">*</span>:
                            </label>
                            <select
                                v-model="manualForm.petugas_id"
                                class="w-full rounded-xl border-slate-200 text-xs font-bold p-2.5 focus:ring-1 focus:ring-primary"
                            >
                                <option
                                    v-for="p in petugasKeamanan"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.nama }} ({{ p.jabatan || 'Keamanan' }})
                                </option>
                            </select>
                        </div>

                        <!-- Kondisi -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Status Kondisi:
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="manualForm.kondisi = 'Aman'"
                                    :class="[
                                        manualForm.kondisi === 'Aman'
                                            ? 'bg-emerald-600 text-white font-bold shadow-xs'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                        'py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 cursor-pointer transition-all'
                                    ]"
                                >
                                    <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Aman</span>
                                </button>
                                <button
                                    type="button"
                                    @click="manualForm.kondisi = 'Tidak Aman'"
                                    :class="[
                                        manualForm.kondisi === 'Tidak Aman'
                                            ? 'bg-rose-700 text-white font-bold shadow-2xs'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                        'py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 cursor-pointer transition-colors'
                                    ]"
                                >
                                    <AlertTriangle class="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Tidak Aman</span>
                                </button>
                            </div>
                        </div>

                        <!-- Uraian Kejadian -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Uraian Kejadian / Aktivitas Patroli:
                            </label>
                            <textarea
                                v-model="manualForm.uraian_kejadian"
                                rows="3"
                                placeholder="Jelaskan kondisi dan aktivitas patroli pada jam ini..."
                                class="w-full rounded-xl border-slate-200 text-xs p-2.5 focus:ring-1 focus:ring-primary font-medium"
                            ></textarea>
                        </div>

                        <!-- Koordinat GPS -->
                        <div class="p-3 bg-slate-50 rounded-2xl border border-slate-200 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-700">Titik Koordinat Lokasi:</span>
                                <button
                                    type="button"
                                    @click="fetchGpsForManual"
                                    :disabled="isLocatingModal"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-[10.5px] cursor-pointer shadow-2xs"
                                >
                                    <Navigation class="h-3 w-3" :class="isLocatingModal ? 'animate-spin' : ''" />
                                    <span>{{ isLocatingModal ? 'Mencari...' : 'Ambil GPS' }}</span>
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <span class="text-[10px] text-slate-400 block">Latitude</span>
                                    <input
                                        type="number"
                                        step="any"
                                        v-model="manualForm.latitude"
                                        placeholder="-8.12345"
                                        class="w-full text-xs font-mono font-bold p-1.5 rounded-lg border-slate-200"
                                    />
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-400 block">Longitude</span>
                                    <input
                                        type="number"
                                        step="any"
                                        v-model="manualForm.longitude"
                                        placeholder="115.12345"
                                        class="w-full text-xs font-mono font-bold p-1.5 rounded-lg border-slate-200"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Dokumentasi Foto Langsung (Kamera Only, Maks 100 KB) -->
                        <KeamananLivePhotoBox
                            v-model="manualForm.foto"
                            :existing-url="manualForm.existingFotoUrl"
                            label="Dokumentasi Foto Langsung Patroli"
                            :stamp-category="`Patroli Jam ${manualForm.jam}`"
                            :sppg-name="unitSppg?.nama || ''"
                            :sppg-address="unitSppg?.alamat_lengkap || ''"
                            :logo-url="bgnLogoUrl"
                            :lokasi="manualForm.lokasi_nama || ''"
                            :latitude="manualForm.latitude"
                            :longitude="manualForm.longitude"
                            :required="!manualForm.existingFotoUrl"
                            z-index-class="z-[100001]"
                        />
                    </div>

                    <!-- Footer -->
                    <div class="p-4 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                        <button
                            type="button"
                            @click="showManualEditModal = false"
                            class="w-full sm:w-auto px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-100 cursor-pointer text-center"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="submitManualEdit"
                            :disabled="isSavingManual"
                            class="w-full sm:w-auto px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs cursor-pointer shadow-xs flex items-center justify-center gap-1.5 disabled:opacity-50"
                        >
                            <Save class="h-3.5 w-3.5" :class="isSavingManual ? 'animate-spin' : ''" />
                            <span>{{ isSavingManual ? 'Menyimpan...' : 'Simpan Laporan Jam Ini' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="showDownloadModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="keamanan-download-modal-title"
                @keydown.esc="!isDownloadingPdf && (showDownloadModal = false)"
                class="fixed inset-0 flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto bg-slate-950/60"
                style="z-index: 100005;"
                @click.self="!isDownloadingPdf && (showDownloadModal = false)"
            >
                <div class="w-full max-w-md max-h-[92dvh] flex flex-col bg-white rounded-2xl border border-slate-200 shadow-lg overflow-hidden my-auto">
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 bg-slate-900 text-white flex items-center justify-between gap-2 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <Download class="h-4 w-4 text-rose-300 shrink-0" aria-hidden="true" />
                            <div>
                                <h3 id="keamanan-download-modal-title" class="text-sm font-bold leading-tight">Download Laporan Keamanan</h3>
                                <p class="text-xs text-slate-300">Format PDF A4 Landscape lengkap beserta foto &amp; TTD</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            aria-label="Tutup modal unduh laporan keamanan"
                            @click="!isDownloadingPdf && (showDownloadModal = false)"
                            class="h-9 w-9 flex items-center justify-center rounded-lg text-slate-200 hover:text-white hover:bg-slate-800 cursor-pointer"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 space-y-4 flex-1 min-h-0 overflow-y-auto">
                        <div class="grid grid-cols-2 gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200">
                            <button
                                type="button"
                                @click="downloadModalMode = 'periode'"
                                :class="[
                                    downloadModalMode === 'periode'
                                        ? 'bg-white text-slate-900 font-bold shadow-2xs border border-slate-200'
                                        : 'text-slate-600 font-medium hover:text-slate-900',
                                    'py-2 px-3 rounded-lg text-xs transition-all cursor-pointer'
                                ]"
                            >
                                Per Periode
                            </button>
                            <button
                                type="button"
                                @click="downloadModalMode = 'rentang'"
                                :class="[
                                    downloadModalMode === 'rentang'
                                        ? 'bg-white text-slate-900 font-bold shadow-2xs border border-slate-200'
                                        : 'text-slate-600 font-medium hover:text-slate-900',
                                    'py-2 px-3 rounded-lg text-xs transition-all cursor-pointer'
                                ]"
                            >
                                Pilih Rentang
                            </button>
                        </div>

                        <div v-if="downloadModalMode === 'periode'" class="space-y-2">
                            <label class="block text-xs font-bold text-slate-700">
                                Pilih Periode Operasional SPPG
                            </label>
                            <select
                                v-model="selectedDownloadPeriodeId"
                                :disabled="!props.periodeList.length"
                                class="w-full rounded-xl border border-slate-300 text-xs font-semibold text-slate-900 px-3 py-2.5 focus:border-rose-500 focus:ring-rose-500 disabled:bg-slate-100 disabled:text-slate-500"
                            >
                                <option v-if="!props.periodeList.length" value="" disabled>
                                    Belum ada periode
                                </option>
                                <option
                                    v-for="p in props.periodeList"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.label }}{{ p.status === 'aktif' ? ' (Aktif)' : '' }}
                                </option>
                            </select>
                            <p v-if="!props.periodeList.length" class="text-[11px] text-rose-600">
                                Belum ada data periode operasional SPPG yang terdaftar.
                            </p>
                        </div>

                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700">Dari Tanggal</label>
                                <input
                                    type="date"
                                    v-model="downloadStartDate"
                                    class="w-full rounded-xl border border-slate-300 text-xs font-semibold text-slate-900 px-3 py-2 focus:border-rose-500 focus:ring-rose-500"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700">Sampai Tanggal</label>
                                <input
                                    type="date"
                                    v-model="downloadEndDate"
                                    class="w-full rounded-xl border border-slate-300 text-xs font-semibold text-slate-900 px-3 py-2 focus:border-rose-500 focus:ring-rose-500"
                                />
                            </div>
                            <p class="sm:col-span-2 text-[11px] text-slate-500">
                                Setiap tanggal mencakup siklus tugas jaga 24 jam (06.00 WITA s/d 06.00 WITA hari berikutnya). Maksimal 62 hari per unduhan.
                            </p>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                            <button
                                type="button"
                                @click="showDownloadModal = false"
                                :disabled="isDownloadingPdf"
                                class="w-full sm:w-auto px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 border border-slate-200 cursor-pointer disabled:opacity-50 text-center"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="downloadPdfByMode(downloadModalMode)"
                                :disabled="isDownloadingPdf || (downloadModalMode === 'periode' && !selectedDownloadPeriodeId)"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-white bg-rose-700 hover:bg-rose-800 cursor-pointer shadow-2xs disabled:opacity-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{{ isDownloadingPdf ? (pdfProgressLabel || 'Menyiapkan...') : 'Unduh PDF' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="keamananConfirmAction.show"
                role="dialog"
                aria-modal="true"
                aria-labelledby="keamanan-confirm-action-title"
                @keydown.esc="keamananConfirmAction.show = false"
                class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/60"
                style="z-index: 100020;"
                @click.self="keamananConfirmAction.show = false"
            >
                <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-lg p-5 space-y-4 text-xs">
                    <div class="flex items-start gap-3">
                        <div class="h-10 w-10 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <AlertTriangle class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 id="keamanan-confirm-action-title" class="text-sm font-bold text-slate-900">
                                {{ keamananConfirmAction.title }}
                            </h3>
                            <p class="text-slate-600 mt-1 leading-relaxed">
                                {{ keamananConfirmAction.message }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="keamananConfirmAction.show = false"
                            class="w-full sm:w-auto h-9 px-4 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer text-center"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeKeamananConfirm"
                            class="w-full sm:w-auto h-9 px-4 rounded-xl text-xs font-semibold bg-rose-700 hover:bg-rose-800 text-white cursor-pointer text-center"
                        >
                            Ya, Lanjutkan
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="activeFotoLightbox.show"
                role="dialog"
                aria-modal="true"
                aria-labelledby="keamanan-lightbox-title"
                @keydown.esc="activeFotoLightbox.show = false"
                class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/70"
                style="z-index: 100010;"
                @click.self="activeFotoLightbox.show = false"
            >
                <div class="w-full max-w-xl bg-slate-900 text-white rounded-2xl border border-slate-700 shadow-lg overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-slate-800">
                        <span id="keamanan-lightbox-title" class="text-xs font-bold flex items-center gap-2 truncate">
                            <Camera class="h-4 w-4 text-emerald-400 shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ activeFotoLightbox.title }}</span>
                        </span>
                        <button
                            type="button"
                            aria-label="Tutup lightbox foto"
                            @click="activeFotoLightbox.show = false"
                            class="h-9 w-9 flex items-center justify-center rounded-lg text-slate-200 hover:text-white hover:bg-slate-800 cursor-pointer"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="p-3 bg-black flex items-center justify-center relative min-h-[260px]">
                        <div
                            v-if="isMediaPending(activeFotoLightbox.url)"
                            class="w-full max-w-md h-64 rounded-lg bg-slate-800 flex flex-col items-center justify-center gap-2 text-slate-300"
                        >
                            <Camera class="h-8 w-8 text-slate-400" aria-hidden="true" />
                            <span class="text-xs font-semibold">Memuat foto dokumentasi...</span>
                        </div>
                        <img
                            :ref="(el) => syncCachedMediaEl(el, activeFotoLightbox.url)"
                            :src="activeFotoLightbox.url"
                            :alt="activeFotoLightbox.title"
                            width="640"
                            height="480"
                            :class="[
                                'max-h-[75vh] w-auto object-contain rounded-lg transition-opacity duration-200',
                                isMediaPending(activeFotoLightbox.url) ? 'opacity-0 absolute' : 'opacity-100',
                            ]"
                            @load="markMediaLoaded(activeFotoLightbox.url)"
                            @error="markMediaError(activeFotoLightbox.url)"
                        />
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
