<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { Deferred, Head, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useToast } from "@/Services/toast";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import {
    FileText,
    Copy,
    Check,
    Calendar,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
    Share2,
    Download,
    Clock,
    School,
    HeartHandshake,
    Utensils,
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    Info,
    Send,
    Edit3,
    Eye,
    ExternalLink,
    ShieldAlert,
    PlusCircle,
    Image as ImageIcon,
    X,
    Loader2,
    Palette,
} from "lucide-vue-next";
import Button from "@/Components/ui/Button.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import WoDokumentasiPanel from "@/Components/Laporan/WoDokumentasiPanel.vue";
import MenuDesignGeneratorModal from "@/Components/Laporan/MenuDesignGeneratorModal.vue";
import { MIN_PHOTO_COUNT } from "@/Services/imageCompressionHelper";

const props = defineProps({
    unitSppg: {
        type: Object,
        default: () => ({}),
    },
    kopConfig: {
        type: Object,
        default: () => ({}),
    },
    kepalaSppg: {
        type: String,
        default: "",
    },
    selectedDate: {
        type: String,
        default: "",
    },
    todayDate: {
        type: String,
        default: "",
    },
    workOrder: {
        type: Object,
        default: null,
    },
    calendarWorkOrders: {
        type: Array,
        default: () => [],
    },
});

// Format Tanggal Indonesia (Hari, DD Bulan YYYY)
function formatTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    const parts = dateStr.split("-");
    if (parts.length !== 3) return dateStr;
    const year = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    const d = new Date(year, month, day);

    const days = [
        "Minggu",
        "Senin",
        "Selasa",
        "Rabu",
        "Kamis",
        "Jumat",
        "Sabtu",
    ];
    const months = [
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

    const hari = days[d.getDay()];
    const tgl = String(day).padStart(2, "0");
    const bln = months[month];
    const thn = year;
    return `${hari}, ${tgl} ${bln} ${thn}`;
}

// Helper Title Case
function toTitleCase(str) {
    if (!str) return "";
    return str
        .toLowerCase()
        .split(" ")
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(" ");
}

// Identitas SPPG & Yayasan (Database original tanpa paksa uppercase)
const namaSppgDb = computed(() => {
    return (
        props.unitSppg?.nama ||
        props.kopConfig?.nama_unit ||
        "Unit SPPG"
    );
});

const namaYayasanDb = computed(() => {
    const raw =
        props.unitSppg?.nama_yayasan ||
        props.kopConfig?.nama_instansi_2 ||
        "";
    if (raw && raw === raw.toUpperCase()) {
        return toTitleCase(raw);
    }
    return raw || "-";
});

// Format UPPERCASE untuk Judul & Header Yayasan
const namaSppgUpper = computed(() => {
    return (
        namaSppgDb.value || "UNIT SPPG"
    ).toUpperCase();
});

const namaYayasanUpper = computed(() => {
    return (
        props.unitSppg?.nama_yayasan ||
        props.kopConfig?.nama_instansi_2 ||
        ""
    ).toUpperCase();
});

const idSppg = computed(() => {
    return props.unitSppg?.id_sppg || props.kopConfig?.id_sppg || "-";
});

const alamatSppg = computed(() => {
    return (
        props.unitSppg?.alamat_lengkap ||
        props.kopConfig?.alamat_lengkap ||
        "-"
    );
});

const namaKepalaSppg = computed(() => {
    return props.kepalaSppg || "Kepala SPPG";
});

// Jadwal Kegiatan Operasional (9 Tahapan)
const defaultJadwal = [
    { key: "persiapan", nama: "Proses Persiapan", mulai: "19.00", selesai: "03.00" },
    { key: "pengolahan_sesi_1", nama: "Proses Pengolahan Sesi 1", mulai: "02.00", selesai: "05.00" },
    { key: "pengolahan_sesi_2", nama: "Proses Pengolahan Sesi 2", mulai: "07.00", selesai: "10.00" },
    { key: "pemorsian_sesi_1", nama: "Proses Pemorsian Sesi 1", mulai: "04.00", selesai: "09.00" },
    { key: "pemorsian_sesi_2", nama: "Proses Pemorsian Sesi 2", mulai: "11.00", selesai: "12.00" },
    { key: "distribusi_sesi_1", nama: "Proses Pendistribusian Sesi 1", mulai: "07.00", selesai: "09.00" },
    { key: "distribusi_sesi_2", nama: "Proses Pendistribusian Sesi 2", mulai: "11.00", selesai: "12.00" },
    { key: "pengambilan_ompreng", nama: "Proses Pengambilan Alat Makan Ompreng", mulai: "10.00", selesai: "14.00" },
    { key: "pencucian_ompreng", nama: "Proses Pencucian Alat Makan Ompreng", mulai: "12.00", selesai: "20.00" },
];

function formatNamaKegiatan(rawNama, key) {
    if (!rawNama && !key) return "Kegiatan Operasional";
    let nama = (rawNama || "").trim();
    if (!nama) {
        if (key === "persiapan") return "Proses Persiapan";
        if (key === "pengolahan") return "Proses Pengolahan";
        if (key === "pemorsian") return "Proses Pemorsian";
        if (key?.includes("organoleptik") || key?.includes("organolaptik")) return "Uji Organoleptik";
        if (key === "distribusi") return "Proses Pendistribusian";
        if (key === "pengambilan_ompreng") return "Proses Pengambilan Alat Makan Ompreng";
        if (key === "pencucian_ompreng") return "Proses Pencucian Alat Makan Ompreng";
        nama = key;
    }

    if (nama.toLowerCase().startsWith("proses ") || nama.toLowerCase().startsWith("uji ")) {
        return nama;
    }

    if (nama.toLowerCase() === "distribusi") {
        return "Proses Pendistribusian";
    }
    if (nama.toLowerCase() === "pencucian ompreng") {
        return "Proses Pencucian Alat Makan Ompreng";
    }
    if (nama.toLowerCase() === "pengambilan ompreng") {
        return "Proses Pengambilan Alat Makan Ompreng";
    }

    return `Proses ${nama}`;
}

function getStageWeight(key) {
    if (key === "persiapan") return 100;
    if (key === "pengolahan") return 200;
    if (key.startsWith("pengolahan_sesi_")) {
        const num = parseInt(key.replace("pengolahan_sesi_", ""), 10) || 1;
        return 200 + num;
    }
    if (key === "pemorsian") return 300;
    if (key.startsWith("pemorsian_sesi_")) {
        const num = parseInt(key.replace("pemorsian_sesi_", ""), 10) || 1;
        return 300 + num;
    }
    if (key.includes("organolaptik") || key.includes("organoleptik")) return 400;
    if (key === "distribusi") return 500;
    if (key.startsWith("distribusi_sesi_")) {
        const num = parseInt(key.replace("distribusi_sesi_", ""), 10) || 1;
        return 500 + num;
    }
    if (key === "pengambilan_ompreng") return 600;
    if (key.startsWith("pengambilan_ompreng_sesi_")) {
        const num = parseInt(key.replace("pengambilan_ompreng_sesi_", ""), 10) || 1;
        return 600 + num;
    }
    if (key === "pencucian_ompreng") return 700;
    if (key.startsWith("pencucian_ompreng_sesi_")) {
        const num = parseInt(key.replace("pencucian_ompreng_sesi_", ""), 10) || 1;
        return 700 + num;
    }
    return 999;
}

const jadwalOperasionalList = computed(() => {
    let raw = props.workOrder?.jadwal_operasional;
    if (!raw && props.workOrder?.catatan) {
        if (typeof props.workOrder.catatan === "object") {
            raw = props.workOrder.catatan.jadwal_operasional;
        } else if (typeof props.workOrder.catatan === "string") {
            try {
                const parsedCatatan = JSON.parse(props.workOrder.catatan);
                raw = parsedCatatan?.jadwal_operasional;
            } catch {}
        }
    }

    let parsed = null;
    if (raw) {
        if (typeof raw === "string") {
            try {
                parsed = JSON.parse(raw);
            } catch {}
        } else if (typeof raw === "object") {
            parsed = raw;
        }
    }

    if (!parsed || typeof parsed !== "object") {
        return defaultJadwal.map((d) => ({
            key: d.key,
            nama: d.nama,
            mulai: d.mulai,
            selesai: d.selesai,
        }));
    }

    const list = [];

    // 1. Jika ada _stage_order, ikuti urutan tersebut langsung
    if (Array.isArray(parsed._stage_order) && parsed._stage_order.length > 0) {
        parsed._stage_order.forEach((k) => {
            const item = parsed[k];
            if (!item || typeof item !== "object" || item.aktif === false) return;
            if (!item.mulai && !item.selesai) return;
            const def = defaultJadwal.find((d) => d.key === k) || {};
            const mulaiRaw = item.mulai ? item.mulai.replace(":", ".") : (def.mulai || "");
            const selesaiRaw = item.selesai ? item.selesai.replace(":", ".") : (def.selesai || "");
            list.push({
                key: k,
                nama: formatNamaKegiatan(item.nama, k),
                mulai: mulaiRaw,
                selesai: selesaiRaw,
            });
        });
    } else {
        // 2. Baca apa adanya seluruh data kegiatan dari WO tanpa membuat sesi fiktif
        const validKeys = Object.keys(parsed).filter((k) => {
            if (k.startsWith("_")) return false;
            const item = parsed[k];
            if (!item || typeof item !== "object") return false;
            if (item.aktif === false) return false;
            return Boolean(item.mulai || item.selesai);
        });

        validKeys.sort((a, b) => getStageWeight(a) - getStageWeight(b));

        validKeys.forEach((k) => {
            const item = parsed[k];
            const mulaiRaw = item.mulai ? item.mulai.replace(":", ".") : "--.--";
            const selesaiRaw = item.selesai ? item.selesai.replace(":", ".") : "--.--";
            list.push({
                key: k,
                nama: formatNamaKegiatan(item.nama, k),
                mulai: mulaiRaw,
                selesai: selesaiRaw,
            });
        });
    }

    // 3. Hanya jika WO kosong sama sekali, tampilkan default template
    if (list.length === 0) {
        return defaultJadwal.map((d) => ({
            key: d.key,
            nama: d.nama,
            mulai: d.mulai,
            selesai: d.selesai,
        }));
    }

    return list;
});

// Kelompok Penerima Manfaat
const kelompokMenerima = computed(() => {
    const list = props.workOrder?.kelompoks || [];
    return list.filter((k) => k.is_menerima !== false);
});

// Helper untuk mengambil rincian penerima manfaat yang valid (prioritaskan yang memiliki angka > 0)
function getValidRincian(k) {
    const kel = k.kelompok || {};
    if (
        Array.isArray(k.rincian) &&
        k.rincian.some((r) => Number(r.total || 0) > 0)
    ) {
        return k.rincian;
    }
    if (Array.isArray(kel.rincian) && kel.rincian.length > 0) {
        return kel.rincian;
    }
    if (Array.isArray(k.rincian)) {
        return k.rincian;
    }
    return [];
}

// Sekolah (kategori !== 'Posyandu')
const sekolahList = computed(() => {
    return kelompokMenerima.value
        .filter((k) => {
            const kat = (
                k.kategori ||
                k.kelompok?.kategori ||
                ""
            ).toLowerCase();
            return kat !== "posyandu";
        })
        .map((k) => {
            const kel = k.kelompok || {};
            const nama = k.nama_kelompok || kel.nama_kelompok || "Sekolah";
            const rincian = getValidRincian(k);

            let siswa = 0;
            let guru = 0;
            let tendik = 0;

            if (Array.isArray(rincian) && rincian.length > 0) {
                rincian.forEach((r) => {
                    const sub = (r.sub_kategori || "").toLowerCase();
                    const tot =
                        Number(
                            r.total ??
                                Number(r.jumlah_laki_laki || 0) +
                                    Number(r.jumlah_perempuan || 0),
                        ) || 0;

                    // PENTING: Cek Tendik DULUAN sebelum Guru, karena 'tenaga kependidikan' mengandung kata 'pendidik'
                    if (
                        sub.includes("tendik") ||
                        sub.includes("tenaga kependidikan") ||
                        sub.includes("kependidikan") ||
                        sub.includes("satpam") ||
                        sub.includes("tata usaha") ||
                        sub.includes("tu") ||
                        sub.includes("penjaga")
                    ) {
                        tendik += tot;
                    } else if (
                        sub.includes("guru") ||
                        sub.includes("pendidik")
                    ) {
                        guru += tot;
                    } else {
                        siswa += tot;
                    }
                });
            }

            const totalPorsi =
                Number(k.total_penerima ?? siswa + guru + tendik) || 0;

            // Fallback jika rincian belum terisi namun ada porsi kecil/besar
            if (siswa === 0 && guru === 0 && tendik === 0 && totalPorsi > 0) {
                const pk = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0);
                const pb = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0);
                siswa = pk;
                guru = pb;
            }

            return {
                nama,
                siswa,
                guru,
                tendik,
                totalPorsi: totalPorsi || siswa + guru + tendik,
                menuGroups: buildKelompokMenuGroups(k),
            };
        });
});

// Posyandu 3B (Bumil, Busui, Balita) (kategori === 'Posyandu')
const posyanduList = computed(() => {
    return kelompokMenerima.value
        .filter((k) => {
            const kat = (
                k.kategori ||
                k.kelompok?.kategori ||
                ""
            ).toLowerCase();
            return kat === "posyandu";
        })
        .map((k) => {
            const kel = k.kelompok || {};
            const nama = k.nama_kelompok || kel.nama_kelompok || "Posyandu";
            const rincian = getValidRincian(k);

            let bumil = 0;
            let busui = 0;
            let balita = 0;

            if (Array.isArray(rincian) && rincian.length > 0) {
                rincian.forEach((r) => {
                    const sub = (r.sub_kategori || "").toLowerCase();
                    const tot =
                        Number(
                            r.total ??
                                Number(r.jumlah_laki_laki || 0) +
                                    Number(r.jumlah_perempuan || 0),
                        ) || 0;

                    if (sub.includes("hamil") || sub.includes("bumil")) {
                        bumil += tot;
                    } else if (
                        sub.includes("menyusui") ||
                        sub.includes("busui")
                    ) {
                        busui += tot;
                    } else {
                        balita += tot;
                    }
                });
            }

            const totalPorsi =
                Number(k.total_penerima ?? bumil + busui + balita) || 0;

            // Fallback jika rincian belum terisi
            if (bumil === 0 && busui === 0 && balita === 0 && totalPorsi > 0) {
                const pk = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0);
                const pb = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0);
                balita = pk;
                busui = pb;
            }

            return {
                nama,
                bumil,
                busui,
                balita,
                totalPorsi: totalPorsi || bumil + busui + balita,
                menuGroups: buildKelompokMenuGroups(k),
            };
        });
});

const totalPorsiSekolah = computed(() => {
    return sekolahList.value.reduce((acc, it) => acc + it.totalPorsi, 0);
});

const totalPorsiPosyandu = computed(() => {
    return posyanduList.value.reduce((acc, it) => acc + it.totalPorsi, 0);
});

const totalPorsiKeseluruhan = computed(() => {
    return (
        Number(props.workOrder?.total_pm) ||
        totalPorsiSekolah.value + totalPorsiPosyandu.value
    );
});

// Helper Ekstraksi Kategori Siswa/Guru/Tendik atau Bumil/Busui/Balita
function extractBreakdownSubKategori(rincian, kategori, totalFallback) {
    const kat = (kategori || "").toLowerCase();
    const isPosyandu = kat === "posyandu";
    let siswa = 0,
        guru = 0,
        tendik = 0;
    let bumil = 0,
        busui = 0,
        balita = 0;

    if (Array.isArray(rincian) && rincian.length > 0) {
        rincian.forEach((r) => {
            const sub = (r.sub_kategori || "").toLowerCase();
            const tot =
                Number(
                    r.total ??
                        Number(r.jumlah_laki_laki || 0) +
                            Number(r.jumlah_perempuan || 0),
                ) || 0;

            if (isPosyandu) {
                if (sub.includes("hamil") || sub.includes("bumil")) {
                    bumil += tot;
                } else if (sub.includes("menyusui") || sub.includes("busui")) {
                    busui += tot;
                } else {
                    balita += tot;
                }
            } else {
                if (
                    sub.includes("tendik") ||
                    sub.includes("tenaga kependidikan") ||
                    sub.includes("kependidikan") ||
                    sub.includes("satpam") ||
                    sub.includes("tata usaha") ||
                    sub.includes("tu") ||
                    sub.includes("penjaga")
                ) {
                    tendik += tot;
                } else if (sub.includes("guru") || sub.includes("pendidik")) {
                    guru += tot;
                } else {
                    siswa += tot;
                }
            }
        });
    }

    const total = isPosyandu
        ? bumil + busui + balita || Number(totalFallback) || 0
        : siswa + guru + tendik || Number(totalFallback) || 0;

    return {
        isPosyandu,
        siswa,
        guru,
        tendik,
        bumil,
        busui,
        balita,
        total,
    };
}

// Selisih Jumlah Penerima Manfaat Yang Ditetapkan dengan Jumlah Terdistribusi
const selisihPenerimaManfaatList = computed(() => {
    const allKelompoks = props.workOrder?.kelompoks || [];
    if (!allKelompoks || allKelompoks.length === 0) return [];

    // Cek apakah ada Sekolah yang menerima secara global di WO ini
    const adaSekolahMenerima = allKelompoks.some((k) => {
        const kel = k.kelompok || {};
        const kat = (kel.kategori || k.kategori || "").toLowerCase();
        const isMenerima = k.is_menerima !== false;
        const total = Number(k.total_penerima) || 0;
        return kat !== "posyandu" && isMenerima && total > 0;
    });

    // Cek apakah ada Posyandu yang menerima secara global di WO ini
    const adaPosyanduMenerima = allKelompoks.some((k) => {
        const kel = k.kelompok || {};
        const kat = (kel.kategori || k.kategori || "").toLowerCase();
        const isMenerima = k.is_menerima !== false;
        const total = Number(k.total_penerima) || 0;
        return kat === "posyandu" && isMenerima && total > 0;
    });

    const results = [];

    allKelompoks.forEach((k) => {
        const kel = k.kelompok || {};
        const kat = (k.kategori || kel.kategori || "").toLowerCase();
        const isPosyandu = kat === "posyandu";
        const nama =
            k.nama_kelompok ||
            kel.nama_kelompok ||
            (isPosyandu ? "Posyandu" : "Sekolah");

        // Jika sama sekali dari seluruh Sekolah atau seluruh Posyandu tidak ada,
        // maka itu bukan selisih tetapi memang tidak ada pendistribusian secara global (kosongin saja).
        if (isPosyandu && !adaPosyanduMenerima) {
            return;
        }
        if (!isPosyandu && !adaSekolahMenerima) {
            return;
        }

        // 1. Data Awal (Penetapan Master Kelompok)
        const rincianAwalRaw =
            Array.isArray(kel.rincian) && kel.rincian.length > 0
                ? kel.rincian
                : Array.isArray(k.rincian)
                  ? k.rincian
                  : [];
        const totalAwalMaster =
            Number(kel.total_penerima ?? k.total_penerima) || 0;
        const bAwal = extractBreakdownSubKategori(
            rincianAwalRaw,
            kat,
            totalAwalMaster,
        );
        const totalAwal = totalAwalMaster > 0 ? totalAwalMaster : bAwal.total;

        // 2. Data Rill Terdistribusi
        const rincianRillRaw =
            Array.isArray(k.rincian) && k.rincian.length > 0
                ? k.rincian
                : rincianAwalRaw;

        // Cek apakah betul-betul full semua sub kategorinya tidak menerima
        let isFullTidakMenerima = false;
        if (k.is_menerima === false) {
            isFullTidakMenerima = true;
        } else if (Array.isArray(k.rincian) && k.rincian.length > 0) {
            const hasAnyMenerima = k.rincian.some(
                (r) =>
                    r.is_menerima !== false &&
                    (Number(r.total) ||
                        Number(r.jumlah_laki_laki || 0) +
                            Number(r.jumlah_perempuan || 0)) > 0,
            );
            if (!hasAnyMenerima) {
                isFullTidakMenerima = true;
            }
        } else if (Number(k.total_penerima) === 0) {
            isFullTidakMenerima = true;
        }

        // Kasus: Full semua sub kategori tidak menerima
        if (isFullTidakMenerima) {
            results.push({
                nama,
                isPosyandu,
                isFullTidakMenerima: true,
                totalAwal,
                totalRill: 0,
                totalSelisih: totalAwal,
                tidakMenerima: [],
                rincianStr: "Tidak Menerima MBG",
                teks: `- ${nama} = Tidak Menerima MBG`,
            });
            return;
        }

        // Hitung porsi riil terdistribusi (hanya yang is_menerima !== false)
        const rincianAktif = rincianRillRaw.filter(
            (r) => r.is_menerima !== false,
        );
        const bRill = extractBreakdownSubKategori(
            rincianAktif,
            kat,
            k.total_penerima,
        );
        const totalRill =
            Number(k.total_penerima ?? bRill.total) || bRill.total;

        // 3. Selisih
        const totalSelisih = Math.max(0, totalAwal - totalRill);

        if (totalSelisih > 0) {
            const tidakMenerima = [];

            if (rincianAwalRaw.length > 0) {
                rincianAwalRaw.forEach((ra) => {
                    const subName = ra.sub_kategori || "Penerima";
                    const totA =
                        Number(
                            ra.total ??
                                Number(ra.jumlah_laki_laki || 0) +
                                    Number(ra.jumlah_perempuan || 0),
                        ) || 0;

                    let totR = 0;
                    if (Array.isArray(rincianRillRaw)) {
                        const match = rincianRillRaw.find(
                            (rr) =>
                                (rr.sub_kategori || "").trim().toLowerCase() ===
                                subName.trim().toLowerCase(),
                        );
                        if (match) {
                            if (match.is_menerima !== false) {
                                totR =
                                    Number(
                                        match.total ??
                                            Number(match.jumlah_laki_laki || 0) +
                                                Number(
                                                    match.jumlah_perempuan || 0,
                                                ),
                                    ) || 0;
                            }
                        }
                    }

                    const diff = Math.max(0, totA - totR);
                    if (diff > 0) {
                        tidakMenerima.push({
                            sub: subName,
                            jumlah: diff,
                        });
                    }
                });
            }

            if (tidakMenerima.length === 0) {
                if (isPosyandu) {
                    const dBumil = Math.max(0, bAwal.bumil - bRill.bumil);
                    const dBusui = Math.max(0, bAwal.busui - bRill.busui);
                    const dBalita = Math.max(0, bAwal.balita - bRill.balita);
                    if (dBumil > 0)
                        tidakMenerima.push({ sub: "Bumil", jumlah: dBumil });
                    if (dBusui > 0)
                        tidakMenerima.push({ sub: "Busui", jumlah: dBusui });
                    if (dBalita > 0)
                        tidakMenerima.push({ sub: "Balita", jumlah: dBalita });
                } else {
                    const dSiswa = Math.max(0, bAwal.siswa - bRill.siswa);
                    const dGuru = Math.max(0, bAwal.guru - bRill.guru);
                    const dTendik = Math.max(0, bAwal.tendik - bRill.tendik);
                    if (dSiswa > 0)
                        tidakMenerima.push({ sub: "Siswa", jumlah: dSiswa });
                    if (dGuru > 0)
                        tidakMenerima.push({ sub: "Guru", jumlah: dGuru });
                    if (dTendik > 0)
                        tidakMenerima.push({ sub: "Tendik", jumlah: dTendik });
                }
            }

            if (tidakMenerima.length === 0) {
                tidakMenerima.push({ sub: "Porsi", jumlah: totalSelisih });
            }

            const rincianStr = tidakMenerima
                .map((it) => `${it.sub} (${it.jumlah} Porsi)`)
                .join(" + ");

            let teks = "";
            if (isPosyandu) {
                teks = `- ${nama}, dengan data awal yaitu Bumil (${bAwal.bumil} Porsi) + Busui (${bAwal.busui} Porsi) + Balita (${bAwal.balita} Porsi) = ${totalAwal} Porsi. Namun hanya terdistribusi sejumlah ${totalRill} Porsi, dikarenakan adanya penyesuaian dengan jadwal Posyandu tersebut dengan rincian yang tidak menerima yaitu ${rincianStr} = ${totalSelisih} Porsi`;
            } else {
                teks = `- ${nama}, dengan data awal yaitu Siswa (${bAwal.siswa} Porsi) + Guru (${bAwal.guru} Porsi) + Tendik (${bAwal.tendik} Porsi) = ${totalAwal} Porsi. Namun hanya terdistribusi sejumlah ${totalRill} Porsi, dikarenakan adanya penyesuaian dengan jadwal Sekolah tersebut dengan rincian yang tidak menerima yaitu ${rincianStr} = ${totalSelisih} Porsi`;
            }

            results.push({
                nama,
                isPosyandu,
                isFullTidakMenerima: false,
                totalAwal,
                totalRill,
                totalSelisih,
                tidakMenerima,
                rincianStr,
                teks,
            });
        }
    });

    return results;
});

// Tambahan Porsi Diluar Jumlah Penerima Manfaat (Uji Organoleptik & Sampel)
const porsiTambahanData = computed(() => {
    const raw = props.workOrder?.porsi_tambahan;
    if (!raw) {
        const kpmCount = kelompokMenerima.value.length || 0;
        const organoleptik = kpmCount * 1;
        const sampel = 2;
        const buffer = 12;
        return {
            organoleptik,
            sampel,
            buffer,
            total: organoleptik + sampel + buffer,
        };
    }
    const pt = typeof raw === "string" ? JSON.parse(raw) : raw;
    const organoleptik = Number(
        pt.organoleptik?.total ??
        (Number(pt.organoleptik?.pk || 0) + Number(pt.organoleptik?.pb || 0))
    ) || 0;
    const sampel = Number(
        pt.sampel?.total ??
        (Number(pt.sampel?.pk || 0) + Number(pt.sampel?.pb || 0))
    ) || 0;
    const buffer = Number(
        pt.buffer?.total ??
        (Number(pt.buffer?.pk || 0) + Number(pt.buffer?.pb || 0))
    ) || 0;
    const total = Number(
        pt.total ??
        (Number(pt.total_pk || 0) + Number(pt.total_pb || 0)) ??
        (organoleptik + sampel + buffer)
    ) || (organoleptik + sampel + buffer);

    return {
        organoleptik,
        sampel,
        buffer,
        total,
    };
});

const totalProduksiHarian = computed(() => {
    return totalPorsiKeseluruhan.value + porsiTambahanData.value.total;
});

function buildKelompokMenuGroups(k) {
    const menus = woMenusList.value;
    if (!menus || menus.length <= 1) return [];
    const rincian = getValidRincian(k);
    const groupsMap = {};
    const addEntry = (mk, subName, porsi) => {
        const key = mk || "menu_1";
        const mv = menus.find((m) => (m.menu_key || "menu_1") === key) || menus[0];
        if (!groupsMap[key]) {
            groupsMap[key] = {
                menu_key: key,
                label: mv?.label || "Menu 1",
                nama_menu: mv?.nama_menu || "-",
                sub_kategoris: [],
                totalPorsi: 0,
            };
        }
        if (subName) {
            groupsMap[key].sub_kategoris.push({ name: subName, porsi });
        }
        groupsMap[key].totalPorsi += porsi;
    };

    if (Array.isArray(rincian) && rincian.length > 0) {
        rincian.forEach((r) => {
            const tot = Number(r.total ?? (Number(r.jumlah_laki_laki || 0) + Number(r.jumlah_perempuan || 0))) || 0;
            if (tot <= 0) return;
            addEntry(r.menu_key || k.menu_key || "menu_1", r.sub_kategori || "", tot);
        });
    } else {
        const tot = Number(k.total_penerima) || (Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0) + Number(k.porsi_besar ?? k.total_porsi_besar ?? 0));
        if (tot > 0) {
            addEntry(k.menu_key || "menu_1", "", tot);
        }
    }
    return Object.values(groupsMap);
}

// Menu MBG & Kandungan Gizi (mendukung > 1 menu dalam 1 WO)
const woMenusList = computed(() => {
    const wo = props.workOrder || {};
    if (Array.isArray(wo.menus) && wo.menus.length > 0) return wo.menus;
    if (wo.catatan && typeof wo.catatan === "object" && Array.isArray(wo.catatan.menus)) {
        return wo.catatan.menus;
    }
    return [];
});

const subMenuNormalList = computed(() => {
    const wo = props.workOrder || {};
    if (woMenusList.value.length > 1) {
        const merged = [];
        woMenusList.value.forEach((mv, idx) => {
            const label = mv.label || `Menu ${idx + 1}`;
            const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
            if (subs.length > 0) {
                subs.forEach((s) => merged.push(`[${label}] ${s}`));
            } else if (mv.nama_menu) {
                merged.push(`[${label}] ${mv.nama_menu}`);
            }
        });
        if (merged.length > 0) return merged;
    }
    if (Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0) {
        return wo.sub_menus.filter(Boolean);
    }
    const items = [
        wo.sub_menu_1,
        wo.sub_menu_2,
        wo.sub_menu_3,
        wo.sub_menu_4,
        wo.sub_menu_5,
    ].filter(Boolean);
    return items.length > 0
        ? items
        : wo.nama_menu
          ? [wo.nama_menu]
          : ["Nasi Putih", "Lauk Utama", "Lauk Pendamping", "Sayur", "Buah"];
});

const menuNormalText = computed(() => {
    if (woMenusList.value.length > 1) {
        return woMenusList.value
            .map((mv, idx) => {
                const label = mv.label || `Menu ${idx + 1}`;
                const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
                return `${label}: ${subs.length > 0 ? subs.join(", ") : (mv.nama_menu || "-")}`;
            })
            .join(" | ");
    }
    const raw = (props.workOrder?.nama_menu || "").trim();
    const subs = subMenuNormalList.value || [];
    if (subs.length > 1) {
        return subs.join(", ");
    }
    return raw || subs[0] || "-";
});

const posterRecipientSummary = computed(() => {
    const groupNames = [
        ...sekolahList.value.map((s) => s.nama),
        ...posyanduList.value.map((p) => p.nama),
    ].filter(Boolean);

    let tkPaud = 0;
    let sdMi = 0;
    let smpMts = 0;
    let smaMa = 0;
    let posyandu3B = 0;

    kelompokMenerima.value.forEach((k) => {
        const kel = k.kelompok || {};
        const katRaw = `${k.kategori || kel.kategori || ""} ${k.nama_kelompok || kel.nama_kelompok || ""}`.toLowerCase();
        const rincian = getValidRincian(k);
        const totFromRincian = Array.isArray(rincian)
            ? rincian.reduce((sum, r) => {
                  if (r.is_menerima === false) return sum;
                  const t =
                      Number(
                          r.total ??
                              Number(r.jumlah_laki_laki || 0) +
                                  Number(r.jumlah_perempuan || 0),
                      ) || 0;
                  return sum + t;
              }, 0)
            : 0;
        const tot = Number(k.total_penerima ?? totFromRincian) || totFromRincian || 0;

        if (
            katRaw.includes("posyandu") ||
            katRaw.includes("3b") ||
            katRaw.includes("bumil") ||
            katRaw.includes("busui") ||
            katRaw.includes("balita")
        ) {
            posyandu3B += tot;
        } else if (
            /\b(paud|tk|ra|kb|tpa|sps)\b/.test(katRaw) ||
            katRaw.includes("kanak")
        ) {
            tkPaud += tot;
        } else if (/\b(sd|sdn|sdit|sdi|mi|min|mis)\b/.test(katRaw) || katRaw.includes("sekolah dasar")) {
            sdMi += tot;
        } else if (/\b(smp|smpn|smpit|mts|sltp)\b/.test(katRaw)) {
            smpMts += tot;
        } else if (
            /\b(sma|sman|smk|smkn|ma|man|mas|slta|pesantren|pondok|pkbm)\b/.test(katRaw)
        ) {
            smaMa += tot;
        } else {
            sdMi += tot;
        }
    });

    return {
        groupNames,
        tkPaud,
        sdMi,
        smpMts,
        smaMa,
        posyandu3B,
    };
});

const isMenuDesignModalOpen = ref(false);
function openMenuDesignModal() {
    isMenuDesignModalOpen.value = true;
}

function hasNutrisi(gizi) {
    if (!gizi || typeof gizi !== "object") return false;
    const e = Math.abs(Number(gizi.energi ?? gizi.energy ?? gizi.energi_pk ?? gizi.energi_pb ?? 0) || 0);
    const p = Math.abs(Number(gizi.protein ?? gizi.prot ?? gizi.protein_pk ?? gizi.protein_pb ?? gizi.prot_pk ?? gizi.prot_pb ?? 0) || 0);
    const l = Math.abs(Number(gizi.lemak ?? gizi.lmk ?? gizi.lemak_pk ?? gizi.lemak_pb ?? gizi.lmk_pk ?? gizi.lmk_pb ?? 0) || 0);
    const k = Math.abs(Number(gizi.karbohidrat ?? gizi.karbo ?? gizi.karbohidrat_pk ?? gizi.karbohidrat_pb ?? gizi.karbo_pk ?? gizi.karbo_pb ?? 0) || 0);
    const s = Math.abs(Number(gizi.serat ?? gizi.serat_pk ?? gizi.serat_pb ?? 0) || 0);
    return (
        e > 0.001 ||
        p > 0.001 ||
        l > 0.001 ||
        k > 0.001 ||
        s > 0.001
    );
}

function matchAllergyKey(objKey, targetKey) {
    if (!objKey || !targetKey) return false;
    const cleanObj = String(objKey)
        .toLowerCase()
        .replace(/[^a-z0-9]/g, "");
    const cleanTarget = String(targetKey)
        .toLowerCase()
        .replace(/[^a-z0-9]/g, "");
    return (
        cleanObj === cleanTarget ||
        cleanObj.includes(cleanTarget) ||
        cleanTarget.includes(cleanObj)
    );
}

const akgPK = computed(() => {
    let raw = props.workOrder?.akg_pk;
    if (typeof raw === "string") {
        try {
            raw = JSON.parse(raw);
        } catch {
            raw = {};
        }
    }
    const wo = props.workOrder || {};
    return {
        energi: Number(raw?.energi ?? raw?.energy ?? wo.energi_pk ?? 0) || 0,
        protein: Number(raw?.protein ?? raw?.prot ?? wo.protein_pk ?? 0) || 0,
        lemak: Number(raw?.lemak ?? raw?.lmk ?? wo.lemak_pk ?? 0) || 0,
        karbohidrat: Number(raw?.karbohidrat ?? raw?.karbo ?? wo.karbo_pk ?? 0) || 0,
        serat: Number(raw?.serat ?? wo.serat_pk ?? 0) || 0,
    };
});

const akgPB = computed(() => {
    let raw = props.workOrder?.akg_pb;
    if (typeof raw === "string") {
        try {
            raw = JSON.parse(raw);
        } catch {
            raw = {};
        }
    }
    const wo = props.workOrder || {};
    return {
        energi: Number(raw?.energi ?? raw?.energy ?? wo.energi_pb ?? 0) || 0,
        protein: Number(raw?.protein ?? raw?.prot ?? wo.protein_pb ?? 0) || 0,
        lemak: Number(raw?.lemak ?? raw?.lmk ?? wo.lemak_pb ?? 0) || 0,
        karbohidrat: Number(raw?.karbohidrat ?? raw?.karbo ?? wo.karbo_pb ?? 0) || 0,
        serat: Number(raw?.serat ?? wo.serat_pb ?? 0) || 0,
    };
});

const hasNormalPK = computed(() => hasNutrisi(akgPK.value));
const hasNormalPB = computed(() => hasNutrisi(akgPB.value));

function extractCleanJenis(val) {
    if (!val) return "";
    if (typeof val === "object" && val !== null) {
        return String(val.value || val.label || "").trim();
    }
    const str = String(val).trim();
    if (str.startsWith("{") && str.endsWith("}")) {
        try {
            const parsed = JSON.parse(str);
            return String(parsed.value || parsed.label || "").trim();
        } catch {
            return str;
        }
    }
    return str;
}

function buildVarianAlergiForSource(subAlergi, items, rawAkgAlergi, baseItems) {
    const alergiMap = {};

    if (Array.isArray(subAlergi)) {
        subAlergi.forEach((al) => {
            if (!al) return;
            const j = extractCleanJenis(al.jenis_alergi);
            if (!j) return;
            if (!alergiMap[j]) alergiMap[j] = { jenis: j, pengganti: {} };
            const key = al.sub_menu_key || "sub_menu_2";
            const penggantiStr =
                typeof al.menu_pengganti === "object" && al.menu_pengganti !== null
                    ? al.menu_pengganti?.nama || al.menu_pengganti?.nama_menu || ""
                    : String(al.menu_pengganti || al.nama || al.nama_menu || "-");
            alergiMap[j].pengganti[key] = penggantiStr || "-";
        });
    } else if (subAlergi && typeof subAlergi === "object") {
        Object.entries(subAlergi).forEach(([key, list]) => {
            if (Array.isArray(list)) {
                list.forEach((al) => {
                    if (!al) return;
                    const j = extractCleanJenis(al.jenis_alergi);
                    if (!j) return;
                    if (!alergiMap[j]) alergiMap[j] = { jenis: j, pengganti: {} };
                    const penggantiStr =
                        typeof al.menu_pengganti === "object" && al.menu_pengganti !== null
                            ? al.menu_pengganti?.nama || al.menu_pengganti?.nama_menu || ""
                            : String(al.menu_pengganti || al.nama || al.nama_menu || "-");
                    alergiMap[j].pengganti[key] = penggantiStr || "-";
                });
            }
        });
    }

    (items || []).forEach((it) => {
        if (it.tipe_porsi === "alergi") {
            const j = extractCleanJenis(it.jenis_alergi);
            if (j) {
                if (!alergiMap[j]) alergiMap[j] = { jenis: j, pengganti: {} };
                const key = it.sub_menu_key || "sub_menu_2";
                if (it.nama_sub_menu && !alergiMap[j].pengganti[key]) {
                    alergiMap[j].pengganti[key] = it.nama_sub_menu;
                }
            }
        }
    });

    let safeAkgAlergi = rawAkgAlergi;
    if (typeof safeAkgAlergi === "string") {
        try {
            safeAkgAlergi = JSON.parse(safeAkgAlergi);
        } catch {
            safeAkgAlergi = {};
        }
    }
    safeAkgAlergi = safeAkgAlergi && typeof safeAkgAlergi === "object" ? safeAkgAlergi : {};

    if (Object.keys(safeAkgAlergi).length > 0) {
        Object.keys(safeAkgAlergi).forEach((k) => {
            const j = extractCleanJenis(k);
            if (j && !alergiMap[j]) {
                const data = safeAkgAlergi[k];
                const pkEnergi = Number(data?.akg_pk?.energi ?? data?.pk?.energi ?? 0);
                const pbEnergi = Number(data?.akg_pb?.energi ?? data?.pb?.energi ?? 0);
                const pkProtein = Number(data?.akg_pk?.protein ?? data?.pk?.protein ?? 0);
                const pbProtein = Number(data?.akg_pb?.protein ?? data?.pb?.protein ?? 0);
                if (pkEnergi > 0 || pbEnergi > 0 || pkProtein > 0 || pbProtein > 0) {
                    alergiMap[j] = { jenis: j, pengganti: {} };
                }
            }
        });
    }

    return Object.values(alergiMap)
        .map((al) => {
            const menuList = (baseItems || [])
                .map((baseName, idx) => {
                    const subKey = `sub_menu_${idx + 1}`;
                    return al.pengganti[subKey] || baseName || "";
                })
                .filter(Boolean);

            let tempPK = null;
            let tempPB = null;

            let specificAkg = safeAkgAlergi[al.jenis];
            if (!specificAkg) {
                const found = Object.entries(safeAkgAlergi).find(([k]) =>
                    matchAllergyKey(k, al.jenis),
                );
                if (found) specificAkg = found[1];
            }

            if (typeof specificAkg === "string") {
                try {
                    specificAkg = JSON.parse(specificAkg);
                } catch {
                    specificAkg = null;
                }
            }

            if (specificAkg && typeof specificAkg === "object") {
                const rawPK =
                    specificAkg.pk !== undefined
                        ? specificAkg.pk
                        : specificAkg.akg_pk !== undefined
                          ? specificAkg.akg_pk
                          : specificAkg.energi_pk !== undefined
                            ? specificAkg
                            : null;
                const rawPB =
                    specificAkg.pb !== undefined
                        ? specificAkg.pb
                        : specificAkg.akg_pb !== undefined
                          ? specificAkg.akg_pb
                          : specificAkg.energi_pb !== undefined
                            ? specificAkg
                            : null;

                if (rawPK && typeof rawPK === "object") {
                    tempPK = {
                        energi: Number(rawPK.energi ?? rawPK.energy ?? rawPK.energi_pk ?? 0) || 0,
                        protein: Number(rawPK.protein ?? rawPK.prot ?? rawPK.protein_pk ?? rawPK.prot_pk ?? 0) || 0,
                        lemak: Number(rawPK.lemak ?? rawPK.lmk ?? rawPK.lemak_pk ?? rawPK.lmk_pk ?? 0) || 0,
                        karbohidrat: Number(rawPK.karbohidrat ?? rawPK.karbo ?? rawPK.karbohidrat_pk ?? rawPK.karbo_pk ?? 0) || 0,
                        serat: Number(rawPK.serat ?? rawPK.serat_pk ?? 0) || 0,
                    };
                }

                if (rawPB && typeof rawPB === "object") {
                    tempPB = {
                        energi: Number(rawPB.energi ?? rawPB.energy ?? rawPB.energi_pb ?? 0) || 0,
                        protein: Number(rawPB.protein ?? rawPB.prot ?? rawPB.protein_pb ?? rawPB.prot_pb ?? 0) || 0,
                        lemak: Number(rawPB.lemak ?? rawPB.lmk ?? rawPB.lemak_pb ?? rawPB.lmk_pb ?? 0) || 0,
                        karbohidrat: Number(rawPB.karbohidrat ?? rawPB.karbo ?? rawPB.karbohidrat_pb ?? rawPB.karbo_pb ?? 0) || 0,
                        serat: Number(rawPB.serat ?? rawPB.serat_pb ?? 0) || 0,
                    };
                }
            }

            const hasPK = hasNutrisi(tempPK);
            const hasPB = hasNutrisi(tempPB);

            return {
                jenis: al.jenis,
                menuList: menuList.length > 0 ? menuList : baseItems,
                akgPK: tempPK || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                akgPB: tempPB || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                hasPK,
                hasPB,
            };
        })
        .filter((al) => al.hasPK || al.hasPB);
}

// Menu Normal per menu (dipisah bila > 1 menu dalam 1 WO)
const normalMenusPerMenu = computed(() => {
    const wo = props.workOrder;
    if (!wo) return [];
    if (woMenusList.value.length > 1) {
        return woMenusList.value.map((mv, idx) => {
            const mKey = mv.menu_key || `menu_${idx + 1}`;
            const label = mv.label || `Menu ${idx + 1}`;
            const namaMenu = mv.nama_menu || label;
            const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
            const menuSubs = subs.length > 0 ? subs : [namaMenu];
            const mAkgPk = mv.akg_pk || akgPK.value;
            const mAkgPb = mv.akg_pb || akgPB.value;
            const pk = Number(mv.total_pk || 0) > 0 || (mv.total_pk === undefined && hasNormalPK.value);
            const pb = Number(mv.total_pb || 0) > 0 || (mv.total_pb === undefined && hasNormalPB.value);
            return {
                menuKey: mKey,
                label,
                namaMenu,
                subMenus: menuSubs,
                akgPK: mAkgPk,
                akgPB: mAkgPb,
                hasPK: pk && hasNutrisi(mAkgPk),
                hasPB: pb && hasNutrisi(mAkgPb),
            };
        });
    }
    return [
        {
            menuKey: "menu_1",
            label: "Menu 1",
            namaMenu: wo.nama_menu || subMenuNormalList.value.join(", "),
            subMenus: subMenuNormalList.value,
            akgPK: akgPK.value,
            akgPB: akgPB.value,
            hasPK: hasNormalPK.value,
            hasPB: hasNormalPB.value,
        },
    ];
});

// Varian Khusus Alergi (mendukung multi-menu per menu_key)
const varianAlergiList = computed(() => {
    const wo = props.workOrder;
    if (!wo) return [];
    if (woMenusList.value.length > 1) {
        const list = [];
        woMenusList.value.forEach((mv, idx) => {
            const mKey = mv.menu_key || `menu_${idx + 1}`;
            const mLabel = mv.label || `Menu ${idx + 1}`;
            const mNama = mv.nama_menu || mLabel;
            const mSubs =
                Array.isArray(mv.sub_menus) && mv.sub_menus.filter(Boolean).length > 0
                    ? mv.sub_menus.filter(Boolean)
                    : [mNama];
            const menuItems = (wo.items || []).filter(
                (it) => (it.menu_key || "menu_1") === mKey,
            );
            const menuAllergies = buildVarianAlergiForSource(
                mv.sub_menu_alergi || (idx === 0 ? wo.sub_menu_alergi : {}) || {},
                menuItems,
                mv.akg_alergi || (idx === 0 ? wo.akg_alergi : {}) || {},
                mSubs,
            );
            menuAllergies.forEach((al) => {
                list.push({
                    ...al,
                    menuKey: mKey,
                    menuLabel: mLabel,
                    menuNama: mNama,
                });
            });
        });
        if (list.length > 0) return list;
    }
    return buildVarianAlergiForSource(
        wo.sub_menu_alergi || {},
        wo.items || [],
        wo.akg_alergi,
        subMenuNormalList.value,
    ).map((al) => ({ ...al, menuKey: "menu_1", menuLabel: "", menuNama: "" }));
});

// Generator Narasi Teks Otomatis Persis Format yang Diminta
const defaultNarasiText = computed(() => {
    if (!props.workOrder) {
        return "";
    }

    const tglIndo = formatTanggalIndo(
        props.selectedDate || props.workOrder?.tanggal_distribusi,
    );

    let lines = [];
    lines.push(
        `*LAPORAN HARIAN PENYALURAN MBG ${namaSppgUpper.value} ${namaYayasanUpper.value}*`,
    );
    lines.push(``);
    lines.push(``);
    lines.push(
        `Mohon ijin melaporkan kegiatan *${namaSppgDb.value}* *${namaYayasanDb.value}* pada hari *${tglIndo}* sebagai berikut:`,
    );
    lines.push(``);
    lines.push(`*${namaYayasanUpper.value}*`);
    lines.push(`- Nama SPPG: ${namaSppgDb.value}`);
    lines.push(`- ID SPPG: ${idSppg.value}`);
    lines.push(`- Alamat SPPG: ${alamatSppg.value}`);
    lines.push(`- Nama Kepala SPPG: ${namaKepalaSppg.value}`);
    lines.push(``);

    // 1. Waktu Kegiatan Operasional
    lines.push(`*1. Waktu Kegiatan Operasional*`);
    jadwalOperasionalList.value.forEach((j) => {
        lines.push(`- Pukul ${j.mulai} s.d ${j.selesai} ${j.nama}`);
    });
    lines.push(``);

    // 2. Rincian Pembagian Penyaluran MBG Kepada Penerima Manfaat
    lines.push(
        `*2. Rincian Pembagian Penyaluran MBG Kepada Penerima Manfaat*`,
    );
    lines.push(
        `Terdapat sebanyak ${totalPorsiKeseluruhan.value} porsi dengan rincian sebagai berikut:`,
    );
    lines.push(``);

    lines.push(
        `*Sekolah: ${sekolahList.value.length} Sekolah dengan ${totalPorsiSekolah.value} Porsi*`,
    );
    if (sekolahList.value.length > 0) {
        sekolahList.value.forEach((s) => {
            lines.push(
                `- ${s.nama} (Siswa: ${s.siswa} + Guru: ${s.guru} + Tendik: ${s.tendik} = ${s.totalPorsi} Porsi)`,
            );
        });
    } else {
        lines.push(`- Tidak ada jadwal pendistribusian ke Sekolah`);
    }
    lines.push(``);

    lines.push(
        `*Posyandu 3B (Bumil, Busui, Balita): ${posyanduList.value.length} Posyandu dengan ${totalPorsiPosyandu.value} Porsi*`,
    );
    if (posyanduList.value.length > 0) {
        posyanduList.value.forEach((p) => {
            lines.push(
                `- ${p.nama} (Bumil: ${p.bumil} + Busui: ${p.busui} + Balita: ${p.balita} = ${p.totalPorsi} Porsi)`,
            );
        });
    } else {
        lines.push(`- Tidak ada jadwal pendistribusian ke Posyandu 3B`);
    }
    lines.push(``);

    // 3. Selisih Jumlah Penerima Manfaat Yang Ditetapkan dengan Jumlah Terdistribusi
    lines.push(
        `*3. Selisih Jumlah Penerima Manfaat Yang Ditetapkan dengan Jumlah Terdistribusi*`,
    );
    if (selisihPenerimaManfaatList.value.length > 0) {
        selisihPenerimaManfaatList.value.forEach((s) => {
            lines.push(s.teks);
        });
    } else {
        lines.push(`- Nihil`);
    }
    lines.push(``);

    // 4. Tambahan Porsi Diluar Jumlah Penerima Manfaat
    lines.push(`*4. Tambahan Porsi Diluar Jumlah Penerima Manfaat*`);
    lines.push(
        `Terdapat tambahan porsi sebanyak ${porsiTambahanData.value.total} porsi diantaranya: `,
    );
    lines.push(
        `- Uji Organoleptik (Dibagi untuk masing-masing Kelompok Penerima Manfaat): ${porsiTambahanData.value.organoleptik} Porsi`,
    );
    lines.push(
        `- Sampel Makanan (Diamankan pada Suhu Dingin dan Suhu Ruang di SPPG): ${porsiTambahanData.value.sampel} Porsi`,
    );
    lines.push(
        `- Buffer Produksi (Cadangan jika terdapat kendala pada paket MBG yang terdistribusikan): ${porsiTambahanData.value.buffer} Porsi`,
    );
    lines.push(``);

    // 5. Total Produksi Harian
    lines.push(`*5. Total Produksi Harian*`);
    lines.push(
        `Terdapat total porsi yang diproduksi sebanyak ${totalProduksiHarian.value} porsi diantaranya: `,
    );
    lines.push(
        `- Porsi PM Rill Sesuai KPM: ${totalPorsiKeseluruhan.value} Porsi`,
    );
    lines.push(
        `- Porsi Tambahan: Uji Organoleptik (${porsiTambahanData.value.organoleptik} Porsi) + Sampel Makanan (${porsiTambahanData.value.sampel} Porsi) + Buffer Produksi (${porsiTambahanData.value.buffer} Porsi) = ${porsiTambahanData.value.total} Porsi`,
    );
    lines.push(``);

    // 6. Menu MBG Sekolah dan 3B (Bumil, Busui, Balita)
    const hasPosyandu = posyanduList.value.length > 0;
    const judulMenu = hasPosyandu
        ? `*6. Menu MBG Sekolah dan 3B (Bumil, Busui, Balita)*`
        : `*6. Menu MBG Sekolah*`;
    lines.push(judulMenu);
    lines.push(``);

    if (woMenusList.value.length > 1) {
        woMenusList.value.forEach((mv, mIdx) => {
            if (mIdx > 0) lines.push(``);
            const mKey = mv.menu_key || `menu_${mIdx + 1}`;
            const mLabel = mv.label || `Menu ${mIdx + 1}`;
            const mName = mv.nama_menu || "-";
            const mSubs = Array.isArray(mv.sub_menus) && mv.sub_menus.filter(Boolean).length > 0
                ? mv.sub_menus.filter(Boolean)
                : [mName];
            const mAkgPk = mv.akg_pk || akgPK.value;
            const mAkgPb = mv.akg_pb || akgPB.value;
            const showPk = Number(mv.total_pk || 0) > 0 || (mv.total_pk === undefined && hasNormalPK.value);
            const showPb = Number(mv.total_pb || 0) > 0 || (mv.total_pb === undefined && hasNormalPB.value);

            // Daftar KPM penerima menu ini
            const penerimaList = [];
            [...sekolahList.value, ...posyanduList.value].forEach((kItem) => {
                const matched = (kItem.menuGroups || []).find((g) => g.menu_key === mKey);
                if (matched) {
                    if ((kItem.menuGroups || []).length > 1 && matched.sub_kategoris.length > 0) {
                        const subsStr = matched.sub_kategoris.map((sc) => `${sc.name}: ${sc.porsi}`).join(", ");
                        penerimaList.push(`${kItem.nama} [${subsStr}] (${matched.totalPorsi} Porsi)`);
                    } else {
                        penerimaList.push(`${kItem.nama} (${matched.totalPorsi} Porsi)`);
                    }
                }
            });

            lines.push(`*${mLabel}: ${mName}*`);
            if (penerimaList.length > 0) {
                lines.push(`Penerima: ${penerimaList.join("; ")}`);
                lines.push(``);
            }

            if (showPk) {
                lines.push(`*${mLabel} Porsi Kecil:*`);
                mSubs.forEach((sm) => {
                    lines.push(`- ${sm}`);
                });
                lines.push(`*Kandungan Gizi ${mLabel} Porsi Kecil:*`);
                lines.push(`- Energi: ${mAkgPk.energi || 0} Kkal`);
                lines.push(`- Protein: ${mAkgPk.protein || 0} gr`);
                lines.push(`- Lemak: ${mAkgPk.lemak || 0} gr`);
                lines.push(`- Karbohidrat: ${mAkgPk.karbohidrat || 0} gr`);
                lines.push(`- Serat: ${mAkgPk.serat || 0} gr`);
            }

            if (showPb) {
                if (showPk) lines.push(``);
                lines.push(`*${mLabel} Porsi Besar:*`);
                mSubs.forEach((sm) => {
                    lines.push(`- ${sm}`);
                });
                lines.push(`*Kandungan Gizi ${mLabel} Porsi Besar:*`);
                lines.push(`- Energi: ${mAkgPb.energi || 0} Kkal`);
                lines.push(`- Protein: ${mAkgPb.protein || 0} gr`);
                lines.push(`- Lemak: ${mAkgPb.lemak || 0} gr`);
                lines.push(`- Karbohidrat: ${mAkgPb.karbohidrat || 0} gr`);
                lines.push(`- Serat: ${mAkgPb.serat || 0} gr`);
            }

            // Varian Alergi Khusus untuk Menu Ini
            const menuAllergies = buildVarianAlergiForSource(
                mv.sub_menu_alergi || {},
                (props.workOrder?.items || []).filter((it) => (it.menu_key || "menu_1") === mKey),
                mv.akg_alergi || props.workOrder?.akg_alergi || {},
                mSubs,
            );
            if (menuAllergies.length > 0) {
                menuAllergies.forEach((al) => {
                    lines.push(``);
                    lines.push(`*Porsi Menu Alergi ${al.jenis} (${mLabel}):*`);
                    if (al.hasPK) {
                        lines.push(`*${mLabel} Alergi ${al.jenis} Porsi Kecil:*`);
                        al.menuList.forEach((sm) => {
                            lines.push(`- ${sm}`);
                        });
                        lines.push(`*Kandungan Gizi ${mLabel} Alergi ${al.jenis} Porsi Kecil:*`);
                        lines.push(`- Energi: ${al.akgPK.energi || 0} Kkal`);
                        lines.push(`- Protein: ${al.akgPK.protein || 0} gr`);
                        lines.push(`- Lemak: ${al.akgPK.lemak || 0} gr`);
                        lines.push(`- Karbohidrat: ${al.akgPK.karbohidrat || 0} gr`);
                        lines.push(`- Serat: ${al.akgPK.serat || 0} gr`);
                    }
                    if (al.hasPB) {
                        if (al.hasPK) lines.push(``);
                        lines.push(`*${mLabel} Alergi ${al.jenis} Porsi Besar:*`);
                        al.menuList.forEach((sm) => {
                            lines.push(`- ${sm}`);
                        });
                        lines.push(`*Kandungan Gizi ${mLabel} Alergi ${al.jenis} Porsi Besar:*`);
                        lines.push(`- Energi: ${al.akgPB.energi || 0} Kkal`);
                        lines.push(`- Protein: ${al.akgPB.protein || 0} gr`);
                        lines.push(`- Lemak: ${al.akgPB.lemak || 0} gr`);
                        lines.push(`- Karbohidrat: ${al.akgPB.karbohidrat || 0} gr`);
                        lines.push(`- Serat: ${al.akgPB.serat || 0} gr`);
                    }
                });
            }
        });
    } else if (hasNormalPK.value || hasNormalPB.value) {
        lines.push(`*Porsi Menu Normal*`);

        if (hasNormalPK.value) {
            lines.push(`*Menu Normal Porsi Kecil:*`);
            subMenuNormalList.value.forEach((sm) => {
                lines.push(`- ${sm}`);
            });
            lines.push(`*Kandungan Gizi Menu Normal Porsi Kecil:*`);
            lines.push(`- Energi: ${akgPK.value.energi || 0} Kkal`);
            lines.push(`- Protein: ${akgPK.value.protein || 0} gr`);
            lines.push(`- Lemak: ${akgPK.value.lemak || 0} gr`);
            lines.push(`- Karbohidrat: ${akgPK.value.karbohidrat || 0} gr`);
            lines.push(`- Serat: ${akgPK.value.serat || 0} gr`);
        }

        if (hasNormalPB.value) {
            if (hasNormalPK.value) {
                lines.push(``);
            }
            lines.push(`*Menu Normal Porsi Besar:*`);
            subMenuNormalList.value.forEach((sm) => {
                lines.push(`- ${sm}`);
            });
            lines.push(`*Kandungan Gizi Menu Normal Porsi Besar:*`);
            lines.push(`- Energi: ${akgPB.value.energi || 0} Kkal`);
            lines.push(`- Protein: ${akgPB.value.protein || 0} gr`);
            lines.push(`- Lemak: ${akgPB.value.lemak || 0} gr`);
            lines.push(`- Karbohidrat: ${akgPB.value.karbohidrat || 0} gr`);
            lines.push(`- Serat: ${akgPB.value.serat || 0} gr`);
        }
    }

    // Porsi Menu Alergi Jika Ada (hanya untuk mode 1 menu; untuk >1 menu sudah dijabarkan di masing-masing menu)
    if (woMenusList.value.length <= 1 && varianAlergiList.value.length > 0) {
        varianAlergiList.value.forEach((al) => {
            if (
                hasNormalPK.value ||
                hasNormalPB.value ||
                lines[lines.length - 1] !== ""
            ) {
                lines.push(``);
            }
            lines.push(`*Porsi Menu Alergi ${al.jenis}*`);

            if (al.hasPK) {
                lines.push(`*Menu Alergi ${al.jenis} Porsi Kecil:*`);
                al.menuList.forEach((sm) => {
                    lines.push(`- ${sm}`);
                });
                lines.push(
                    `*Kandungan Gizi Menu Alergi ${al.jenis} Porsi Kecil:*`,
                );
                lines.push(`- Energi: ${al.akgPK.energi || 0} Kkal`);
                lines.push(`- Protein: ${al.akgPK.protein || 0} gr`);
                lines.push(`- Lemak: ${al.akgPK.lemak || 0} gr`);
                lines.push(
                    `- Karbohidrat: ${al.akgPK.karbohidrat || 0} gr`,
                );
                lines.push(`- Serat: ${al.akgPK.serat || 0} gr`);
            }

            if (al.hasPB) {
                if (al.hasPK) {
                    lines.push(``);
                }
                lines.push(`*Menu Alergi ${al.jenis} Porsi Besar:*`);
                al.menuList.forEach((sm) => {
                    lines.push(`- ${sm}`);
                });
                lines.push(
                    `*Kandungan Gizi Menu Alergi ${al.jenis} Porsi Besar:*`,
                );
                lines.push(`- Energi: ${al.akgPB.energi || 0} Kkal`);
                lines.push(`- Protein: ${al.akgPB.protein || 0} gr`);
                lines.push(`- Lemak: ${al.akgPB.lemak || 0} gr`);
                lines.push(
                    `- Karbohidrat: ${al.akgPB.karbohidrat || 0} gr`,
                );
                lines.push(`- Serat: ${al.akgPB.serat || 0} gr`);
            }
        });
    }

    if (
        !hasNormalPK.value &&
        !hasNormalPB.value &&
        varianAlergiList.value.length === 0
    ) {
        lines.push(`- Nihil`);
    }

    lines.push(``);
    lines.push(`*7. Kejadian Menonjol: Nihil*`);
    lines.push(``);
    lines.push(`*Demikian UMP*`);

    return lines.join("\n");
});

// Narasi laporan selalu mengikuti data Work Order tanggal terpilih (edit melalui Rancang Menu)
const activeNarasiText = computed(() => defaultNarasiText.value);

function openWorkOrderInRancangMenu() {
    const wo = props.workOrder;
    const woDate = wo?.tanggal_distribusi
        ? String(wo.tanggal_distribusi).substring(0, 10)
        : "";
    const targetDate = woDate || props.selectedDate || "";

    if (!wo) {
        if (props.selectedDate) {
            router.visit(
                route("gizi.rancang-menu", {
                    tanggal: props.selectedDate,
                    from: "laporan-harian",
                    return_tanggal: props.selectedDate,
                }),
            );
        } else {
            router.visit(route("gizi.rancang-menu"));
        }
        return;
    }

    const targetId = wo.uuid || wo.id;
    let isManual = wo.metode_wo === "manual";
    if (!isManual && wo.catatan) {
        try {
            const parsedCatatan =
                typeof wo.catatan === "string"
                    ? JSON.parse(wo.catatan)
                    : wo.catatan;
            if (parsedCatatan?.metode_wo === "manual") {
                isManual = true;
            }
        } catch {}
    }

    if (isManual) {
        router.visit(
            route("gizi.rancang-menu-manual", {
                id: targetId,
                from: "laporan-harian",
                return_tanggal: targetDate,
            }),
        );
        return;
    }

    router.visit(
        route("gizi.rancang-menu", {
            id: targetId,
            step: "work_order",
            from: "laporan-harian",
            return_tanggal: targetDate,
        }),
    );
}

// Fitur Salin ke Clipboard
const isCopied = ref(false);
let copyTimeout = null;

async function copyToClipboard() {
    if (!props.workOrder || !activeNarasiText.value) return;
    try {
        await navigator.clipboard.writeText(activeNarasiText.value);
        isCopied.value = true;
        if (copyTimeout) clearTimeout(copyTimeout);
        copyTimeout = setTimeout(() => {
            isCopied.value = false;
        }, 2500);
    } catch {
        const textArea = document.createElement("textarea");
        textArea.value = activeNarasiText.value;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand("copy");
        document.body.removeChild(textArea);
        isCopied.value = true;
        if (copyTimeout) clearTimeout(copyTimeout);
        copyTimeout = setTimeout(() => {
            isCopied.value = false;
        }, 2500);
    }
}

const toast = useToast();
// Kirim ke WhatsApp (Narasi + Foto Dokumentasi bila tersedia)
const waShareModalOpen = ref(false);
const waSelectedUuids = ref([]);
const isPreparingWaShare = ref(false);
const copiedPhotoUuid = ref(null);
const copyingPhotoUuid = ref(null);

const canNativeShareFiles = computed(
    () =>
        typeof navigator !== "undefined" &&
        typeof navigator.canShare === "function" &&
        typeof navigator.share === "function",
);
const waAvailablePhotos = computed(
    () => localDokumentasiWorkOrder.value?.dokumentasi_files || [],
);
const waSelectedPhotos = computed(() =>
    waAvailablePhotos.value.filter((f) => waSelectedUuids.value.includes(f.uuid)),
);

function openWhatsAppTextOnly() {
    if (!props.workOrder || !activeNarasiText.value) return;
    const textEncoded = encodeURIComponent(activeNarasiText.value);
    const waUrl = `https://api.whatsapp.com/send?text=${textEncoded}`;
    window.open(waUrl, "_blank", "noopener,noreferrer");
}

function shareToWhatsApp() {
    if (!props.workOrder || !activeNarasiText.value) return;

    if (waAvailablePhotos.value.length === 0) {
        openWhatsAppTextOnly();
        return;
    }

    waSelectedUuids.value = waAvailablePhotos.value.map((f) => f.uuid);
    waShareModalOpen.value = true;
}

function toggleWaPhotoSelection(uuid) {
    const idx = waSelectedUuids.value.indexOf(uuid);
    if (idx === -1) {
        waSelectedUuids.value.push(uuid);
    } else {
        waSelectedUuids.value.splice(idx, 1);
    }
}

function selectAllWaPhotos() {
    waSelectedUuids.value = waAvailablePhotos.value.map((f) => f.uuid);
}

function clearAllWaPhotos() {
    waSelectedUuids.value = [];
}

async function fetchSelectedPhotoFiles() {
    const fileObjects = [];
    for (let idx = 0; idx < waSelectedPhotos.value.length; idx++) {
        const foto = waSelectedPhotos.value[idx];
        const res = await fetch(foto.stream_url, { credentials: "same-origin" });
        if (!res.ok) {
            throw new Error(`Gagal memuat foto "${foto.original_name}".`);
        }
        const blob = await res.blob();
        const ext = (foto.original_name?.split(".").pop() || "jpg").toLowerCase();
        const prefix = String(idx + 1).padStart(2, "0");
        const safeName = foto.original_name || `dokumentasi_${prefix}.${ext}`;
        fileObjects.push(
            new File([blob], safeName, {
                type: blob.type || foto.mime_type || "image/jpeg",
            }),
        );
    }
    return fileObjects;
}

async function shareViaWebShare() {
    if (isPreparingWaShare.value) return;
    if (waSelectedPhotos.value.length === 0) {
        openWhatsAppTextOnly();
        return;
    }

    isPreparingWaShare.value = true;

    try {
        await copyToClipboard();
        const fileObjects = await fetchSelectedPhotoFiles();
        if (
            canNativeShareFiles.value &&
            navigator.canShare({ files: fileObjects, text: activeNarasiText.value })
        ) {
            await navigator.share({
                files: fileObjects,
                text: activeNarasiText.value,
                title: `Laporan Harian MBG ${formatTanggalIndo(props.selectedDate)}`,
            });
            toast.success("Narasi dan foto dokumentasi berhasil dibagikan.");
            return;
        }
        toast.warning(
            "Browser desktop ini belum mendukung lampiran berkas langsung via menu Share OS. Gunakan tombol 'Unduh Foto & Buka WhatsApp' atau 'Salin Foto'."
        );
    } catch (err) {
        if (err?.name !== "AbortError") {
            toast.error(err?.message || "Gagal membagikan teks dan foto via Share OS.");
        }
    } finally {
        isPreparingWaShare.value = false;
    }
}

async function downloadPhotosAndOpenWhatsApp() {
    if (isPreparingWaShare.value) return;
    if (waSelectedPhotos.value.length === 0) {
        openWhatsAppTextOnly();
        return;
    }

    isPreparingWaShare.value = true;

    try {
        await copyToClipboard();

        for (let idx = 0; idx < waSelectedPhotos.value.length; idx++) {
            const foto = waSelectedPhotos.value[idx];
            const res = await fetch(foto.stream_url, {
                credentials: "same-origin",
            });
            if (!res.ok) continue;
            const blob = await res.blob();
            const url = URL.createObjectURL(blob);
            const a = document.createElement("a");
            const prefix = String(idx + 1).padStart(2, "0");
            a.href = url;
            a.download = `${prefix}_${foto.original_name || "dokumentasi.jpg"}`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => URL.revokeObjectURL(url), 4000);
            if (idx < waSelectedPhotos.value.length - 1) {
                await new Promise((r) => setTimeout(r, 150));
            }
        }

        openWhatsAppTextOnly();
        toast.success(`Narasi sudah otomatis terisi di WhatsApp (dan disalin ke clipboard), serta ${waSelectedPhotos.value.length} foto diunduh. Tinggal seret/lampirkan foto tersebut di chat WhatsApp!`);
    } catch (err) {
        toast.error(err?.message || "Gagal menyiapkan foto untuk WhatsApp.");
    } finally {
        isPreparingWaShare.value = false;
    }
}

async function copySinglePhotoToClipboard(foto) {
    if (copyingPhotoUuid.value) return;
    copyingPhotoUuid.value = foto.uuid;
    try {
        if (
            typeof navigator === "undefined" ||
            !navigator.clipboard?.write ||
            typeof ClipboardItem === "undefined"
        ) {
            throw new Error(
                "Browser Anda tidak mendukung salin gambar langsung ke clipboard.",
            );
        }
        const res = await fetch(foto.stream_url, { credentials: "same-origin" });
        if (!res.ok) {
            throw new Error(`Gagal memuat foto "${foto.original_name}".`);
        }
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const img = await new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => {
                URL.revokeObjectURL(url);
                resolve(image);
            };
            image.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error("Gagal memproses gambar untuk clipboard."));
            };
            image.src = url;
        });

        const canvas = document.createElement("canvas");
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(img, 0, 0);

        const pngBlob = await new Promise((resolve) =>
            canvas.toBlob((b) => resolve(b), "image/png"),
        );
        if (!pngBlob) {
            throw new Error("Gagal mengonversi gambar ke format clipboard.");
        }

        await navigator.clipboard.write([
            new ClipboardItem({ "image/png": pngBlob }),
        ]);
        copiedPhotoUuid.value = foto.uuid;
        toast.success(`Gambar "${foto.original_name}" disalin! Buka chat WhatsApp lalu tekan Ctrl+V untuk menempelkannya.`);
        setTimeout(() => {
            if (copiedPhotoUuid.value === foto.uuid) {
                copiedPhotoUuid.value = null;
            }
        }, 2500);
    } catch (err) {
        toast.error(err?.message || "Gagal menyalin gambar ke clipboard.");
    } finally {
        copyingPhotoUuid.value = null;
    }
}

// Unduh Teks Berkas .txt
function downloadTxtFile() {
    if (!props.workOrder || !activeNarasiText.value) return;
    const filename = `Laporan_Harian_MBG_${props.selectedDate || "hari_ini"}.txt`;
    const element = document.createElement("a");
    const file = new Blob([activeNarasiText.value], { type: "text/plain" });
    element.href = URL.createObjectURL(file);
    element.download = filename;
    document.body.appendChild(element);
    element.click();
    document.body.removeChild(element);
}

// =========================================================================
// FILTER WAKTU & DISTRIBUSI WO (REUSABLE PERIODDATEFILTERBAR)
// =========================================================================
const page = usePage();
const allPeriodes = computed(() => page?.props?.periodes || []);

function findPeriodeForDate(dateStr) {
    if (!dateStr || !allPeriodes.value || allPeriodes.value.length === 0) return null;
    return (
        allPeriodes.value.find((p) => {
            const s = String(p.tanggal_mulai || "").substring(0, 10);
            const e = String(p.tanggal_selesai || "").substring(0, 10);
            return dateStr >= s && dateStr <= e;
        }) || null
    );
}

// Inisialisasi awal ID periode: cari berdasarkan selectedDate, jika tidak ada cari dari WO terbaru
const initialPeriode =
    findPeriodeForDate(props.selectedDate) ||
    (props.calendarWorkOrders?.[0]?.tanggal
        ? findPeriodeForDate(props.calendarWorkOrders[0].tanggal)
        : null);

const filterStartDate = ref(
    props.selectedDate ||
        (initialPeriode?.tanggal_mulai
            ? String(initialPeriode.tanggal_mulai).substring(0, 10)
            : props.todayDate) ||
        "",
);
const filterEndDate = ref(
    props.selectedDate ||
        (initialPeriode?.tanggal_selesai
            ? String(initialPeriode.tanggal_selesai).substring(0, 10)
            : props.todayDate) ||
        "",
);
const filterMode = ref(
    props.selectedDate === props.todayDate ? "hari_ini" : "periode",
);
const filterPeriodeId = ref(initialPeriode ? String(initialPeriode.id) : "");
const filterIsAllTime = ref(false);

// Sinkronisasi jika props.selectedDate berubah dari luar/navigasi
watch(
    () => props.selectedDate,
    (newDate) => {
        if (!newDate) return;
        if (filterMode.value === "hari_ini" && newDate !== props.todayDate) {
            filterMode.value = "periode";
        }
        const p = findPeriodeForDate(newDate);
        if (p) {
            filterPeriodeId.value = String(p.id);
            if (filterMode.value === "periode") {
                filterStartDate.value = String(p.tanggal_mulai).substring(0, 10);
                filterEndDate.value = String(p.tanggal_selesai).substring(0, 10);
            }
        }
    },
    { immediate: true },
);

// Map Work Order per tanggal untuk lookup cepat
const woMapByDate = computed(() => {
    const map = {};
    (props.calendarWorkOrders || []).forEach((cWo) => {
        if (cWo && cWo.tanggal) {
            map[cWo.tanggal] = cWo;
        }
    });
    return map;
});

// Daftar Work Order yang aktif berdasarkan rentang waktu yang dipilih
const filteredCalendarWorkOrders = computed(() => {
    const allList = props.calendarWorkOrders || [];
    if (allList.length === 0) return [];
    if (filterIsAllTime.value) return allList;

    if (filterMode.value === "hari_ini") {
        const effectiveToday = filterStartDate.value || props.todayDate;
        return allList.filter((cWo) => cWo.tanggal === effectiveToday);
    }

    const start = filterStartDate.value;
    const end = filterEndDate.value;
    if (!start && !end) return allList;

    return allList.filter((cWo) => {
        if (!cWo.tanggal) return false;
        if (start && cWo.tanggal < start) return false;
        if (end && cWo.tanggal > end) return false;
        return true;
    });
});

// Nilai terpilih untuk dropdown select WO (mencegah dropdown kosong jika props.selectedDate tidak ada di filter)
const currentWoSelectValue = computed(() => {
    const list = filteredCalendarWorkOrders.value;
    if (!list || list.length === 0) return "";
    const found = list.find((cWo) => cWo.tanggal === props.selectedDate);
    return found ? found.tanggal : list[0].tanggal;
});

// Handler saat filter periode / rentang tanggal berubah
function onDateFilterChange(filter) {
    if (!filter) return;

    const filterStart = filter.start || filter.startDate || "";
    const filterEnd = filter.end || filter.endDate || "";

    if (filter.mode === "hari_ini" && !filter.isAllTime) {
        const targetDate = filterStart || props.todayDate;
        if (props.selectedDate !== targetDate) {
            handleSelectDate(targetDate);
        }
        return;
    }

    if (filter.mode === "periode") {
        // Cari seluruh WO yang ada di periode terpilih
        const wosInPeriode = (props.calendarWorkOrders || []).filter((cWo) => {
            if (!cWo.tanggal) return false;
            if (filterStart && cWo.tanggal < filterStart) return false;
            if (filterEnd && cWo.tanggal > filterEnd) return false;
            return true;
        });

        if (wosInPeriode.length > 0) {
            // WO terbaru di periode ini adalah index 0 (karena calendarWorkOrders urut descending)
            const latestInPeriode = wosInPeriode[0];
            // Jika tanggal yang terpilih saat ini bukan salah satu WO di periode ini,
            // langsung arahkan ke WO terbaru di periode tersebut!
            const isCurrentDateInPeriodeWo = wosInPeriode.some(
                (w) => w.tanggal === props.selectedDate,
            );
            if (!isCurrentDateInPeriodeWo) {
                handleSelectDate(latestInPeriode.tanggal);
            }
            return;
        }

        // Jika di periode yang dipilih BELUM ada WO sama sekali:
        // Otomatis cari WO terbaru di database dan loncat ke periode tersebut
        const allWos = props.calendarWorkOrders || [];
        if (allWos.length > 0) {
            const overallLatestWo = allWos[0];
            const targetP = findPeriodeForDate(overallLatestWo.tanggal);
            if (targetP) {
                filterPeriodeId.value = String(targetP.id);
                filterStartDate.value = String(targetP.tanggal_mulai).substring(0, 10);
                filterEndDate.value = String(targetP.tanggal_selesai).substring(0, 10);
            }
            handleSelectDate(overallLatestWo.tanggal);
            return;
        }

        // Fallback jika memang tidak ada data WO sama sekali di sistem
        if (filterStart && props.selectedDate !== filterStart) {
            handleSelectDate(filterStart);
        }
        return;
    }

    // Untuk mode Rentang / All Time
    const wosInRange = (props.calendarWorkOrders || []).filter((cWo) => {
        if (!cWo.tanggal) return false;
        if (!filter.isAllTime && filterStart && cWo.tanggal < filterStart) return false;
        if (!filter.isAllTime && filterEnd && cWo.tanggal > filterEnd) return false;
        return true;
    });

    const isCurrentInWoList = wosInRange.some(
        (w) => w.tanggal === props.selectedDate,
    );
    if (!isCurrentInWoList && wosInRange.length > 0) {
        handleSelectDate(wosInRange[0].tanggal);
    } else if (!isCurrentInWoList && filterStart) {
        handleSelectDate(filterStart);
    }
}

// Navigasi Pilihan Tanggal
function handleSelectDate(date) {
    if (!date) return;
    router.get(
        route("laporan.harian-lintas-sektor"),
        { tanggal: date },
        { preserveState: true, preserveScroll: true },
    );
}

// Tab Mode Tampilan: Narasi vs Visual Cards
const activeTab = ref("narasi");

// Work Order lokal untuk sinkronisasi upload/hapus/kompres dokumentasi foto <-> Laporan Mingguan
const localDokumentasiWorkOrder = ref(null);
watch(
    () => props.workOrder,
    (val) => {
        localDokumentasiWorkOrder.value = val
            ? {
                  ...val,
                  dokumentasi_files: Array.isArray(val.dokumentasi_files)
                      ? [...val.dokumentasi_files]
                      : [],
              }
            : null;
    },
    { immediate: true, deep: true },
);

const currentDokumentasiCount = computed(() => {
    if (!localDokumentasiWorkOrder.value) return 0;
    return Array.isArray(localDokumentasiWorkOrder.value.dokumentasi_files)
        ? localDokumentasiWorkOrder.value.dokumentasi_files.length
        : 0;
});

function getWoDokumentasiCount(cWo) {
    if (!cWo) return 0;
    if (
        localDokumentasiWorkOrder.value &&
        Number(localDokumentasiWorkOrder.value.id) === Number(cWo.id)
    ) {
        return currentDokumentasiCount.value;
    }
    return Number(cWo.dokumentasi_count ?? 0);
}

function getDokumentasiStatusText(cWo) {
    const cnt = getWoDokumentasiCount(cWo);
    if (cnt === 0) return `Belum Isi (0/${MIN_PHOTO_COUNT})`;
    if (cnt < MIN_PHOTO_COUNT) return `Kurang (${cnt}/${MIN_PHOTO_COUNT})`;
    return `Lengkap (${cnt}/8)`;
}

const showAllIncompleteDates = ref(false);
const showAllPeriodsIncomplete = ref(false);

const currentActivePeriode = computed(() => {
    const today = props.todayDate || "";
    const list = allPeriodes.value || [];
    if (today) {
        const matchedToday = list.find((p) => {
            const s = String(p.tanggal_mulai || "").substring(0, 10);
            const e = String(p.tanggal_selesai || "").substring(0, 10);
            return s && e && today >= s && today <= e;
        });
        if (matchedToday) return matchedToday;
    }
    return list.find((p) => p.status === "aktif") || null;
});

function isDateInActivePeriode(dateStr) {
    const p = currentActivePeriode.value;
    if (!p || !dateStr) return false;
    const s = String(p.tanggal_mulai || "").substring(0, 10);
    const e = String(p.tanggal_selesai || "").substring(0, 10);
    return s && e && dateStr >= s && dateStr <= e;
}

// Daftar seluruh tanggal WO hingga hari ini (atau tanggal terpilih) yang dokumentasinya masih 0 atau < MIN_PHOTO_COUNT
const allIncompleteDokumentasiWos = computed(() => {
    const cutoff = props.todayDate || props.selectedDate || "";
    return (props.calendarWorkOrders || [])
        .filter((cWo) => {
            if (!cWo?.tanggal) return false;
            if (cutoff && cWo.tanggal > cutoff && cWo.tanggal !== props.selectedDate) {
                return false;
            }
            return getWoDokumentasiCount(cWo) < MIN_PHOTO_COUNT;
        })
        .map((cWo) => {
            const count = getWoDokumentasiCount(cWo);
            return {
                ...cWo,
                count,
                status: count === 0 ? "kosong" : "kurang",
                inActivePeriode: isDateInActivePeriode(cWo.tanggal),
            };
        });
});

const activePeriodeIncompleteWos = computed(() => {
    if (!currentActivePeriode.value) return [];
    return allIncompleteDokumentasiWos.value.filter((w) => w.inActivePeriode);
});

const pastPeriodIncompleteWos = computed(() => {
    if (!currentActivePeriode.value) return allIncompleteDokumentasiWos.value;
    return allIncompleteDokumentasiWos.value.filter((w) => !w.inActivePeriode);
});

const displayedIncompleteWos = computed(() => {
    if (showAllPeriodsIncomplete.value) {
        return allIncompleteDokumentasiWos.value;
    }
    return activePeriodeIncompleteWos.value;
});

const emptyDokumentasiCount = computed(
    () => displayedIncompleteWos.value.filter((w) => w.status === "kosong").length,
);
const partialDokumentasiCount = computed(
    () => displayedIncompleteWos.value.filter((w) => w.status === "kurang").length,
);
const visibleIncompleteDokumentasiWos = computed(() => {
    if (showAllIncompleteDates.value) return displayedIncompleteWos.value;
    return displayedIncompleteWos.value.slice(0, 6);
});

function handleDokumentasiFilesChanged() {
    router.reload({
        only: ["laporanHarianWarning", "calendarWorkOrders"],
        preserveState: true,
        preserveScroll: true,
    });
}

function handleDesainMenuSaved(payload) {
    if (localDokumentasiWorkOrder.value) {
        if (Array.isArray(payload?.dokumentasi_files)) {
            localDokumentasiWorkOrder.value.dokumentasi_files = [...payload.dokumentasi_files];
        }
        if (payload?.desain_menu_config) {
            localDokumentasiWorkOrder.value.desain_menu_config = payload.desain_menu_config;
        }
    }
    router.reload({
        only: ["workOrder", "laporanHarianWarning", "calendarWorkOrders"],
        preserveState: true,
        preserveScroll: true,
    });
}

const selectedDateDokumentasiWarning = computed(() => {
    if (!localDokumentasiWorkOrder.value) return null;
    const count = currentDokumentasiCount.value;
    if (count >= MIN_PHOTO_COUNT) return null;
    return {
        status: count === 0 ? "kosong" : "kurang",
        count,
        min: MIN_PHOTO_COUNT,
        missing: Math.max(0, MIN_PHOTO_COUNT - count),
    };
});

function scrollToDokumentasiSection() {
    const el = document.getElementById("harian-dokumentasi-section");
    if (el) {
        el.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}
</script>

<template>
    <AppLayout title="Laporan Harian">
        <Head title="Laporan Harian - SIPEGE" />

        <Deferred :data="['workOrder', 'calendarWorkOrders', 'kopConfig']">
            <template #fallback>
                <OperationalSkeleton variant="laporan-harian" />
            </template>

            <div class="space-y-6 pb-8">
            <!-- HERO HEADER BANNER -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <FileText class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg font-bold text-slate-900">
                                Laporan Harian Lintas Sektor
                            </h1>
                            <span
                                v-if="workOrder"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200"
                            >
                                <Utensils class="w-3 h-3" />
                                <span>{{ workOrder.nama_menu }}</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                            >
                                <AlertCircle class="w-3 h-3" />
                                <span>Belum Ada WO di Tanggal Ini</span>
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Format narasi resmi penyaluran Program Makan Bergizi Gratis (MBG) untuk pelaporan ke Forkopimda, Satgas, Pemda, dan Stakeholder Lintas Sektor.
                        </p>
                    </div>
                </div>

                <!-- Tombol Cepat Salin di Header -->
                <div
                    v-if="workOrder"
                    class="flex items-center gap-2.5 shrink-0 flex-wrap"
                >
                        <Button
                            type="button"
                            @click="copyToClipboard"
                            :class="[
                                'h-10 px-4 rounded-xl font-bold shadow-xs transition-all duration-200 gap-2 cursor-pointer text-xs sm:text-sm',
                                isCopied
                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                    : 'bg-primary hover:bg-primary/90 text-white shadow-primary/20',
                            ]"
                        >
                            <Check
                                v-if="isCopied"
                                class="w-4 h-4 animate-in zoom-in-50 duration-200"
                            />
                            <Copy v-else class="w-4 h-4" />
                            <span>{{
                                isCopied
                                    ? "Tersalin ke Clipboard!"
                                    : "Salin Teks"
                            }}</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            @click="shareToWhatsApp"
                            class="h-10 px-3.5 rounded-xl font-semibold bg-white hover:bg-slate-50 text-slate-700 border-slate-200 cursor-pointer gap-2 text-xs sm:text-sm shadow-2xs"
                            title="Bagikan Teks Langsung ke WhatsApp"
                        >
                            <Send class="w-3.5 h-3.5 text-emerald-600" />
                            <span class="hidden sm:inline">WhatsApp</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            @click="downloadTxtFile"
                            class="h-10 px-3.5 rounded-xl font-semibold bg-white hover:bg-slate-50 text-slate-700 border-slate-200 cursor-pointer gap-2 text-xs sm:text-sm shadow-2xs"
                            title="Unduh Berkas .txt"
                        >
                            <Download class="w-3.5 h-3.5 text-sky-600" />
                            <span class="hidden sm:inline">Unduh TXT</span>
                        </Button>
                    </div>
            </div>

            <!-- FILTER WAKTU & DISTRIBUSI WO: REUSABLE PERIODDATEFILTERBAR -->
            <PeriodDateFilterBar
                v-model:startDate="filterStartDate"
                v-model:endDate="filterEndDate"
                v-model:mode="filterMode"
                v-model:periodeId="filterPeriodeId"
                v-model:isAllTime="filterIsAllTime"
                :showArchive="false"
                :autoInit="false"
                @change="onDateFilterChange"
            >
                <template #right>
                    <!-- Dropdown Pilihan WO yang Ada di Rentang/Periode Terpilih -->
                    <div
                        v-if="filteredCalendarWorkOrders.length > 0"
                        class="flex items-center gap-2 w-full sm:w-auto min-w-0"
                    >
                        <label
                            for="laporanQuickSelectWo"
                            class="text-xs font-bold text-slate-600 whitespace-nowrap hidden sm:inline shrink-0"
                        >
                            Daftar WO:
                        </label>
                        <select
                            id="laporanQuickSelectWo"
                            :value="currentWoSelectValue"
                            @change="(e) => handleSelectDate(e.target.value)"
                            class="w-full sm:w-auto min-w-0 h-9 sm:h-10 px-3 text-xs font-bold rounded-xl border border-emerald-300 hover:border-emerald-500 text-slate-800 bg-white shadow-2xs max-w-full sm:max-w-xs md:max-w-[340px] truncate focus-visible:outline-none cursor-pointer focus:ring-2 focus:ring-emerald-500/20 shrink"
                        >
                            <option
                                v-for="cWo in filteredCalendarWorkOrders"
                                :key="cWo.id"
                                :value="cWo.tanggal"
                            >
                                {{ formatTanggalIndo(cWo.tanggal) }} - {{ cWo.nama_menu }} ({{
                                    cWo.total_pm
                                }} Porsi) [{{ getDokumentasiStatusText(cWo) }}]
                            </option>
                        </select>
                    </div>
                    <div
                        v-else
                        class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 text-xs font-medium border border-slate-200 whitespace-nowrap"
                    >
                        Tidak ada WO di rentang ini
                    </div>
                </template>
            </PeriodDateFilterBar>

            <!-- TABS PILIHAN TAMPILAN: TEKS NARASI VS RINGKASAN VISUAL -->
            <div
                v-if="workOrder"
                class="flex items-center justify-between border-b border-slate-200 pb-2 flex-wrap gap-3"
            >
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 max-w-full overflow-x-auto pb-0.5">
                    <button
                        type="button"
                        @click="activeTab = 'narasi'"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-2',
                            activeTab === 'narasi'
                                ? 'bg-primary text-white shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        ]"
                    >
                        <FileText class="w-4 h-4" />
                        <span>Teks Redaksi</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'visual'"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-2',
                            activeTab === 'visual'
                                ? 'bg-primary text-white shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        ]"
                    >
                        <Eye class="w-4 h-4" />
                        <span>Pratinjau Visual</span>
                    </button>
                    <button
                        v-if="localDokumentasiWorkOrder"
                        type="button"
                        @click="scrollToDokumentasiSection"
                        :class="[
                            'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2 border',
                            currentDokumentasiCount === 0
                                ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-300'
                                : currentDokumentasiCount < MIN_PHOTO_COUNT
                                  ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300'
                                  : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-300',
                        ]"
                    >
                        <AlertTriangle
                            v-if="currentDokumentasiCount < MIN_PHOTO_COUNT"
                            class="w-4 h-4 shrink-0"
                        />
                        <CheckCircle2 v-else class="w-4 h-4 shrink-0" />
                        <span>
                            Dokumentasi ({{ currentDokumentasiCount }}/8{{
                                currentDokumentasiCount === 0
                                    ? " • Belum Isi"
                                    : currentDokumentasiCount < MIN_PHOTO_COUNT
                                      ? " • Kurang"
                                      : ""
                            }})
                        </span>
                    </button>
                </div>

                <!-- Arahkan Edit Data ke Rancang Menu sesuai WO tanggal terpilih -->
                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        v-if="workOrder"
                        type="button"
                        @click="openMenuDesignModal"
                        title="Buat atau Edit Desain Gambar Menu Harian (Portrait 4:5 • 1080 × 1350 .JPG)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer"
                    >
                        <Palette class="w-3.5 h-3.5 shrink-0 text-amber-700" />
                        <span>{{ (localDokumentasiWorkOrder || workOrder)?.desain_menu_config?.poster_file_uuid ? "Edit Desain Menu" : "Desain Menu (.JPG)" }}</span>
                    </button>

                    <button
                        type="button"
                        @click="openWorkOrderInRancangMenu"
                        :title="
                            workOrder
                                ? `Edit data Work Order (${workOrder.nomor_wo}) di Rancang Menu`
                                : `Buat rancangan menu untuk tanggal ${formatTanggalIndo(selectedDate)}`
                        "
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer"
                    >
                        <Edit3 class="w-3.5 h-3.5 shrink-0" />
                        <span>{{
                            workOrder
                                ? "Edit via Rancang Menu"
                                : "Buat di Rancang Menu"
                        }}</span>
                        <ExternalLink class="w-3 h-3 opacity-75 shrink-0" />
                    </button>
                </div>
            </div>

            <!-- ALERT PERINGATAN DOKUMENTASI FOTO BELUM DIISI / BELUM LENGKAP -->
            <div
                v-if="
                    selectedDateDokumentasiWarning ||
                    allIncompleteDokumentasiWos.length > 0
                "
                class="space-y-3"
            >
                <!-- Peringatan khusus tanggal yang sedang dibuka -->
                <div
                    v-if="selectedDateDokumentasiWarning"
                    :class="[
                        'p-4 rounded-2xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs shadow-2xs',
                        selectedDateDokumentasiWarning.status === 'kosong'
                            ? 'bg-rose-50 border-rose-200 text-rose-900'
                            : 'bg-amber-50 border-amber-200 text-amber-900',
                    ]"
                >
                    <div class="flex items-start gap-3">
                        <AlertTriangle
                            :class="[
                                'w-5 h-5 shrink-0 mt-0.5',
                                selectedDateDokumentasiWarning.status === 'kosong'
                                    ? 'text-rose-600'
                                    : 'text-amber-600',
                            ]"
                        />
                        <div class="space-y-0.5">
                            <p class="font-extrabold">
                                {{
                                    selectedDateDokumentasiWarning.status ===
                                    "kosong"
                                        ? `Dokumentasi Foto Tanggal ${formatTanggalIndo(selectedDate)} Belum Diisi`
                                        : `Dokumentasi Foto Tanggal ${formatTanggalIndo(selectedDate)} Belum Lengkap`
                                }}
                            </p>
                            <p class="leading-relaxed opacity-90">
                                Baru tersedia
                                <strong>{{
                                    selectedDateDokumentasiWarning.count
                                }}</strong>
                                dari minimal
                                <strong>{{
                                    selectedDateDokumentasiWarning.min
                                }}</strong>
                                foto wajib dokumentasi kegiatan ({{
                                    selectedDateDokumentasiWarning.status ===
                                    "kosong"
                                        ? "wajib unggah minimal 4 foto"
                                        : `kurang ${selectedDateDokumentasiWarning.missing} foto lagi`
                                }}).
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="scrollToDokumentasiSection"
                        :class="[
                            'w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white shadow-xs transition-colors cursor-pointer shrink-0',
                            selectedDateDokumentasiWarning.status === 'kosong'
                                ? 'bg-rose-600 hover:bg-rose-700'
                                : 'bg-amber-600 hover:bg-amber-700',
                        ]"
                    >
                        <ImageIcon class="w-4 h-4" />
                        <span>Unggah Foto Sekarang</span>
                    </button>
                </div>

                <!-- Rekap tanggal yang dokumentasinya belum lengkap / belum diisi (default 1 periode aktif, bisa tampilkan semua) -->
                <div
                    v-if="allIncompleteDokumentasiWos.length > 0"
                    :class="[
                        'p-4 rounded-2xl bg-white border shadow-2xs space-y-2.5 text-xs',
                        displayedIncompleteWos.length > 0
                            ? 'border-amber-200/90'
                            : 'border-slate-200',
                    ]"
                >
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2 text-slate-900 font-extrabold">
                            <span
                                :class="[
                                    'w-6 h-6 rounded-lg border flex items-center justify-center shrink-0',
                                    displayedIncompleteWos.length > 0
                                        ? 'bg-amber-100 text-amber-700 border-amber-200'
                                        : 'bg-emerald-100 text-emerald-700 border-emerald-200',
                                ]"
                            >
                                <AlertTriangle
                                    v-if="displayedIncompleteWos.length > 0"
                                    class="w-3.5 h-3.5"
                                />
                                <CheckCircle2 v-else class="w-3.5 h-3.5" />
                            </span>
                            <span v-if="!showAllPeriodsIncomplete">
                                <template v-if="activePeriodeIncompleteWos.length > 0">
                                    Perhatian{{
                                        currentActivePeriode?.nomor_periode
                                            ? ` (Periode ${currentActivePeriode.nomor_periode} Aktif)`
                                            : " (Periode Aktif)"
                                    }}: Terdapat {{ activePeriodeIncompleteWos.length }} Tanggal Dokumentasi Belum Terpenuhi
                                </template>
                                <template v-else>
                                    Dokumentasi{{
                                        currentActivePeriode?.nomor_periode
                                            ? ` Periode ${currentActivePeriode.nomor_periode} Aktif`
                                            : " Periode Aktif"
                                    }} Sudah Lengkap
                                </template>
                            </span>
                            <span v-else>
                                Perhatian (Semua Periode): Terdapat {{ allIncompleteDokumentasiWos.length }} Tanggal Dokumentasi Belum Terpenuhi
                            </span>
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap text-[11px] font-bold">
                            <span
                                v-if="emptyDokumentasiCount > 0"
                                class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 border border-rose-200"
                            >
                                {{ emptyDokumentasiCount }} Belum Isi
                            </span>
                            <span
                                v-if="partialDokumentasiCount > 0"
                                class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200"
                            >
                                {{ partialDokumentasiCount }} Belum Lengkap
                            </span>
                            <button
                                v-if="pastPeriodIncompleteWos.length > 0"
                                type="button"
                                @click="
                                    showAllPeriodsIncomplete = !showAllPeriodsIncomplete;
                                    showAllIncompleteDates = false;
                                "
                                class="px-2.5 py-0.5 rounded-full border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 transition-colors cursor-pointer"
                            >
                                {{
                                    showAllPeriodsIncomplete
                                        ? `Hanya Periode Aktif (${activePeriodeIncompleteWos.length})`
                                        : `Tampilkan Semua (+${pastPeriodIncompleteWos.length} Periode Lalu)`
                                }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="visibleIncompleteDokumentasiWos.length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="item in visibleIncompleteDokumentasiWos"
                            :key="item.id"
                            type="button"
                            @click="handleSelectDate(item.tanggal)"
                            :class="[
                                'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border text-[11px] font-bold transition-all cursor-pointer',
                                item.tanggal === selectedDate
                                    ? 'ring-2 ring-primary/30'
                                    : '',
                                item.status === 'kosong'
                                    ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'
                                    : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200',
                            ]"
                            :title="`Buka Laporan Tanggal ${formatTanggalIndo(item.tanggal)} (${item.nama_menu})`"
                        >
                            <span>{{ formatTanggalIndo(item.tanggal) }}</span>
                            <span
                                :class="[
                                    'px-1.5 py-0.5 rounded-md text-[10px] font-extrabold',
                                    item.status === 'kosong'
                                        ? 'bg-rose-600 text-white'
                                        : 'bg-amber-600 text-white',
                                ]"
                            >
                                {{ item.count }}/{{ MIN_PHOTO_COUNT }}
                                {{ item.status === "kosong" ? "Kosong" : "Kurang" }}
                            </span>
                        </button>

                        <button
                            v-if="displayedIncompleteWos.length > 6"
                            type="button"
                            @click="showAllIncompleteDates = !showAllIncompleteDates"
                            class="inline-flex items-center px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                        >
                            {{
                                showAllIncompleteDates
                                    ? "Tampilkan Lebih Sedikit"
                                    : `+${displayedIncompleteWos.length - 6} Tanggal Lainnya`
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- EMPTY STATE JIKA TIDAK ADA WORK ORDER DI TANGGAL TERPILIH -->
            <div
                v-if="!workOrder"
                class="rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center shadow-2xs"
            >
                <div class="mx-auto flex max-w-md flex-col items-center space-y-3">
                    <div
                        class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-600 border border-slate-200"
                    >
                        <FileText class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <div class="space-y-1">
                        <h2 class="text-base font-bold text-slate-900">
                            Belum Ada Work Order pada Tanggal Ini
                        </h2>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Tidak ada data Work Order (Rancangan Menu) pada tanggal
                            <strong class="text-slate-800">{{ formatTanggalIndo(selectedDate) }}</strong>.
                            Silakan pilih tanggal lain melalui filter di atas atau buat rancangan menu terlebih dahulu.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="openWorkOrderInRancangMenu"
                        class="mt-1 inline-flex items-center gap-2 rounded-xl bg-primary hover:bg-primary/90 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer"
                    >
                        <Edit3 class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Buat di Rancang Menu</span>
                    </button>
                </div>
            </div>

            <!-- KONTEN UTAMA (FULL WIDTH) + DOKUMENTASI FOTO DI SAMPING KANAN -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <div
                    :class="
                        localDokumentasiWorkOrder
                            ? 'lg:col-span-7 min-w-0'
                            : 'lg:col-span-12 min-w-0'
                    "
                >
                    <!-- VIEW 1: TEKS NARASI SIAP SALIN (UTAMA) -->
                    <div v-if="activeTab === 'narasi'" class="space-y-4">
                <div
                    class="relative bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden"
                >
                    <!-- Header Action Toolbar -->
                    <div
                        class="bg-slate-50/80 px-4 sm:px-6 py-3 border-b border-slate-200 flex items-center justify-between gap-3 flex-wrap"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="w-2.5 h-2.5 rounded-sm bg-emerald-600"
                            ></span>
                            <span
                                class="text-xs font-black text-slate-800"
                            >
                                Narasi Siap di Salin
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                @click="copyToClipboard"
                                :class="[
                                    'h-8 px-3.5 text-xs font-black gap-1.5 rounded-lg cursor-pointer transition-colors',
                                    isCopied
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-primary hover:bg-primary/90 text-white',
                                ]"
                            >
                                <Check v-if="isCopied" class="w-3.5 h-3.5" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{
                                    isCopied ? "Tersalin!" : "Salin Teks"
                                }}</span>
                            </Button>
                        </div>
                    </div>

                    <!-- Area Teks Narasi (Read-Only mengikuti WO Rancang Menu) -->
                    <div class="p-4 sm:p-5">
                        <div
                            class="relative max-h-[580px] overflow-y-auto bg-slate-50/80 text-slate-800 p-4 sm:p-6 rounded-2xl font-mono text-xs sm:text-sm leading-relaxed overflow-x-auto whitespace-pre-wrap selection:bg-primary/20 selection:text-slate-900 shadow-2xs border border-slate-200"
                        >
                            {{ activeNarasiText }}
                        </div>
                    </div>

                    <!-- Footer Action Bar -->
                    <div
                        class="bg-slate-50 px-4 sm:px-6 py-3 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 flex-wrap gap-3"
                    >
                        <span>
                            Karakter:
                            <strong>{{ activeNarasiText.length }}</strong> •
                            Format kompatibel dengan WhatsApp Web & Desktop.
                        </span>
                        <div class="flex items-center gap-3">
                            <button
                                type="button"
                                @click="shareToWhatsApp"
                                class="text-xs font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1 cursor-pointer"
                            >
                                <Send class="w-3.5 h-3.5" />
                                <span>Kirim via WhatsApp</span>
                            </button>
                            <span class="text-slate-300">•</span>
                            <button
                                type="button"
                                @click="downloadTxtFile"
                                class="text-xs font-bold text-sky-700 hover:text-sky-800 flex items-center gap-1 cursor-pointer"
                            >
                                <Download class="w-3.5 h-3.5" />
                                <span>Unduh File .txt</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- VIEW 2: PRATINJAU VISUAL & KARTU REKAPITULASI -->
            <div v-else class="space-y-6">
                <!-- GRID 1: IDENTITAS SPPG & WAKTU KEGIATAN OPERASIONAL -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <!-- Kartu Identitas SPPG -->
                    <div
                        class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                    >
                        <div
                            class="flex items-center gap-2 border-b border-slate-100 pb-3"
                        >
                            <div
                                class="w-7 h-7 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold"
                            >
                                <Info class="w-4 h-4" />
                            </div>
                            <h3
                                class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                            >
                                Identitas Unit SPPG & Yayasan
                            </h3>
                        </div>
                        <div class="space-y-2 text-xs">
                            <div
                                class="flex justify-between py-1 border-b border-slate-50"
                            >
                                <span class="text-slate-500 font-medium"
                                    >Yayasan:</span
                                >
                                <span
                                    class="font-bold text-slate-900 text-right"
                                    >{{ namaYayasanDb }}</span
                                >
                            </div>
                            <div
                                class="flex justify-between py-1 border-b border-slate-50"
                            >
                                <span class="text-slate-500 font-medium"
                                    >Nama SPPG:</span
                                >
                                <span
                                    class="font-bold text-slate-900 text-right"
                                    >{{ namaSppgDb }}</span
                                >
                            </div>
                            <div
                                class="flex justify-between py-1 border-b border-slate-50"
                            >
                                <span class="text-slate-500 font-medium"
                                    >ID SPPG:</span
                                >
                                <span
                                    class="font-bold text-primary font-mono text-right"
                                    >{{ idSppg }}</span
                                >
                            </div>
                            <div
                                class="flex justify-between py-1 border-b border-slate-50"
                            >
                                <span class="text-slate-500 font-medium"
                                    >Alamat:</span
                                >
                                <span
                                    class="font-bold text-slate-900 text-right max-w-xs"
                                    >{{ alamatSppg }}</span
                                >
                            </div>
                            <div class="flex justify-between py-1">
                                <span class="text-slate-500 font-medium"
                                    >Kepala SPPG:</span
                                >
                                <span
                                    class="font-black text-slate-900 text-right"
                                    >{{ namaKepalaSppg }}</span
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Kartu 1: Waktu Kegiatan Operasional -->
                    <div
                        class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-100 pb-3"
                        >
                            <div class="flex items-center gap-2">
                                <div
                                    class="w-7 h-7 rounded-lg bg-sky-100 text-sky-700 flex items-center justify-center font-bold"
                                >
                                    <Clock class="w-4 h-4" />
                                </div>
                                <h3
                                    class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                >
                                    Waktu Kegiatan Operasional
                                </h3>
                            </div>
                        </div>
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs"
                        >
                            <div
                                v-for="j in jadwalOperasionalList"
                                :key="j.nama"
                                class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 flex items-center justify-between"
                            >
                                <span class="font-bold text-slate-800">{{
                                    j.nama
                                }}</span>
                                <span
                                    class="font-mono text-[11px] font-black text-primary px-2 py-0.5 bg-white rounded-md border border-slate-200"
                                >
                                    {{ j.mulai }} - {{ j.selesai }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- GRID 2: RINCIAN SEKOLAH & POSYANDU 3B -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <!-- Sekolah -->
                    <div
                        class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-100 pb-3"
                        >
                            <div class="flex items-center gap-2">
                                <div
                                    class="w-7 h-7 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold"
                                >
                                    <School class="w-4 h-4" />
                                </div>
                                <div>
                                    <h3
                                        class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                    >
                                        Sasaran Sekolah
                                    </h3>
                                    <span class="text-[11px] text-slate-500">
                                        {{ sekolahList.length }} Sekolah •
                                        {{ totalPorsiSekolah }} Porsi
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
                            <div
                                v-for="s in sekolahList"
                                :key="s.nama"
                                class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1 text-xs"
                            >
                                <div
                                    class="font-bold text-slate-900 flex justify-between"
                                >
                                    <span>{{ s.nama }}</span>
                                    <span class="font-black text-primary"
                                        >{{ s.totalPorsi }} Porsi</span
                                    >
                                </div>
                                <div
                                    class="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap"
                                >
                                    <span
                                        >Siswa:
                                        <strong class="text-slate-700">{{
                                            s.siswa
                                        }}</strong></span
                                    >
                                    <span>•</span>
                                    <span
                                        >Guru:
                                        <strong class="text-slate-700">{{
                                            s.guru
                                        }}</strong></span
                                    >
                                    <span>•</span>
                                    <span
                                        >Tendik:
                                        <strong class="text-slate-700">{{
                                            s.tendik
                                        }}</strong></span
                                    >
                                </div>
                            </div>
                            <div
                                v-if="sekolahList.length === 0"
                                class="text-center py-6 text-slate-400 text-xs"
                            >
                                Tidak ada data sekolah penerima
                            </div>
                        </div>
                    </div>

                    <!-- Posyandu 3B -->
                    <div
                        class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-100 pb-3"
                        >
                            <div class="flex items-center gap-2">
                                <div
                                    class="w-7 h-7 rounded-lg bg-rose-100 text-rose-700 flex items-center justify-center font-bold"
                                >
                                    <HeartHandshake class="w-4 h-4" />
                                </div>
                                <div>
                                    <h3
                                        class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                    >
                                        Posyandu 3B (Bumil, Busui, Balita)
                                    </h3>
                                    <span class="text-[11px] text-slate-500">
                                        {{ posyanduList.length }} Posyandu •
                                        {{ totalPorsiPosyandu }} Porsi
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
                            <div
                                v-for="p in posyanduList"
                                :key="p.nama"
                                class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1 text-xs"
                            >
                                <div
                                    class="font-bold text-slate-900 flex justify-between"
                                >
                                    <span>{{ p.nama }}</span>
                                    <span class="font-black text-rose-700"
                                        >{{ p.totalPorsi }} Porsi</span
                                    >
                                </div>
                                <div
                                    class="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap"
                                >
                                    <span
                                        >Bumil:
                                        <strong class="text-slate-700">{{
                                            p.bumil
                                        }}</strong></span
                                    >
                                    <span>•</span>
                                    <span
                                        >Busui:
                                        <strong class="text-slate-700">{{
                                            p.busui
                                        }}</strong></span
                                    >
                                    <span>•</span>
                                    <span
                                        >Balita:
                                        <strong class="text-slate-700">{{
                                            p.balita
                                        }}</strong></span
                                    >
                                </div>
                            </div>
                            <div
                                v-if="posyanduList.length === 0"
                                class="text-center py-6 text-slate-400 text-xs"
                            >
                                Tidak ada data posyandu penerima
                            </div>
                        </div>
                    </div>
                </div>

                <!-- KARTU SELISIH JUMLAH PENERIMA MANFAAT -->
                <div
                    class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                >
                    <div
                        class="flex items-center justify-between border-b border-slate-100 pb-3"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-sky-100 text-sky-700 flex items-center justify-center font-bold"
                            >
                                <Info class="w-4 h-4" />
                            </div>
                            <div>
                                <h3
                                    class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                >
                                    Selisih Jumlah Penerima Manfaat
                                </h3>
                                <span class="text-[11px] text-slate-500">
                                    Penetapan Awal vs Realisasi Terdistribusi
                                </span>
                            </div>
                        </div>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-md text-xs font-bold',
                                selisihPenerimaManfaatList.length === 0
                                    ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                    : 'bg-amber-50 text-amber-700 border border-amber-200',
                            ]"
                        >
                            {{
                                selisihPenerimaManfaatList.length === 0
                                    ? "Nihil"
                                    : `${selisihPenerimaManfaatList.length} Penyesuaian`
                            }}
                        </span>
                    </div>

                    <div
                        v-if="selisihPenerimaManfaatList.length === 0"
                        class="text-xs text-slate-500 py-1"
                    >
                        Seluruh kelompok sasaran MBG terdistribusi sesuai penetapan data awal (tidak ada selisih).
                    </div>
                    <div v-else class="space-y-2.5">
                        <div
                            v-for="(s, sIdx) in selisihPenerimaManfaatList"
                            :key="sIdx"
                            class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1.5 text-xs"
                        >
                            <div
                                class="flex items-center justify-between font-bold text-slate-900"
                            >
                                <span>{{ s.nama }}</span>
                                <span
                                    v-if="s.isFullTidakMenerima"
                                    class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                >
                                    Tidak Menerima MBG
                                </span>
                                <span v-else class="font-black text-rose-600">
                                    Selisih: -{{ s.totalSelisih }} Porsi
                                </span>
                            </div>
                            <p
                                class="text-[11px] text-slate-600 leading-relaxed font-mono"
                            >
                                {{ s.teks.replace(/^-\s*/, "") }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- KARTU TAMBAHAN PORSI (UJI ORGANOLEPTIK & SAMPEL) -->
                <div
                    class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                >
                    <div
                        class="flex items-center justify-between border-b border-slate-100 pb-3"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center font-bold"
                            >
                                <PlusCircle class="w-4 h-4" />
                            </div>
                            <div>
                                <h3
                                    class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                >
                                    Tambahan Porsi Diluar Jumlah Penerima Manfaat
                                </h3>
                                <span class="text-[11px] text-slate-500">
                                    Total Tambahan:
                                    <strong class="text-amber-800">{{ porsiTambahanData.total }} Porsi</strong>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-800">Uji Organoleptik</span>
                                <span class="font-black text-amber-700">{{ porsiTambahanData.organoleptik }} Porsi</span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Dibagi untuk masing-masing Kelompok Penerima Manfaat
                            </p>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-800">Sampel Makanan</span>
                                <span class="font-black text-amber-700">{{ porsiTambahanData.sampel }} Porsi</span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Diamankan pada Suhu Dingin dan Suhu Ruang di SPPG
                            </p>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-800">Buffer Produksi</span>
                                <span class="font-black text-amber-700">{{ porsiTambahanData.buffer }} Porsi</span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Cadangan jika terdapat kendala pada paket MBG yang terdistribusikan
                            </p>
                        </div>
                    </div>
                </div>

                <!-- KARTU TOTAL PRODUKSI HARIAN -->
                <div
                    class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-3.5"
                >
                    <div
                        class="flex items-center justify-between border-b border-slate-100 pb-3"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold"
                            >
                                <Utensils class="w-4 h-4" />
                            </div>
                            <div>
                                <h3
                                    class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                                >
                                    Total Produksi Harian
                                </h3>
                                <span class="text-[11px] text-slate-500">
                                    Total Produksi:
                                    <strong class="text-emerald-800">{{ totalProduksiHarian }} Porsi</strong>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-800">Porsi PM Rill Sesuai KPM</span>
                                <span class="font-black text-primary">{{ totalPorsiKeseluruhan }} Porsi</span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Porsi yang disalurkan kepada siswa, guru, tendik, dan 3B
                            </p>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-800">Porsi Tambahan</span>
                                <span class="font-black text-amber-700">{{ porsiTambahanData.total }} Porsi</span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Uji Organoleptik ({{ porsiTambahanData.organoleptik }} Porsi) + Sampel Makanan ({{ porsiTambahanData.sampel }} Porsi) + Buffer Produksi ({{ porsiTambahanData.buffer }} Porsi)
                            </p>
                        </div>
                    </div>
                </div>

                <!-- MENU MBG & KANDUNGAN GIZI -->
                <div
                    class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-4"
                >
                    <div
                        class="flex items-center justify-between border-b border-slate-100 pb-3"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold"
                            >
                                <Utensils class="w-4 h-4" />
                            </div>
                            <h3
                                class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider"
                            >
                                Menu MBG & Kandungan Gizi
                            </h3>
                        </div>
                    </div>

                    <!-- Menu Normal (Dipisah per menu bila > 1 menu) -->
                    <div
                        v-for="(nm, nmIdx) in normalMenusPerMenu"
                        :key="nm.menuKey || nmIdx"
                        class="space-y-2.5"
                    >
                        <div
                            v-if="normalMenusPerMenu.length > 1"
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-blue-50/70 border border-blue-200/80"
                        >
                            <span class="text-xs font-black text-blue-950">
                                {{ nm.label }}: {{ nm.namaMenu }}
                            </span>
                            <span class="text-[10.5px] font-bold px-2 py-0.5 rounded-md bg-white border border-blue-200 text-blue-700">
                                Menu Normal
                            </span>
                        </div>
                        <div
                            v-if="nm.hasPK || nm.hasPB"
                            :class="[
                                'grid gap-4',
                                nm.hasPK && nm.hasPB
                                    ? 'grid-cols-1 md:grid-cols-2'
                                    : 'grid-cols-1',
                            ]"
                        >
                            <!-- Menu Normal PK -->
                            <div
                                v-if="nm.hasPK"
                                class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3"
                            >
                                <span
                                    class="text-xs font-black text-slate-900 block"
                                >
                                    Porsi Kecil (PK)
                                </span>
                                <div class="space-y-1 text-xs text-slate-700">
                                    <div
                                        v-for="(sm, idx) in nm.subMenus"
                                        :key="idx"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span
                                            class="w-1.5 h-1.5 rounded-full bg-primary shrink-0"
                                        ></span>
                                        <span>{{ sm }}</span>
                                    </div>
                                </div>
                                <div
                                    class="pt-2 border-t border-slate-200 text-[11px] text-slate-600 grid grid-cols-3 sm:grid-cols-5 gap-1.5 font-medium"
                                >
                                    <span
                                        >Energi:
                                        <strong
                                            >{{ nm.akgPK.energi || 0 }} Kkal</strong
                                        ></span
                                    >
                                    <span
                                        >Protein:
                                        <strong
                                            >{{ nm.akgPK.protein || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Lemak:
                                        <strong
                                            >{{ nm.akgPK.lemak || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Karbo:
                                        <strong
                                            >{{ nm.akgPK.karbohidrat || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Serat:
                                        <strong
                                            >{{ nm.akgPK.serat || 0 }}g</strong
                                        ></span
                                    >
                                </div>
                            </div>

                            <!-- Menu Normal PB -->
                            <div
                                v-if="nm.hasPB"
                                class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3"
                            >
                                <span
                                    class="text-xs font-black text-slate-900 block"
                                >
                                    Porsi Besar (PB)
                                </span>
                                <div class="space-y-1 text-xs text-slate-700">
                                    <div
                                        v-for="(sm, idx) in nm.subMenus"
                                        :key="idx"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span
                                            class="w-1.5 h-1.5 rounded-full bg-emerald-600 shrink-0"
                                        ></span>
                                        <span>{{ sm }}</span>
                                    </div>
                                </div>
                                <div
                                    class="pt-2 border-t border-slate-200 text-[11px] text-slate-600 grid grid-cols-3 sm:grid-cols-5 gap-1.5 font-medium"
                                >
                                    <span
                                        >Energi:
                                        <strong
                                            >{{ nm.akgPB.energi || 0 }} Kkal</strong
                                        ></span
                                    >
                                    <span
                                        >Protein:
                                        <strong
                                            >{{ nm.akgPB.protein || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Lemak:
                                        <strong
                                            >{{ nm.akgPB.lemak || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Karbo:
                                        <strong
                                            >{{ nm.akgPB.karbohidrat || 0 }}g</strong
                                        ></span
                                    >
                                    <span
                                        >Serat:
                                        <strong
                                            >{{ nm.akgPB.serat || 0 }}g</strong
                                        ></span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Placeholder jika seluruh nutrisi normal bernilai 0 dan tidak ada alergi -->
                    <div
                        v-if="
                            !hasNormalPK &&
                            !hasNormalPB &&
                            varianAlergiList.length === 0
                        "
                        class="text-center py-6 text-slate-400 text-xs"
                    >
                        Belum ada data porsi dan kandungan gizi yang tersedia
                        untuk tanggal ini.
                    </div>

                    <!-- Porsi Khusus Menu Alergi (Jika Ada) -->
                    <div
                        v-if="varianAlergiList.length > 0"
                        class="pt-4 border-t border-slate-200/80 space-y-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="w-6 h-6 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center font-bold"
                            >
                                <ShieldAlert class="w-3.5 h-3.5" />
                            </div>
                            <h4
                                class="text-xs font-black text-amber-950 uppercase tracking-wider"
                            >
                                Varian Khusus Menu Alergi ({{
                                    varianAlergiList.length
                                }}
                                Jenis)
                            </h4>
                        </div>

                        <div
                            v-for="(al, aIdx) in varianAlergiList"
                            :key="`${al.menuKey || 'm'}_${al.jenis}_${aIdx}`"
                            class="p-4 rounded-2xl bg-amber-50/60 border border-amber-200/80 space-y-3"
                        >
                            <div
                                class="flex items-center justify-between border-b border-amber-200/60 pb-2 gap-2 flex-wrap"
                            >
                                <span
                                    class="text-xs font-black text-amber-950 flex items-center gap-1.5"
                                >
                                    <ShieldAlert
                                        class="w-4 h-4 text-amber-600"
                                    />
                                    <span>
                                        Porsi Menu {{ al.jenis }}
                                        <template v-if="al.menuLabel">
                                            ({{ al.menuLabel }}<template v-if="al.menuNama">: {{ al.menuNama }}</template>)
                                        </template>
                                    </span>
                                </span>
                                <span
                                    class="text-[10.5px] font-bold px-2 py-0.5 rounded-md bg-white border border-amber-200 text-amber-800"
                                >
                                    Menu Modifikasi Alergen
                                </span>
                            </div>

                            <div
                                :class="[
                                    'grid gap-4',
                                    al.hasPK && al.hasPB
                                        ? 'grid-cols-1 md:grid-cols-2'
                                        : 'grid-cols-1',
                                ]"
                            >
                                <!-- Menu Alergi PK -->
                                <div
                                    v-if="al.hasPK"
                                    class="p-3.5 rounded-xl bg-white border border-amber-200/90 shadow-2xs space-y-2.5"
                                >
                                    <span
                                        class="text-xs font-black text-slate-900 block"
                                    >
                                        Menu {{ al.jenis }} Porsi Kecil (PK)
                                    </span>
                                    <div
                                        class="space-y-1 text-xs text-slate-700"
                                    >
                                        <div
                                            v-for="(sm, idx) in al.menuList"
                                            :key="idx"
                                            class="flex items-center gap-1.5"
                                        >
                                            <span
                                                class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"
                                            ></span>
                                            <span>{{ sm }}</span>
                                        </div>
                                    </div>
                                    <div
                                        class="pt-2 border-t border-slate-100 text-[11px] text-slate-600 grid grid-cols-3 sm:grid-cols-5 gap-1 font-medium"
                                    >
                                        <span
                                            >Energi:
                                            <strong
                                                >{{
                                                    al.akgPK.energi || 0
                                                }}
                                                Kkal</strong
                                            ></span
                                        >
                                        <span
                                            >Protein:
                                            <strong
                                                >{{
                                                    al.akgPK.protein || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Lemak:
                                            <strong
                                                >{{
                                                    al.akgPK.lemak || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Karbo:
                                            <strong
                                                >{{
                                                    al.akgPK.karbohidrat || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Serat:
                                            <strong
                                                >{{
                                                    al.akgPK.serat || 0
                                                }}g</strong
                                            ></span
                                        >
                                    </div>
                                </div>

                                <!-- Menu Alergi PB -->
                                <div
                                    v-if="al.hasPB"
                                    class="p-3.5 rounded-xl bg-white border border-amber-200/90 shadow-2xs space-y-2.5"
                                >
                                    <span
                                        class="text-xs font-black text-slate-900 block"
                                    >
                                        Menu {{ al.jenis }} Porsi Besar (PB)
                                    </span>
                                    <div
                                        class="space-y-1 text-xs text-slate-700"
                                    >
                                        <div
                                            v-for="(sm, idx) in al.menuList"
                                            :key="idx"
                                            class="flex items-center gap-1.5"
                                        >
                                            <span
                                                class="w-1.5 h-1.5 rounded-full bg-amber-600 shrink-0"
                                            ></span>
                                            <span>{{ sm }}</span>
                                        </div>
                                    </div>
                                    <div
                                        class="pt-2 border-t border-slate-100 text-[11px] text-slate-600 grid grid-cols-3 sm:grid-cols-5 gap-1 font-medium"
                                    >
                                        <span
                                            >Energi:
                                            <strong
                                                >{{
                                                    al.akgPB.energi || 0
                                                }}
                                                Kkal</strong
                                            ></span
                                        >
                                        <span
                                            >Protein:
                                            <strong
                                                >{{
                                                    al.akgPB.protein || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Lemak:
                                            <strong
                                                >{{
                                                    al.akgPB.lemak || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Karbo:
                                            <strong
                                                >{{
                                                    al.akgPB.karbohidrat || 0
                                                }}g</strong
                                            ></span
                                        >
                                        <span
                                            >Serat:
                                            <strong
                                                >{{
                                                    al.akgPB.serat || 0
                                                }}g</strong
                                            ></span
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- KARTU KEJADIAN MENONJOL -->
                <div
                    class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs space-y-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black text-slate-900 uppercase tracking-wider">
                            7. Kejadian Menonjol
                        </span>
                        <span class="px-2.5 py-0.5 rounded-md text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Nihil
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Tidak ada kejadian menonjol selama proses operasional dan penyaluran MBG.
                    </p>
                </div>
            </div>
                </div>

                <!-- KARTU DOKUMENTASI KEGIATAN WORK ORDER DI SAMPING KANAN (TERKONEKSI KE LAPORAN MINGGUAN) -->
                <div
                    v-if="localDokumentasiWorkOrder"
                    id="harian-dokumentasi-section"
                    class="lg:col-span-5 lg:sticky lg:top-3 bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden"
                >
                    <div class="px-4 sm:px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                            <ImageIcon class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider">
                                Dokumentasi Kegiatan
                            </h3>
                            <p class="text-[11px] text-slate-500 truncate">
                                Sinkron otomatis dengan <strong>Laporan Mingguan</strong> •
                                <span class="font-mono font-semibold text-slate-700">{{ localDokumentasiWorkOrder.nomor_wo }}</span>
                            </p>
                        </div>
                    </div>
                    <div class="p-4">
                        <WoDokumentasiPanel
                            :work-order="localDokumentasiWorkOrder"
                            grid-cols-class="grid-cols-2 sm:grid-cols-4 lg:grid-cols-3"
                            @files-changed="handleDokumentasiFilesChanged"
                        />
                    </div>
                </div>
            </div>
        </div>
        </Deferred>

        <!-- MODAL KIRIM LAPORAN (NARASI + FOTO DOKUMENTASI) KE WHATSAPP -->
        <Teleport to="body">
            <div
                v-if="waShareModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="wa-share-modal-title"
                @keydown.esc="!isPreparingWaShare && (waShareModalOpen = false)"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-2.5 sm:p-4 overflow-y-auto"
                @click.self="!isPreparingWaShare && (waShareModalOpen = false)"
            >
                <div class="w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden flex flex-col max-h-[92dvh] my-auto">
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 bg-emerald-50/90 border-b border-emerald-200/80 flex items-start justify-between gap-3 shrink-0">
                        <div class="flex items-start gap-2.5">
                            <div class="h-9 w-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                <Send class="h-4 w-4" />
                            </div>
                            <div>
                                <h3 id="wa-share-modal-title" class="text-sm font-extrabold text-slate-900">
                                    Kirim Laporan &amp; Dokumentasi ke WhatsApp
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Pilih foto dokumentasi yang ingin dikirim bersama narasi laporan harian.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="waShareModalOpen = false"
                            aria-label="Tutup modal kirim WhatsApp"
                            :disabled="isPreparingWaShare"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 space-y-4 flex-1 min-h-0 overflow-y-auto">
                        <!-- Pilihan Foto Dokumentasi -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-800">
                                    Pilih Foto Dokumentasi ({{ waSelectedPhotos.length }}/{{ waAvailablePhotos.length }} dipilih)
                                </span>
                                <div class="flex items-center gap-2 text-[11px] font-bold">
                                    <button
                                        type="button"
                                        @click="selectAllWaPhotos"
                                        class="text-blue-600 hover:underline cursor-pointer"
                                    >
                                        Pilih Semua
                                    </button>
                                    <span class="text-slate-300">•</span>
                                    <button
                                        type="button"
                                        @click="clearAllWaPhotos"
                                        class="text-slate-500 hover:underline cursor-pointer"
                                    >
                                        Kosongkan
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div
                                    v-for="foto in waAvailablePhotos"
                                    :key="foto.uuid"
                                    :class="[
                                        'relative aspect-[4/3] rounded-xl overflow-hidden border-2 transition-all group',
                                        waSelectedUuids.includes(foto.uuid)
                                            ? 'border-emerald-500 ring-2 ring-emerald-500/25'
                                            : 'border-slate-200 opacity-75 hover:opacity-100',
                                    ]"
                                >
                                    <button
                                        type="button"
                                        @click="toggleWaPhotoSelection(foto.uuid)"
                                        :aria-label="`Pilih foto ${foto.original_name}`"
                                        class="w-full h-full block cursor-pointer"
                                    >
                                        <img
                                            :src="foto.stream_url"
                                            :alt="foto.original_name"
                                            width="200"
                                            height="150"
                                            class="w-full h-full object-cover"
                                        />
                                        <span
                                            :class="[
                                                'absolute top-1.5 left-1.5 h-5 w-5 rounded-md flex items-center justify-center text-white text-[10px] font-bold shadow-xs',
                                                waSelectedUuids.includes(foto.uuid)
                                                    ? 'bg-emerald-600'
                                                    : 'bg-slate-900/65 border border-white/40',
                                            ]"
                                        >
                                            <Check v-if="waSelectedUuids.includes(foto.uuid)" class="h-3 w-3" />
                                        </span>
                                    </button>

                                    <button
                                        type="button"
                                        @click.stop="copySinglePhotoToClipboard(foto)"
                                        :disabled="copyingPhotoUuid === foto.uuid"
                                        title="Salin gambar untuk Ctrl+V di chat WhatsApp"
                                        class="absolute bottom-1.5 right-1.5 px-2 py-0.5 rounded-md bg-slate-900/85 hover:bg-slate-900 text-white text-[9.5px] font-bold inline-flex items-center gap-1 cursor-pointer shadow-xs"
                                    >
                                        <Loader2 v-if="copyingPhotoUuid === foto.uuid" class="h-2.5 w-2.5 animate-spin" />
                                        <Check v-else-if="copiedPhotoUuid === foto.uuid" class="h-2.5 w-2.5 text-emerald-400" />
                                        <Copy v-else class="h-2.5 w-2.5" />
                                        <span>{{ copiedPhotoUuid === foto.uuid ? "Tersalin" : "Salin Foto" }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Pratinjau Singkat Narasi -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-800">
                                    Pratinjau Narasi ({{ activeNarasiText.length }} karakter)
                                </span>
                                <button
                                    type="button"
                                    @click="copyToClipboard"
                                    class="text-[11px] font-bold text-primary hover:underline cursor-pointer inline-flex items-center gap-1"
                                >
                                    <Check v-if="isCopied" class="h-3 w-3 text-emerald-600" />
                                    <Copy v-else class="h-3 w-3" />
                                    <span>{{ isCopied ? "Narasi Tersalin!" : "Salin Narasi" }}</span>
                                </button>
                            </div>
                            <pre class="max-h-32 overflow-y-auto rounded-xl bg-slate-50 border border-slate-200 p-3 font-mono text-[11px] text-slate-700 whitespace-pre-wrap">{{ activeNarasiText }}</pre>
                        </div>

                        <p class="text-[11px] text-slate-600 leading-relaxed bg-slate-50 border border-slate-200/80 rounded-xl px-3 py-2">
                            <strong>Tips:</strong> Pada HP Android/iOS, tombol <strong>Bagikan Langsung</strong> mengirim teks &amp; foto sekaligus ke aplikasi WhatsApp. Pada Laptop/Desktop, gunakan <strong>Unduh Foto &amp; Buka WhatsApp</strong> (narasi otomatis terisi di WhatsApp, lalu tinggal lampirkan foto yang terunduh) atau klik <strong>Salin Foto</strong> lalu tekan <kbd class="px-1 py-0.5 bg-white border border-slate-300 rounded text-[10px]">Ctrl+V</kbd> di chat WhatsApp.
                        </p>
                    </div>

                    <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:flex-wrap sm:items-center sm:justify-end gap-2 shrink-0">
                        <Button
                            type="button"
                            variant="outline"
                            @click="openWhatsAppTextOnly"
                            :disabled="isPreparingWaShare"
                            class="w-full sm:w-auto justify-center h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Kirim Teks Saja
                        </Button>
                        <Button
                            v-if="canNativeShareFiles && waSelectedPhotos.length > 0"
                            type="button"
                            variant="outline"
                            @click="shareViaWebShare"
                            :disabled="isPreparingWaShare"
                            class="w-full sm:w-auto justify-center h-9 px-3.5 rounded-xl text-xs font-bold gap-1.5 cursor-pointer border-emerald-300 text-emerald-700 hover:bg-emerald-50"
                        >
                            <Loader2 v-if="isPreparingWaShare" class="h-3.5 w-3.5 animate-spin shrink-0" />
                            <Share2 v-else class="h-3.5 w-3.5 shrink-0" />
                            <span>Bagikan Langsung (Teks + Foto)</span>
                        </Button>
                        <Button
                            type="button"
                            @click="downloadPhotosAndOpenWhatsApp"
                            :disabled="isPreparingWaShare"
                            class="w-full sm:w-auto justify-center h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer bg-emerald-600 hover:bg-emerald-700 text-white"
                        >
                            <Loader2 v-if="isPreparingWaShare" class="h-3.5 w-3.5 animate-spin shrink-0" />
                            <Send v-else class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">
                                {{
                                    waSelectedPhotos.length > 0
                                        ? `Unduh ${waSelectedPhotos.length} Foto & Buka WhatsApp`
                                        : "Buka WhatsApp"
                                }}
                            </span>
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- MODAL BUAT DESAIN GAMBAR MENU HARIAN (PORTRAIT 4:5 • 1080 × 1350 .JPG) -->
        <MenuDesignGeneratorModal
            :show="isMenuDesignModalOpen"
            :work-order="localDokumentasiWorkOrder || workOrder"
            :selected-date="selectedDate"
            :nama-sppg="namaSppgDb"
            :nama-yayasan="namaYayasanDb"
            :menu-normal-text="menuNormalText"
            :menu-items="subMenuNormalList"
            :recipient-summary="posterRecipientSummary"
            :akg-p-b="akgPB"
            :akg-p-k="akgPK"
            :total-penerima-normal="totalPorsiKeseluruhan"
            @close="isMenuDesignModalOpen = false"
            @saved="handleDesainMenuSaved"
        />
    </AppLayout>
</template>
