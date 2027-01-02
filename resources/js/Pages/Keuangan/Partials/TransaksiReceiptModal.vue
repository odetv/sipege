<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { useToast } from "@/Services/toast";
import {
    X,
    Download,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
    Receipt,
} from "lucide-vue-next";
import jsPDF from "jspdf";
import { formatTanggalIndo } from "@/Services/exportPetugasHelper";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { formatNomorDokumenKeuangan, formatSppgTitleCase, downscaleLogoForPdf, formatKeuanganExportFilename, expandKuitansiRows } from "@/Services/keuanganBuktiConfig";
import { confirmLogoWarningIfNeeded, getPlaceholderLogoSvgDataUrl, getResolvedLogoUrl, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
const kopKiriPlaceholder = getPlaceholderLogoSvgDataUrl("kop_kiri");
const kopKananPlaceholder = getPlaceholderLogoSvgDataUrl("kop_kanan");

const props = defineProps({
    show: { type: Boolean, default: false },
    item: { type: Object, default: null },
    allRows: { type: Array, default: () => [] },
    unitSppg: { type: Object, default: null },
    pejabatSppg: { type: Object, default: () => ({}) },
    suppliers: { type: Array, default: () => [] },
    defaultPengawasKeuangan: { type: String, default: "Pengawas Keuangan" },
});

const emit = defineEmits(["close"]);

const isModalVisible = computed(() => Boolean(props.show));

// Formatters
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

// Fungsi Terbilang Rupiah Resmi
function angkaKeTerbilang(nilai) {
    const angka = Math.floor(Math.abs(Number(nilai) || 0));
    if (angka === 0) return "Nol";
    const satuan = [
        "",
        "Satu",
        "Dua",
        "Tiga",
        "Empat",
        "Lima",
        "Enam",
        "Tujuh",
        "Delapan",
        "Sembilan",
        "Sepuluh",
        "Sebelas",
    ];
    if (angka < 12) return satuan[angka];
    if (angka < 20) return angkaKeTerbilang(angka - 10) + " Belas";
    if (angka < 100) {
        const sisa = angka % 10;
        return (
            angkaKeTerbilang(Math.floor(angka / 10)) +
            " Puluh" +
            (sisa !== 0 ? " " + satuan[sisa] : "")
        );
    }
    if (angka < 200) {
        const sisa = angka - 100;
        return "Seratus" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000) {
        const sisa = angka % 100;
        return (
            angkaKeTerbilang(Math.floor(angka / 100)) +
            " Ratus" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 2000) {
        const sisa = angka - 1000;
        return "Seribu" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000000) {
        const sisa = angka % 1000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000)) +
            " Ribu" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 1000000000) {
        const sisa = angka % 1000000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000000)) +
            " Juta" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 1000000000000) {
        const sisa = angka % 1000000000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000000000)) +
            " Miliar" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    return (
        angkaKeTerbilang(Math.floor(angka / 1000000000000)) +
        " Triliun" +
        (angka % 1000000000000 !== 0 ? " " + angkaKeTerbilang(angka % 1000000000000) : "")
    );
}

function groupMultiBatchForReceipt(rows) {
    const grouped = [];
    const seenBatches = new Map();
    for (const row of rows || []) {
        const bId = row?.batch_uuid ? String(row.batch_uuid) : "";
        if (!bId) {
            grouped.push(row);
            continue;
        }
        if (!seenBatches.has(bId)) {
            const entry = {
                ...row,
                _multiItems: [row],
            };
            seenBatches.set(bId, entry);
            grouped.push(entry);
        } else {
            const existing = seenBatches.get(bId);
            existing._multiItems.push(row);
            existing.nominal = existing._multiItems.reduce((s, r) => s + (Number(r.nominal) || 0), 0);
        }
    }
    return grouped;
}

// List data kuitansi (ekspansi 1-per-1 jika ada daftar penerima, dan gabung per sesi Multi)
const receiptList = computed(() => {
    let base = [];
    if (props.item) {
        const bId = props.item.batch_uuid ? String(props.item.batch_uuid) : "";
        if (bId && Array.isArray(props.allRows) && props.allRows.length > 0) {
            const batchRows = props.allRows.filter((r) => String(r.batch_uuid || "") === bId);
            base = groupMultiBatchForReceipt(batchRows.length > 0 ? batchRows : [props.item]);
        } else {
            base = [props.item];
        }
    } else if (props.allRows && props.allRows.length > 0) {
        base = groupMultiBatchForReceipt(props.allRows);
    }
    return expandKuitansiRows(base);
});

const currentIndex = ref(0);
watch(
    () => props.item,
    () => {
        currentIndex.value = 0;
    }
);
watch(
    () => props.show,
    (val) => {
        if (val) currentIndex.value = 0;
    }
);

const currentItem = computed(() => {
    if (receiptList.value.length === 0) return null;
    return receiptList.value[currentIndex.value] || receiptList.value[0];
});

const toast = useToast();
const kopConfig = ref(getActiveKopConfig());
const lokasiKuitansi = computed(() => props.unitSppg?.kabupaten || props.unitSppg?.desa || "Lokasi Unit SPPG");
const namaPengawasKeuangan = computed(() => props.pejabatSppg?.pengawas_keuangan || props.unitSppg?.nama_pengawas_keuangan || props.defaultPengawasKeuangan || "Pengawas Keuangan");
const isGeneratingPdf = ref(false);

const handleKeydown = (e) => {
    if (e.key === "Escape" && isModalVisible.value) {
        emit("close");
    }
};

onMounted(() => window.addEventListener("keydown", handleKeydown));
onUnmounted(() => window.removeEventListener("keydown", handleKeydown));

const fullSppgName = computed(() => {
    const raw = kopConfig.value?.nama_instansi_1 || props.unitSppg?.nama_sppg || props.unitSppg?.nama || "Satuan Pelayanan Pemenuhan Gizi (SPPG)";
    return formatSppgTitleCase(raw);
});

function getNomorKuitansi(row, idx) {
    return formatNomorDokumenKeuangan(row, "KUI", idx, props.unitSppg);
}

function resolveSupplierForRow(row) {
    const suppliers = props.suppliers || [];
    if (row?.supplier_id) {
        const byId = suppliers.find((s) => String(s.id) === String(row.supplier_id));
        if (byId) return byId;
    }
    const vendorName = (row?.vendor || row?.supplier?.nama_usaha || "").trim().toLowerCase();
    if (vendorName && vendorName !== "-") {
        const byName = suppliers.find((s) => (s.nama_usaha || "").trim().toLowerCase() === vendorName);
        if (byName) return byName;
    }
    return row?.supplier || {};
}

function getNamaDagangPenerima(row) {
    if (!row) return "";
    if (row._recipient_item) {
        return row._recipient_item.jabatan && row._recipient_item.jabatan !== "-" ? row._recipient_item.jabatan : "";
    }
    const supObj = resolveSupplierForRow(row);
    if (supObj?.nama_usaha) return supObj.nama_usaha;
    if (row.supplier_id && row.vendor && row.vendor !== "-") return row.vendor;
    const pList = Array.isArray(row.snapshot_supplier?.penerima_list) ? row.snapshot_supplier.penerima_list : [];
    if (pList.length === 1 && pList[0]?.jabatan && pList[0].jabatan !== "-") return pList[0].jabatan;
    return "";
}

function getNamaPenerima(row) {
    if (!row) return "Penerima";
    if (row._recipient_item) {
        return row._recipient_item.nama && row._recipient_item.nama !== "-" ? row._recipient_item.nama : "Penerima";
    }
    const supObj = resolveSupplierForRow(row);
    const ownerName = supObj?.nama_sesuai_nib || supObj?.nama_pemilik_rekening || supObj?.nama_pemilik;
    if (ownerName) return ownerName;
    const pList = Array.isArray(row.snapshot_supplier?.penerima_list) ? row.snapshot_supplier.penerima_list : [];
    if (pList.length === 1 && pList[0]?.nama && pList[0].nama !== "-") return pList[0].nama;
    if (row.vendor && row.vendor !== "-") return row.vendor;
    const kat = String(row.kategori || "");
    if (kat === "Gaji Pengawas Gizi") return props.pejabatSppg?.pengawas_gizi || props.unitSppg?.nama_pengawas_gizi || "Pengawas Gizi SPPG";
    if (kat === "Gaji Pengawas Keuangan") return props.pejabatSppg?.pengawas_keuangan || props.unitSppg?.nama_pengawas_keuangan || "Pengawas Keuangan SPPG";
    if (kat === "Gaji Relawan") return "Relawan SPPG";
    if (kat === "Insentif PIC PM") return "PIC Penerima Manfaat";
    if (kat === "Insentif Fasilitas") return props.unitSppg?.nama_mitra || props.unitSppg?.nama_yayasan || "Pengelola Fasilitas / Mitra";
    if (kat === "Dana Bantuan Pemerintah") return "Badan Gizi Nasional (BGN)";
    return "Penerima";
}

function getUraianPembayaran(row) {
    if (!row) return "-";
    const parts = [];
    if (Array.isArray(row._multiItems) && row._multiItems.length > 1) {
        const itemDescriptions = row._multiItems.map((it) => {
            const nm = String(it.nama_transaksi || "-").trim();
            const volText = (it.volume || it.qty) ? `${it.volume || it.qty} ${it.satuan && it.satuan !== "-" ? it.satuan : "Kg"}` : "";
            const nomText = formatRupiah(Number(it.nominal) || 0);
            const ketClean = it.keterangan && it.keterangan !== "-" ? String(it.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim() : "";
            const detail = [volText, nomText, ketClean].filter(Boolean).join(" - ");
            return detail ? `${nm} (${detail})` : nm;
        });
        parts.push(`Pembelian ${itemDescriptions.join(", ")}`);
    } else {
        if (row.nama_transaksi) {
            const nm = String(row.nama_transaksi).trim();
            const isAlreadyPaymentTitle = /^(pembayaran|gaji|insentif|dana|honor)/i.test(nm);
            parts.push(isAlreadyPaymentTitle ? nm : `Pembelian ${nm}`);
        }
        if (!row._recipient_item && (row.volume || row.qty)) {
            parts.push(`(${row.volume || row.qty} ${row.satuan && row.satuan !== '-' ? row.satuan : 'Kg'})`);
        }
    }
    if (row.kategori) {
        parts.push(`- Kategori ${row.kategori}`);
    }
    const rec = row._recipient_item || (Array.isArray(row.snapshot_supplier?.penerima_list) && row.snapshot_supplier.penerima_list.length === 1 ? row.snapshot_supplier.penerima_list[0] : null);
    if (rec && rec.nama) {
        const satPm = rec.satuan_pm || (String(rec.jabatan || "").toLowerCase().includes("posyandu") ? "PM" : "Siswa");
        const pmPerHari = Number(rec.jumlah_pm) || 0;
        const hariKerja = Number(rec.hari_kerja) || 0;
        const totalPmAkum = Number(rec.total_pm_akumulasi) || (pmPerHari * hariKerja);
        const detailParts = [
            rec.jabatan && rec.jabatan !== "-" ? rec.jabatan : null,
            pmPerHari > 0 ? `${pmPerHari.toLocaleString("id-ID")} ${satPm}/hari` : null,
            hariKerja > 0 ? `${hariKerja} hari kerja` : null,
            totalPmAkum > 0 ? `Total ${totalPmAkum.toLocaleString("id-ID")} ${satPm}` : null,
        ].filter(Boolean);
        parts.push(`Penerima: ${rec.nama}${detailParts.length ? ` (${detailParts.join(", ")})` : ""}`);
        if (Array.isArray(rec.rincian_harian) && rec.rincian_harian.length > 0) {
            const harianText = rec.rincian_harian
                .map((h) => {
                    try {
                        const d = new Date(h.tanggal);
                        const lbl = isNaN(d.getTime()) ? h.tanggal : d.toLocaleDateString("id-ID", { day: "2-digit", month: "short" });
                        return `${lbl}: ${Number(h.jumlah || 0).toLocaleString("id-ID")} ${satPm}`;
                    } catch {
                        return `${h.tanggal}: ${h.jumlah} ${satPm}`;
                    }
                })
                .join(", ");
            parts.push(`| Rincian Harian: ${harianText}`);
        }
    } else if (row.vendor && row.vendor !== "-") {
        const label = row.supplier_id ? "Supplier" : "Penerima";
        parts.push(`${label}: ${row.vendor}`);
    }
    if (!row._recipient_item && !(Array.isArray(row._multiItems) && row._multiItems.length > 1) && row.keterangan && row.keterangan !== "-") {
        const cleanKet = String(row.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim();
        if (cleanKet) parts.push(`- ${cleanKet}`);
    }
    return parts.join(" ");
}

async function downloadPdfKwitansi(singleOnly = false) {
    const items = singleOnly && currentItem.value ? [currentItem.value] : receiptList.value;
    if (items.length === 0) {
        toast.warning("Tidak ada data transaksi untuk diunduh kuitansinya.");
        return;
    }

    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Kuitansi Transaksi PDF");
    if (!confirmed) return;
    isGeneratingPdf.value = true;

    try {
        const kopLogos = await resolveKopLogosForExport(kopConfig.value);
        const logoKiriSmall = kopLogos.kiri?.dataUrl ? await downscaleLogoForPdf(kopLogos.kiri.dataUrl, 120) : null;
        const logoKananSmall = kopLogos.kanan?.dataUrl ? await downscaleLogoForPdf(kopLogos.kanan.dataUrl, 120) : null;
        const doc = new jsPDF({
            orientation: "portrait",
            unit: "mm",
            format: "a4",
            compress: true,
        });

        items.forEach((row, idx) => {
            if (idx > 0) {
                doc.addPage();
            }

            const noKwt = getNomorKuitansi(row, idx);

            // 1. Kop Dokumen Resmi (cek Pribadi -> Publik)
            try {
                if (logoKiriSmall) {
                    doc.addImage(logoKiriSmall, "JPEG", 18, 14, 18, 18, "kop_kiri", "FAST");
                }
            } catch (e) {}

            try {
                if (logoKananSmall) {
                    doc.addImage(logoKananSmall, "JPEG", 174, 14, 18, 18, "kop_kanan", "FAST");
                }
            } catch (e) {}

            doc.setFont("times", "bold");
            doc.setFontSize(11.5);
            doc.setTextColor(0, 0, 0);
            doc.text(
                (kopConfig.value?.nama_instansi_1 || props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)").toUpperCase(),
                105,
                18.5,
                { align: "center" }
            );

            const instansi2Pdf = (kopConfig.value?.nama_instansi_2 || props.unitSppg?.nama_yayasan || "").toUpperCase();
            if (instansi2Pdf) {
                doc.setFontSize(10.5);
                doc.text(instansi2Pdf, 105, 23.5, { align: "center" });
            }

            doc.setFont("times", "normal");
            doc.setFontSize(8.5);
            doc.setTextColor(30, 41, 59);
            const alamatPdf = kopConfig.value?.alamat_lengkap || props.unitSppg?.alamat_lengkap || "";
            if (alamatPdf) {
                doc.text(alamatPdf, 105, 28, { align: "center" });
            }

            const emailStr = (kopConfig.value?.email || props.unitSppg?.email) ? `E-mail: ${kopConfig.value?.email || props.unitSppg?.email}` : "";
            if (emailStr) {
                doc.text(emailStr, 105, 32, { align: "center" });
            }

            // Garis Ganda Pembatas Kop
            doc.setDrawColor(0, 0, 0);
            doc.setLineWidth(0.6);
            doc.line(18, 36, 192, 36);
            doc.setLineWidth(0.2);
            doc.line(18, 37, 192, 37);

            // 2. Judul K U I T A N S I & Nomor
            doc.setFont("times", "bold");
            doc.setFontSize(15);
            doc.setTextColor(0, 0, 0);
            doc.text("K U I T A N S I", 105, 47, { align: "center" });

            doc.setLineWidth(0.4);
            doc.line(82, 48.5, 128, 48.5);

            doc.setFont("times", "normal");
            doc.setFontSize(10.5);
            doc.setTextColor(30, 41, 59);
            doc.text(noKwt, 105, 54, { align: "center" });

            // 3. Rincian Badan Kuitansi
            let curY = 66;
            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.setTextColor(0, 0, 0);

            // Baris 1: Sudah Terima dari
            doc.text("Sudah Terima dari", 20, curY);
            doc.text(":", 58, curY);
            doc.text(`Pengawas Keuangan ${fullSppgName.value}`, 62, curY);

            curY += 5.5;
            doc.setFont("times", "normal");
            doc.text("ID SPPG : ", 62, curY);
            const idW = doc.getTextWidth("ID SPPG : ");
            doc.setFont("times", "bold");
            doc.text(props.unitSppg?.id_sppg || "-", 62 + idW, curY);

            // Baris 2: Uang Sejumlah
            curY += 10.5;
            doc.setFont("times", "normal");
            doc.text("Uang Sejumlah", 20, curY);
            doc.text(":", 58, curY);

            doc.setFont("times", "italic");
            doc.setFontSize(10.5);
            const terbilangText = `${angkaKeTerbilang(row.nominal || 0)} Rupiah`;
            const terbilangLines = doc.splitTextToSize(terbilangText, 122);
            const boxH = Math.max(9, terbilangLines.length * 4.8 + 4.5);

            doc.setFillColor(248, 250, 252);
            doc.setDrawColor(203, 213, 225);
            doc.setLineWidth(0.25);
            doc.roundedRect(62, curY - 5, 128, boxH, 1.5, 1.5, "FD");

            doc.setTextColor(15, 23, 42);
            doc.text(terbilangLines, 65, curY);

            // Nominal Rp
            curY += boxH + 4.5;
            doc.setFont("times", "bold");
            doc.setFontSize(13);
            doc.setTextColor(0, 0, 0);
            doc.text(`Rp. ${formatRibuan(row.nominal || 0)},-`, 62, curY);

            // Baris 3: Untuk Pembayaran
            curY += 10.5;
            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.text("Untuk Pembayaran", 20, curY);
            doc.text(":", 58, curY);

            const ketText = getUraianPembayaran(row);
            const ketLines = doc.splitTextToSize(ketText, 128);
            doc.text(ketLines, 62, curY);

            // 4. Tanda Tangan 2 Kolom (Dinaikkan dengan gap proporsional)
            const sigY = curY + ketLines.length * 5.2 + 16;
            const tglBayar = row.tanggal ? formatTanggalIndo(row.tanggal) : formatTanggalIndo(new Date());

            // Tanggal di atas kolom kanan
            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.text(
                `${lokasiKuitansi.value}, ${tglBayar}`,
                152,
                sigY,
                { align: "center" }
            );

            // Kolom Kiri: Pengawas Keuangan SPPG
            doc.text("Pengawas Keuangan", 58, sigY + 6, { align: "center" });
            doc.text(fullSppgName.value, 58, sigY + 11.5, { align: "center" });

            // Tanda Tangan Kiri
            doc.setFont("times", "bold");
            const namaKiri = `( ${namaPengawasKeuangan.value} )`;
            doc.text(namaKiri, 58, sigY + 42, { align: "center" });
            const namaKiriW = doc.getTextWidth(namaKiri);
            doc.setLineWidth(0.3);
            doc.line(58 - namaKiriW / 2, sigY + 43, 58 + namaKiriW / 2, sigY + 43);

            // Kolom Kanan: Yang Menerima (Supplier / Rekanan)
            const namaDagang = getNamaDagangPenerima(row);
            doc.setFont("times", "normal");
            doc.text("Yang Menerima,", 152, sigY + 6, { align: "center" });
            if (namaDagang) {
                doc.text(namaDagang, 152, sigY + 11.5, { align: "center" });
            }

            doc.setFont("times", "bold");
            const penerimaNama = getNamaPenerima(row);
            const namaKanan = `( ${penerimaNama} )`;
            doc.text(namaKanan, 152, sigY + 42, { align: "center" });
            const namaKananW = doc.getTextWidth(namaKanan);
            doc.setLineWidth(0.3);
            doc.line(152 - namaKananW / 2, sigY + 43, 152 + namaKananW / 2, sigY + 43);
        });

        const firstDate = items[0]?.tanggal || new Date().toISOString().slice(0, 10);
        const lastDate = items[items.length - 1]?.tanggal || firstDate;
        const fileName =
            singleOnly && items[0]
                ? formatKeuanganExportFilename("Kuitansi", props.unitSppg, firstDate, firstDate, "pdf", getNamaDagangPenerima(items[0]) || items[0].kategori || "Transaksi")
                : formatKeuanganExportFilename("Rekap Kuitansi", props.unitSppg, firstDate, lastDate, "pdf");

        doc.save(fileName);
    } catch (e) {
        toast.error("Gagal mengunduh PDF kuitansi: " + (e?.message || "kesalahan tidak diketahui"));
    } finally {
        isGeneratingPdf.value = false;
    }
}

function printReceipt() {
    window.print();
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="isModalVisible"
            role="dialog"
            aria-modal="true"
            aria-labelledby="transaksi-receipt-modal-title"
            class="fixed inset-0 z-[99999] overflow-y-auto"
        >
            <div
                class="fixed inset-0 bg-slate-950/60 transition-opacity cursor-pointer"
                @click="$emit('close')"
            ></div>

            <div class="relative min-h-[100dvh] flex items-center justify-center p-2 sm:p-5">
                <div
                    class="relative w-full max-w-4xl bg-white rounded-2xl sm:rounded-3xl shadow-lg border border-slate-200 overflow-hidden flex flex-col max-h-[92dvh]"
                    @click.stop
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 sm:px-6 py-3 sm:py-4 border-b border-slate-200 bg-slate-50 shrink-0">
                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                            <div class="p-2 sm:p-2.5 rounded-xl sm:rounded-2xl bg-emerald-100 text-emerald-800 shadow-2xs shrink-0">
                                <Receipt class="h-5 w-5 sm:h-6 sm:w-6" aria-hidden="true" />
                            </div>
                            <div class="min-w-0">
                                <h1 id="transaksi-receipt-modal-title" class="text-sm sm:text-lg font-bold text-slate-900 tracking-tight truncate">
                                    Kuitansi Pembayaran Transaksi Keuangan
                                </h1>
                                <p class="text-[11px] sm:text-xs text-slate-600 font-medium truncate">
                                    Format resmi kuitansi tanda terima pengeluaran/pembiayaan SPPG
                                    <span v-if="receiptList.length > 1" class="font-bold text-emerald-700">
                                        ({{ receiptList.length }} Kuitansi)
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                            <div v-if="receiptList.length > 1" class="flex items-center gap-1.5 mr-2 bg-white px-2 py-1 rounded-xl border border-slate-200 text-xs font-bold text-slate-700">
                                <button
                                    type="button"
                                    :disabled="currentIndex === 0"
                                    @click="currentIndex--"
                                    aria-label="Lembar sebelumnya"
                                    class="h-8 w-8 flex items-center justify-center rounded-lg hover:bg-slate-100 disabled:opacity-30 cursor-pointer"
                                    title="Lembar Sebelumnya"
                                >
                                    <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <span class="tabular-nums">{{ currentIndex + 1 }} / {{ receiptList.length }}</span>
                                <button
                                    type="button"
                                    :disabled="currentIndex === receiptList.length - 1"
                                    @click="currentIndex++"
                                    aria-label="Lembar berikutnya"
                                    class="h-8 w-8 flex items-center justify-center rounded-lg hover:bg-slate-100 disabled:opacity-30 cursor-pointer"
                                    title="Lembar Berikutnya"
                                >
                                    <ChevronRight class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>

                            <button
                                type="button"
                                @click="$emit('close')"
                                aria-label="Tutup modal kuitansi"
                                class="h-10 w-10 flex items-center justify-center text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer"
                            >
                                <X class="h-5 w-5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div class="p-4 sm:p-6 overflow-y-auto bg-slate-100 flex-1 space-y-4">
                        <div v-if="currentItem" class="max-w-[760px] mx-auto bg-white p-6 sm:p-10 rounded-2xl shadow-sm border border-slate-200 text-slate-900 font-serif relative">
                            <div class="relative text-center border-b-2 border-black pb-2 mb-6 px-12 sm:px-16">
                                <div class="absolute left-0 top-0">
                                    <img :src="getResolvedLogoUrl('kop_kiri')" alt="Logo Kiri" width="56" height="56" class="h-10 w-10 sm:h-14 sm:w-14 object-contain" @error="$event.target.src = kopKiriPlaceholder" />
                                </div>
                                <div class="absolute right-0 top-0">
                                    <img :src="getResolvedLogoUrl('kop_kanan')" alt="Logo Kanan" width="56" height="56" class="h-10 w-10 sm:h-14 sm:w-14 object-contain" @error="$event.target.src = kopKananPlaceholder" />
                                </div>
                                <h2 class="font-bold text-sm sm:text-base uppercase tracking-wider text-black">
                                    {{ kopConfig?.nama_instansi_1 || unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)" }}
                                </h2>
                                <h3 v-if="kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan" class="font-bold text-xs sm:text-sm uppercase tracking-wide text-black mt-0.5">
                                    {{ kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan }}
                                </h3>
                                <p v-if="kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || kopConfig?.email || unitSppg?.email" class="text-xs text-slate-700 mt-1 max-w-lg mx-auto font-sans">
                                    {{ kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || "" }}
                                    <span v-if="kopConfig?.email || unitSppg?.email"> | E-mail: {{ kopConfig?.email || unitSppg?.email }}</span>
                                </p>
                            </div>

                            <div class="text-center mb-6">
                                <h2 class="text-lg sm:text-xl font-bold tracking-wider underline uppercase">
                                    KUITANSI
                                </h2>
                                <p class="text-xs font-sans text-slate-600 mt-1 font-semibold">
                                    {{ getNomorKuitansi(currentItem, currentIndex) }}
                                </p>
                            </div>

                            <!-- Baris Rincian Kuitansi -->
                            <div class="space-y-4 text-xs sm:text-sm leading-relaxed">
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-1 sm:gap-2">
                                    <div class="sm:col-span-3 font-semibold text-slate-700">Sudah Terima dari</div>
                                    <div class="hidden sm:block sm:col-span-1 text-center font-bold">:</div>
                                    <div class="sm:col-span-8 font-medium">
                                        Pengawas Keuangan {{ fullSppgName }}
                                        <div class="text-[11px] font-sans font-bold text-slate-600 mt-0.5">
                                            ID SPPG: <span class="text-slate-900">{{ unitSppg?.id_sppg || "-" }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-1 sm:gap-2">
                                    <div class="sm:col-span-3 font-semibold text-slate-700">Uang Sejumlah</div>
                                    <div class="hidden sm:block sm:col-span-1 text-center font-bold">:</div>
                                    <div class="sm:col-span-8">
                                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl italic font-serif text-slate-800 font-bold">
                                            {{ angkaKeTerbilang(currentItem.nominal || 0) }} Rupiah
                                        </div>
                                        <div class="mt-2 text-base font-black font-sans text-emerald-800">
                                            {{ formatRupiah(currentItem.nominal) }}
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-1 sm:gap-2">
                                    <div class="sm:col-span-3 font-semibold text-slate-700">Untuk Pembayaran</div>
                                    <div class="hidden sm:block sm:col-span-1 text-center font-bold">:</div>
                                    <div class="sm:col-span-8 font-medium text-slate-900 leading-normal">
                                        {{ getUraianPembayaran(currentItem) }}
                                    </div>
                                </div>
                            </div>

                            <!-- Tanda Tangan Kuitansi -->
                            <div class="mt-12 pt-6 grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs sm:text-sm">
                                <div class="text-center space-y-1">
                                    <p class="font-sans font-medium text-slate-600">Pengawas Keuangan</p>
                                    <p class="font-bold text-slate-900">{{ fullSppgName }}</p>
                                    <div class="h-20"></div>
                                    <p class="font-bold underline text-slate-900">
                                        ( {{ namaPengawasKeuangan }} )
                                    </p>
                                </div>

                                <div class="text-center space-y-1">
                                    <p class="font-sans font-medium text-slate-600">
                                        {{ lokasiKuitansi }}, {{ currentItem.tanggal ? formatTanggalIndo(currentItem.tanggal) : formatTanggalIndo(new Date()) }}
                                    </p>
                                    <p class="font-bold text-slate-900">Yang Menerima,</p>
                                    <p v-if="getNamaDagangPenerima(currentItem)" class="font-bold text-slate-900">
                                        {{ getNamaDagangPenerima(currentItem) }}
                                    </p>
                                    <div class="h-20"></div>
                                    <p class="font-bold underline text-slate-900">
                                        ( {{ getNamaPenerima(currentItem) }} )
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Modal Actions -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 px-4 sm:px-6 py-3 sm:py-4 border-t border-slate-200 bg-white shrink-0">
                        <div class="flex items-center justify-center sm:justify-start gap-2 w-full sm:w-auto">
                            <span class="text-[11px] sm:text-xs text-slate-600 font-semibold tabular-nums">
                                Total: {{ receiptList.length }} Kuitansi | {{ formatRupiah(receiptList.reduce((sum, r) => sum + (Number(r.nominal) || 0), 0)) }}
                            </span>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto sm:justify-end">
                            <button
                                type="button"
                                @click="$emit('close')"
                                class="w-full sm:w-auto h-9 sm:h-10 px-4 text-xs font-semibold rounded-xl border border-slate-200 sm:border-transparent text-slate-700 hover:bg-slate-100 cursor-pointer text-center"
                            >
                                Tutup
                            </button>
                            <button
                                v-if="receiptList.length > 1"
                                type="button"
                                @click="downloadPdfKwitansi(true)"
                                :disabled="isGeneratingPdf"
                                class="w-full sm:w-auto h-9 sm:h-10 px-4 text-xs font-semibold rounded-xl border border-emerald-300 text-emerald-800 hover:bg-emerald-50 flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
                                title="Download hanya lembar yang sedang dilihat saat ini"
                            >
                                <Download class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Unduh Lembar Ini (.pdf)</span>
                            </button>
                            <button
                                type="button"
                                @click="downloadPdfKwitansi(false)"
                                :disabled="isGeneratingPdf"
                                class="w-full sm:w-auto h-9 sm:h-10 px-5 text-xs font-semibold rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white shadow-2xs flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                            >
                                <RefreshCw v-if="isGeneratingPdf" class="h-4 w-4 animate-spin shrink-0" aria-hidden="true" />
                                <Download v-else class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="truncate">{{ isGeneratingPdf ? 'Menyiapkan PDF...' : (receiptList.length > 1 ? `Unduh Semua (${receiptList.length} Hal PDF)` : 'Unduh Kuitansi (PDF)') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

