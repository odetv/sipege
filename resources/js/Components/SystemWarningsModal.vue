<script setup>
import { ref, computed, nextTick, watch, onMounted, onUnmounted } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { AlertCircle, AlertTriangle } from "lucide-vue-next";
import { usePermissions } from "@/Services/permissions";

const page = usePage();
const { can } = usePermissions();

const showModal = ref(false);
const modalPanelRef = ref(null);
let openTimer = null;
let previousFocusedElement = null;

function getSessionKey() {
    const userId = page.props.auth?.user?.id || "guest";
    const unitId = page.props.unitSppg?.id || "0";
    return `sipege_startup_warnings_seen_v1_u${userId}_s${unitId}`;
}

function resolveRouteHref(routeName, routeParams = {}) {
    try {
        if (typeof route === "function") {
            return route(routeName, routeParams, false);
        }
    } catch {
        return null;
    }
    return null;
}

const unitDisplayName = computed(() => page.props?.unitSppg?.nama || "unit SPPG Anda");

const missingRequiredLogoSlots = computed(() => {
    const map = page.props?.resolvedLogos || {};
    return Object.values(map).filter(
        (entry) => entry && entry.required_for_export !== false && !entry.is_filled,
    );
});

const warningItems = computed(() => {
    if (page.props?.auth?.isSuperAdmin || !page.props?.unitSppg?.id) {
        return [];
    }

    const items = [];

    const pAlert = page.props?.periodeAlert;
    if (pAlert && pAlert.should_show) {
        let statusLabel = "Segera Berakhir (H-1)";
        let timingText = "tersisa 1 hari lagi";
        if (pAlert.is_expired) {
            const daysLate = Math.abs(Number(pAlert.days_remaining || 0));
            statusLabel = `Berakhir ${daysLate} Hari Lalu`;
            timingText = `berakhir ${daysLate} hari yang lalu`;
        } else if (pAlert.is_last_day) {
            statusLabel = "Hari Terakhir (H-0)";
            timingText = "berakhir hari ini";
        }

        items.push({
            id: "periode",
            priorityRank: pAlert.is_expired ? 0 : 1,
            title: pAlert.is_expired
                ? `Periode ${pAlert.nomor_periode} Telah Berakhir`
                : `Periode ${pAlert.nomor_periode} Segera Berakhir`,
            statusLabel,
            tone: pAlert.is_expired ? "rose" : "amber",
            description: `Periode ${pAlert.nomor_periode} (${pAlert.tanggal_mulai_indo} s.d. ${pAlert.tanggal_selesai_indo}) ${timingText}, sedangkan Periode ${pAlert.next_nomor_periode} belum dibuat.`,
            actionLabel: "Buat Periode Baru",
            href: can("data_master", "menu_periode")
                ? resolveRouteHref("periode.index", { action: "tambah" })
                : null,
        });
    }

    if (page.props?.kasBankStatus?.missing_rekening) {
        items.push({
            id: "kas_bank",
            priorityRank: 0,
            title: "Rekening Bank (VA) SPPG Belum Diisi",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                "Belum ada rekening Virtual Account aktif pada Kas & Bank. Lengkapi data rekening bank SPPG terlebih dahulu.",
            actionLabel: "Isi Rekening Bank",
            href: can("data_master", "menu_kas_bank")
                ? resolveRouteHref("kas-bank.index")
                : null,
        });
    }

    if (missingRequiredLogoSlots.value.length > 0) {
        const slotNames = missingRequiredLogoSlots.value
            .map((s) => s.short_label || s.label)
            .filter(Boolean)
            .join(", ");

        items.push({
            id: "aset_digital",
            priorityRank: 2,
            title: `${missingRequiredLogoSlots.value.length} Logo Wajib Aset Digital Belum Diisi`,
            statusLabel: `${missingRequiredLogoSlots.value.length} Slot Kosong`,
            tone: "amber",
            description: `Slot belum terisi: ${slotNames}. Dokumen ekspor dan cetak tampil tanpa logo tersebut sampai dilengkapi.`,
            actionLabel: "Atur Aset Digital",
            href: can("aset_digital")
                ? resolveRouteHref("aset-digital.logo") || resolveRouteHref("aset-digital.index")
                : null,
        });
    }

    const ymWarn = page.props?.yayasanMitraWarning;
    if (ymWarn && ymWarn.has_warning) {
        const missYayasan = Array.isArray(ymWarn.missing_yayasan) ? ymWarn.missing_yayasan : [];
        if (missYayasan.length > 0) {
            items.push({
                id: "identitas_yayasan",
                priorityRank: 0,
                title: "Data Yayasan Belum Lengkap",
                statusLabel: `${missYayasan.length} Kolom Wajib`,
                tone: "rose",
                description: `Kolom Data Yayasan belum diisi: ${missYayasan.slice(0, 5).join(", ")}${missYayasan.length > 5 ? ` (+${missYayasan.length - 5} lainnya)` : ""}.`,
                actionLabel: "Isi Data Yayasan",
                href: can("dashboard", "tab_yayasan")
                    ? resolveRouteHref("dashboard", { tab: "yayasan" })
                    : null,
            });
        }

        const missMitra = Array.isArray(ymWarn.missing_mitra) ? ymWarn.missing_mitra : [];
        if (missMitra.length > 0) {
            items.push({
                id: "identitas_mitra",
                priorityRank: 0,
                title: "Data Mitra SPPG Belum Lengkap",
                statusLabel: `${missMitra.length} Kolom Wajib`,
                tone: "rose",
                description: `Kolom Data Mitra belum diisi: ${missMitra.join(", ")}.`,
                actionLabel: "Isi Data Mitra",
                href: can("dashboard", "tab_mitra")
                    ? resolveRouteHref("dashboard", { tab: "mitra" })
                    : null,
            });
        }
    }

    const gmWarn = page.props?.giziManualDokumenWarning;
    if (gmWarn && gmWarn.has_warning && Number(gmWarn.incomplete_count || 0) > 0) {
        const menuList = Array.isArray(gmWarn.incomplete_menus) ? gmWarn.incomplete_menus : [];
        const menuNames = menuList
            .map((m) => `${m.nama_menu || m.nomor_wo} (kurang ${m.missing_count})`)
            .join(", ");
        items.push({
            id: "gizi_manual_dokumen",
            priorityRank: 0,
            title: `${gmWarn.incomplete_count} Menu Manual Belum Lengkap Dokumen Wajib`,
            statusLabel: "Wajib",
            tone: "rose",
            description: `Menu rancang manual wajib melengkapi 4 dokumen (PO Bahan Pangan, Food Cost, Kandungan Gizi, Catatan Kerja) berformat Excel/Word/PDF maks. 100 KB.${menuNames ? ` Menu: ${menuNames}.` : ""}`,
            actionLabel: "Lengkapi di Daftar Menu",
            href: can("gizi", "menu_daftar_menu")
                ? resolveRouteHref("gizi.daftar-menu")
                : null,
        });
    }

    const supWarn = page.props?.supplierWarning;
    if (supWarn && supWarn.has_warning) {
        if (supWarn.is_empty) {
            items.push({
                id: "supplier",
                priorityRank: 0,
                title: "Data Supplier Masih Kosong",
                statusLabel: "Wajib",
                tone: "rose",
                description:
                    "Belum ada supplier terdaftar pada unit SPPG ini. Tambahkan minimal satu supplier beserta NIB, NPWP, dan rekening.",
                actionLabel: "Tambah Supplier",
                href: can("data_master", "menu_supplier")
                    ? resolveRouteHref("supplier.index")
                    : null,
            });
        } else if (Number(supWarn.incomplete_count || 0) > 0) {
            const names = Array.isArray(supWarn.incomplete_names) ? supWarn.incomplete_names.filter(Boolean) : [];
            const extraCount = Number(supWarn.incomplete_count) - names.length;
            const previewNames = names.length > 0
                ? `: ${names.join(", ")}${extraCount > 0 ? ` (+${extraCount} lainnya)` : ""}`
                : "";
            items.push({
                id: "supplier",
                priorityRank: 2,
                title: `${supWarn.incomplete_count} Data Supplier Belum Lengkap`,
                statusLabel: `${supWarn.incomplete_count} Belum Lengkap`,
                tone: "amber",
                description: `Kolom atau berkas wajib belum lengkap (NIB, PDF NIB, Nama Sesuai NIB, NPWP, PDF NPWP, Bank, No. Rekening, Pemilik Rekening, atau PDF PKS)${previewNames}.`,
                actionLabel: "Lengkapi Supplier",
                href: can("data_master", "menu_supplier")
                    ? resolveRouteHref("supplier.index", { status: "incomplete" })
                    : null,
            });
        }

        if (Number(supWarn.missing_pks_count || 0) > 0) {
            const pksNames = Array.isArray(supWarn.missing_pks_names) ? supWarn.missing_pks_names.filter(Boolean) : [];
            const extraPks = Number(supWarn.missing_pks_count) - pksNames.length;
            const previewPks = pksNames.length > 0
                ? `: ${pksNames.join(", ")}${extraPks > 0 ? ` (+${extraPks} lainnya)` : ""}`
                : "";
            items.push({
                id: "supplier_pks",
                priorityRank: 1,
                title: `${supWarn.missing_pks_count} Supplier Belum Upload PKS`,
                statusLabel: "PKS Wajib",
                tone: "rose",
                description: `File PDF PKS yang sudah ditandatangani belum diupload untuk${previewPks || " supplier terdaftar"}.`,
                actionLabel: "Upload PKS Supplier",
                href: can("data_master", "menu_supplier")
                    ? resolveRouteHref("supplier.index")
                    : null,
            });
        }
    }

    const setupWarn = page.props?.setupMandatoryWarning;
    if (setupWarn?.missing_periode) {
        items.push({
            id: "periode_empty",
            priorityRank: 0,
            title: "Data Periode Masih Kosong",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                "Belum ada periode operasional pada unit SPPG ini. Tambahkan minimal satu periode terlebih dahulu.",
            actionLabel: "Tambah Periode",
            href: can("data_master", "menu_periode")
                ? resolveRouteHref("periode.index", { action: "tambah" })
                : null,
        });
    }

    if (setupWarn?.missing_petugas) {
        const missingRoles = Array.isArray(setupWarn.missing_petugas_roles)
            ? setupWarn.missing_petugas_roles.filter(Boolean)
            : [];
        items.push({
            id: "petugas_empty",
            priorityRank: 0,
            title: "Data Petugas Wajib Belum Lengkap",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                missingRoles.length > 0
                    ? `Petugas aktif untuk jabatan wajib berikut belum diisi: ${missingRoles.join(", ")}. Tambahkan pada menu Data Petugas terlebih dahulu.`
                    : "Belum ada petugas aktif yang terdaftar pada unit SPPG ini. Tambahkan data petugas terlebih dahulu.",
            actionLabel: "Tambah Petugas",
            href: can("data_master", "menu_petugas")
                ? resolveRouteHref("petugas.index")
                : null,
        });
    }

    if (setupWarn?.missing_saldo_awal) {
        items.push({
            id: "saldo_awal_empty",
            priorityRank: 0,
            title: "Saldo Awal Keuangan Belum Diisi",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                "Saldo awal kas unit SPPG belum diatur. Isi saldo awal pada menu Data Master > Kas & Bank terlebih dahulu.",
            actionLabel: "Isi Saldo Awal",
            href: can("data_master", "menu_kas_bank")
                ? resolveRouteHref("kas-bank.index")
                : null,
        });
    }

    if (setupWarn?.missing_proposal) {
        items.push({
            id: "proposal_empty",
            priorityRank: 0,
            title: "Dokumen Proposal SPPG Belum Diisi",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                "Dokumen Proposal Unit SPPG dan perencanaan RAB belum dilengkapi/disimpan. Lengkapi pada menu Data Master > Proposal.",
            actionLabel: "Lengkapi Proposal",
            href: can("data_master", "menu_proposal")
                ? resolveRouteHref("proposal.index")
                : null,
        });
    }

    const kpmSpkWarn = page.props?.kpmSpkWarning;
    if (kpmSpkWarn?.is_empty) {
        items.push({
            id: "kpm_empty",
            priorityRank: 0,
            title: "Daftar KPM Masih Kosong",
            statusLabel: "Wajib",
            tone: "rose",
            description:
                "Belum ada Kelompok Penerima Manfaat (KPM) yang terdaftar pada unit SPPG ini. Tambahkan data KPM terlebih dahulu.",
            actionLabel: "Tambah Daftar KPM",
            href: can("data_master", "menu_daftar_kpm")
                ? resolveRouteHref("penerima-manfaat.daftar-kpm")
                : null,
        });
    } else if (kpmSpkWarn && Number(kpmSpkWarn.missing_spk_count || 0) > 0) {
        const spkNames = Array.isArray(kpmSpkWarn.missing_spk_names)
            ? kpmSpkWarn.missing_spk_names.filter(Boolean)
            : [];
        const extraSpk = Number(kpmSpkWarn.missing_spk_count) - spkNames.length;
        const previewSpk =
            spkNames.length > 0
                ? `: ${spkNames.join(", ")}${extraSpk > 0 ? ` (+${extraSpk} lainnya)` : ""}`
                : "";
        items.push({
            id: "kpm_spk",
            priorityRank: 1,
            title: `${kpmSpkWarn.missing_spk_count} KPM Belum Upload SPK`,
            statusLabel: "SPK Wajib",
            tone: "rose",
            description: `File PDF SPK (Surat Pernyataan Kesediaan) yang sudah ditandatangani belum diupload untuk${previewSpk || " KPM terdaftar"}.`,
            actionLabel: "Upload SPK KPM",
            href: can("data_master", "menu_daftar_kpm")
                ? resolveRouteHref("penerima-manfaat.daftar-kpm")
                : null,
        });
    }

    if (kpmSpkWarn && !kpmSpkWarn.is_empty && Number(kpmSpkWarn.bnba_diff_count || 0) > 0) {
        const diffCount = Number(kpmSpkWarn.bnba_diff_count || 0);
        const diffNames = Array.isArray(kpmSpkWarn.bnba_diff_names)
            ? kpmSpkWarn.bnba_diff_names.filter(Boolean)
            : [];
        const extraDiff = diffCount - diffNames.length;
        const previewDiff =
            diffNames.length > 0
                ? `: ${diffNames.join(", ")}${extraDiff > 0 ? ` (+${extraDiff} lainnya)` : ""}`
                : "";
        items.push({
            id: "kpm_bnba_diff",
            priorityRank: 2,
            title: `${diffCount} KPM Berselisih dengan Data BNBA`,
            statusLabel: "Perlu Sinkron",
            tone: "amber",
            description: `Jumlah rincian sub-kategori (L/P/Total) pada Daftar KPM berbeda dengan data riil di BNBA untuk${previewDiff || " KPM terkait"}.`,
            actionLabel: "Sinkronkan di Daftar KPM",
            href: can("data_master", "menu_daftar_kpm")
                ? resolveRouteHref("penerima-manfaat.daftar-kpm")
                : null,
        });
    }

    const bnbaWarn = page.props?.bnbaWarning;
    if (bnbaWarn && bnbaWarn.has_warning && Number(bnbaWarn.warning_kpm_count || 0) > 0) {
        const emptyCount = Number(bnbaWarn.empty_count || 0);
        const incompleteCount = Number(bnbaWarn.incomplete_count || 0);
        const warnCount = Number(bnbaWarn.warning_kpm_count || 0);
        const previewList = Array.isArray(bnbaWarn.preview_names)
            ? bnbaWarn.preview_names.filter(Boolean)
            : [];
        const extraBnba = warnCount - previewList.length;
        const previewBnba =
            previewList.length > 0
                ? `: ${previewList.join(", ")}${extraBnba > 0 ? ` (+${extraBnba} lainnya)` : ""}`
                : "";
        const detailParts = [];
        if (emptyCount > 0) detailParts.push(`${emptyCount} KPM belum diisi sama sekali`);
        if (incompleteCount > 0) detailParts.push(`${incompleteCount} KPM belum lengkap sesuai target penerima`);

        items.push({
            id: "bnba_incomplete",
            priorityRank: emptyCount > 0 ? 1 : 2,
            title: `${warnCount} KPM Belum Melengkapi Data BNBA`,
            statusLabel: emptyCount > 0 && incompleteCount === 0 ? "BNBA Kosong" : `${warnCount} KPM`,
            tone: emptyCount > 0 ? "rose" : "amber",
            description: `${detailParts.join(" dan ")}${previewBnba}.`,
            actionLabel: "Lengkapi Daftar BNBA",
            href: can("data_master", "menu_daftar_bnba")
                ? resolveRouteHref("penerima-manfaat.bnba.index")
                : null,
        });
    }

    const lapWarn = page.props?.laporanHarianWarning;
    if (lapWarn && Number(lapWarn.incomplete_count || 0) > 0) {
        const periodeLabel = lapWarn.periode_nomor
            ? `Periode ${lapWarn.periode_nomor}`
            : "periode aktif";
        items.push({
            id: "laporan_harian",
            priorityRank: 2,
            title: `${lapWarn.incomplete_count} Tanggal Dokumentasi Foto Belum Lengkap`,
            statusLabel: `${lapWarn.incomplete_count} Tanggal`,
            tone: "amber",
            description: `Pada ${periodeLabel} terdapat ${lapWarn.empty_count || 0} tanggal tanpa foto dan ${lapWarn.partial_count || 0} tanggal dengan kurang dari 4 foto.`,
            actionLabel: "Buka Laporan Harian",
            href: can("laporan", "menu_harian")
                ? resolveRouteHref("laporan.laporan-harian")
                : null,
        });
    }

    const suratWarn = page.props?.persuratanWarning;
    if (suratWarn && Number(suratWarn.open_count || 0) > 0) {
        const overdue = Number(suratWarn.overdue_count || 0);
        const dueSoon = Number(suratWarn.due_soon_count || 0);
        const previews = Array.isArray(suratWarn.preview_titles) ? suratWarn.preview_titles.filter(Boolean) : [];
        const previewText = previews.length > 0 ? ` (${previews.join(", ")})` : "";
        let statusLabel = `${suratWarn.open_count} Agenda`;
        if (overdue > 0) statusLabel = `${overdue} Terlambat`;
        else if (dueSoon > 0) statusLabel = `${dueSoon} Tenggat Dekat`;

        items.push({
            id: "persuratan",
            priorityRank: overdue > 0 ? 0 : 1,
            title: `${suratWarn.open_count} Surat / Disposisi Menunggu Tindak Lanjut`,
            statusLabel,
            tone: overdue > 0 ? "rose" : "amber",
            description: `Terdapat ${suratWarn.open_count} agenda persuratan aktif (${overdue} melewati batas waktu, ${dueSoon} mendekati H+3)${previewText}.`,
            actionLabel: "Kelola Persuratan",
            href: can("persuratan", "view")
                ? resolveRouteHref("persuratan.index", { tab: "tindak_lanjut" })
                : null,
        });
    }

    return items.sort((a, b) => a.priorityRank - b.priorityRank);
});

const firstActionableIndex = computed(() =>
    warningItems.value.findIndex((item) => Boolean(item.href)),
);

function markSeenForSession() {
    if (typeof window === "undefined") return;
    try {
        sessionStorage.setItem(getSessionKey(), "1");
    } catch {
        // Abaikan pembatasan storage browser
    }
}

function closeModal() {
    showModal.value = false;
    markSeenForSession();
    nextTick(() => {
        if (previousFocusedElement && typeof previousFocusedElement.focus === "function") {
            previousFocusedElement.focus();
            previousFocusedElement = null;
        }
    });
}

function getFocusableElements() {
    if (!modalPanelRef.value) return [];
    return Array.from(
        modalPanelRef.value.querySelectorAll(
            'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    );
}

function handleKeydown(e) {
    if (!showModal.value) return;
    if (e.key === "Tab") {
        const focusables = getFocusableElements();
        if (focusables.length === 0) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }
}

watch(showModal, (isOpen) => {
    if (isOpen && typeof document !== "undefined") {
        previousFocusedElement = document.activeElement;
        nextTick(() => {
            modalPanelRef.value?.focus({ preventScroll: true });
        });
    }
});

onMounted(() => {
    if (typeof window === "undefined") return;
    document.addEventListener("keydown", handleKeydown);

    if (!page.props?.auth?.user || warningItems.value.length === 0) {
        return;
    }

    let isAlreadySeen = false;
    try {
        isAlreadySeen = Boolean(sessionStorage.getItem(getSessionKey()));
    } catch {
        isAlreadySeen = false;
    }

    if (!isAlreadySeen) {
        openTimer = setTimeout(() => {
            if (warningItems.value.length > 0) {
                showModal.value = true;
            }
        }, 350);
    }
});

onUnmounted(() => {
    if (typeof window !== "undefined") {
        document.removeEventListener("keydown", handleKeydown);
    }
    if (openTimer) {
        clearTimeout(openTimer);
        openTimer = null;
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="sys-warn-fade transition-opacity duration-150 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="sys-warn-fade transition-opacity duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showModal && warningItems.length > 0"
                role="dialog"
                aria-modal="true"
                aria-labelledby="sys-warnings-title"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-3 sm:p-5 bg-slate-950/60 overflow-y-auto overscroll-contain"
            >
                <div
                    ref="modalPanelRef"
                    tabindex="-1"
                    class="relative w-full max-w-2xl bg-white rounded-2xl shadow-lg border border-slate-200 text-slate-900 flex flex-col max-h-[calc(100dvh-1.5rem)] sm:max-h-[88dvh] my-auto overflow-hidden !outline-none"
                >
                    <header class="px-5 py-4 bg-white border-b border-slate-200 shrink-0">
                        <div class="min-w-0">
                            <h3 id="sys-warnings-title" class="text-base font-bold text-slate-900 leading-snug">
                                Kelengkapan Data Unit SPPG
                            </h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                {{ warningItems.length }} item memerlukan tindak lanjut pada {{ unitDisplayName }}.
                            </p>
                        </div>
                    </header>

                    <div class="flex-1 overflow-y-auto overscroll-contain bg-white divide-y divide-slate-200">
                        <div
                            v-for="(item, idx) in warningItems"
                            :key="item.id"
                            class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-5"
                        >
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-bold shrink-0',
                                            item.tone === 'rose'
                                                ? 'bg-rose-100 text-rose-800'
                                                : 'bg-amber-100 text-amber-900',
                                        ]"
                                    >
                                        <AlertCircle v-if="item.tone === 'rose'" class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <AlertTriangle v-else class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <span>{{ item.statusLabel }}</span>
                                    </span>

                                    <h4 class="text-sm font-bold text-slate-900 leading-snug">
                                        {{ item.title }}
                                    </h4>
                                </div>

                                <p class="text-xs text-slate-700 leading-relaxed">
                                    {{ item.description }}
                                </p>
                            </div>

                            <div class="shrink-0 sm:self-center">
                                <Link
                                    v-if="item.href"
                                    :href="item.href"
                                    @click="closeModal"
                                    class="min-h-[44px] w-full sm:w-auto px-4 py-2.5 rounded-lg text-xs font-bold inline-flex items-center justify-center transition-colors cursor-pointer bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white !outline-none"
                                >
                                    {{ item.actionLabel }}
                                </Link>
                                <span
                                    v-else
                                    class="text-[11px] font-medium text-slate-600 block sm:text-right max-w-[180px]"
                                >
                                    Hubungi Kepala SPPG atau Admin unit untuk tindak lanjut.
                                </span>
                            </div>
                        </div>
                    </div>

                    <footer class="shrink-0 px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2.5">
                        <p class="text-xs text-slate-600">
                            Ditampilkan sekali setiap sesi browser dibuka.
                        </p>
                        <button
                            type="button"
                            @click="closeModal"
                            class="min-h-[42px] w-full sm:w-auto px-5 py-2 rounded-lg border-0 bg-slate-200/80 hover:bg-slate-300/80 active:bg-slate-300 text-slate-800 text-xs font-semibold transition-colors cursor-pointer !outline-none focus-visible:bg-slate-300/80"
                        >
                            Ya, Mengerti
                        </button>
                    </footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
@media (prefers-reduced-motion: reduce) {
    .sys-warn-fade {
        transition: none !important;
    }
}
</style>
