<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { usePage, router } from "@inertiajs/vue3";
import {
    AlertTriangle,
    CalendarClock,
    Landmark,
    Image as ImageIcon,
    Camera,
    Store,
    Mail,
    ArrowRight,
    BellRing,
    CheckCircle2,
} from "lucide-vue-next";

const page = usePage();
const showModal = ref(false);
let openTimer = null;

function getSessionKey() {
    const userId = page.props.auth?.user?.id || "guest";
    const unitId = page.props.unitSppg?.id || "0";
    return `sipege_startup_warnings_seen_v1_u${userId}_s${unitId}`;
}

const missingRequiredLogoSlots = computed(() => {
    const map = page.props?.resolvedLogos || {};
    return Object.values(map).filter(
        (entry) => entry && entry.required_for_export !== false && !entry.is_filled,
    );
});

const warningItems = computed(() => {
    const items = [];

    // 1. Peringatan Periode (H-1 / H-0 / Berakhir & Periode Berikutnya Belum Dibuat)
    const pAlert = page.props?.periodeAlert;
    if (pAlert && pAlert.should_show) {
        let statusBadge = "Segera Berakhir (H-1)";
        let timingText = "tersisa 1 hari lagi";
        if (pAlert.is_expired) {
            const daysLate = Math.abs(Number(pAlert.days_remaining || 0));
            statusBadge = `Telah Berakhir (${daysLate} Hari)`;
            timingText = `telah berakhir ${daysLate} hari yang lalu`;
        } else if (pAlert.is_last_day) {
            statusBadge = "Hari Terakhir (H-0)";
            timingText = "berakhir hari ini";
        }

        items.push({
            id: "periode",
            title: pAlert.is_expired
                ? `Masa Periode ${pAlert.nomor_periode} Telah Berakhir`
                : `Masa Periode ${pAlert.nomor_periode} Segera Berakhir`,
            badge: statusBadge,
            tone: pAlert.is_expired ? "rose" : "amber",
            description: `Periode ${pAlert.nomor_periode} (${pAlert.tanggal_mulai_indo} s.d. ${pAlert.tanggal_selesai_indo}) ${timingText}, sementara Periode ${pAlert.next_nomor_periode} belum dibuat.`,
            actionLabel: "Buat Periode Baru",
            routeName: "periode.index",
            routeParams: { action: "tambah" },
            icon: CalendarClock,
        });
    }

    // 2. Peringatan Kas & Bank (Rekening VA Wajib Belum Diisi)
    if (page.props?.kasBankStatus?.missing_rekening) {
        items.push({
            id: "kas_bank",
            title: "Rekening Bank (VA) SPPG Belum Diisi",
            badge: "Wajib",
            tone: "rose",
            description:
                "Belum ada rekening Virtual Account aktif pada menu Kas & Bank. Lengkapi data rekening bank SPPG terlebih dahulu.",
            actionLabel: "Isi Rekening Bank",
            routeName: "kas-bank.index",
            routeParams: {},
            icon: Landmark,
        });
    }

    // 3. Peringatan Aset Digital (Slot Logo Wajib Belum Diisi)
    if (missingRequiredLogoSlots.value.length > 0) {
        const slotNames = missingRequiredLogoSlots.value
            .map((s) => s.short_label || s.label)
            .filter(Boolean)
            .join(", ");

        items.push({
            id: "aset_digital",
            title: `${missingRequiredLogoSlots.value.length} Logo Wajib Aset Digital Belum Diisi`,
            badge: `${missingRequiredLogoSlots.value.length} Slot`,
            tone: "amber",
            description: `Slot logo yang belum diisi: ${slotNames}. Dokumen ekspor/cetak akan tampil tanpa logo tersebut sampai aset logo dilengkapi.`,
            actionLabel: "Atur Aset Digital",
            routeName: "aset-digital.index",
            routeParams: {},
            icon: ImageIcon,
        });
    }

    // 4. Peringatan Data Supplier Kosong / Belum Lengkap
    const supWarn = page.props?.supplierWarning;
    if (supWarn && supWarn.has_warning) {
        if (supWarn.is_empty) {
            items.push({
                id: "supplier",
                title: "Data Supplier Masih Kosong",
                badge: "Wajib",
                tone: "rose",
                description:
                    "Belum ada data supplier/rekanan terdaftar untuk SPPG ini. Tambahkan minimal satu supplier lengkap beserta NIB, NPWP, dan data rekening.",
                actionLabel: "Tambah Data Supplier",
                routeName: "supplier.index",
                routeParams: {},
                icon: Store,
            });
        } else if (Number(supWarn.incomplete_count || 0) > 0) {
            const names = Array.isArray(supWarn.incomplete_names) ? supWarn.incomplete_names.filter(Boolean) : [];
            const extraCount = Number(supWarn.incomplete_count) - names.length;
            const previewNames = names.length > 0
                ? `: ${names.join(", ")}${extraCount > 0 ? ` (+${extraCount} lainnya)` : ""}`
                : "";
            items.push({
                id: "supplier",
                title: `${supWarn.incomplete_count} Data Supplier Belum Lengkap`,
                badge: `${supWarn.incomplete_count} Belum Lengkap`,
                tone: "amber",
                description: `Terdapat ${supWarn.incomplete_count} supplier dengan kolom/berkas wajib belum lengkap (NIB, PDF NIB, Nama Sesuai NIB, NPWP, PDF NPWP, Bank, No. Rekening, atau Pemilik Rekening)${previewNames}.`,
                actionLabel: "Lengkapi Supplier",
                routeName: "supplier.index",
                routeParams: { status: "incomplete" },
                icon: Store,
            });
        }
    }

    // 5. Peringatan Dokumentasi Foto Laporan Harian Belum Lengkap (Periode Aktif)
    const lapWarn = page.props?.laporanHarianWarning;
    if (lapWarn && Number(lapWarn.incomplete_count || 0) > 0) {
        const periodeLabel = lapWarn.periode_nomor
            ? `Periode ${lapWarn.periode_nomor}`
            : "periode aktif";
        items.push({
            id: "laporan_harian",
            title: `${lapWarn.incomplete_count} Tanggal Dokumentasi Foto Belum Lengkap`,
            badge: `${lapWarn.incomplete_count} Tanggal`,
            tone: "amber",
            description: `Pada ${periodeLabel} terdapat ${lapWarn.empty_count || 0} tanggal belum mengisi foto dan ${lapWarn.partial_count || 0} tanggal foto belum lengkap (< 4 foto).`,
            actionLabel: "Buka Laporan Harian",
            routeName: "laporan.laporan-harian",
            routeParams: {},
            icon: Camera,
        });
    }

    // 6. Peringatan Persuratan & Disposisi Belum Selesai / Mendekati Tenggat
    const suratWarn = page.props?.persuratanWarning;
    if (suratWarn && Number(suratWarn.open_count || 0) > 0) {
        const overdue = Number(suratWarn.overdue_count || 0);
        const dueSoon = Number(suratWarn.due_soon_count || 0);
        const previews = Array.isArray(suratWarn.preview_titles) ? suratWarn.preview_titles.filter(Boolean) : [];
        const previewText = previews.length > 0 ? ` (${previews.join(", ")})` : "";
        let badge = `${suratWarn.open_count} Agenda`;
        if (overdue > 0) badge = `${overdue} Terlambat`;
        else if (dueSoon > 0) badge = `${dueSoon} Tenggat Dekat`;

        items.push({
            id: "persuratan",
            title: `${suratWarn.open_count} Surat / Disposisi Menunggu Tindak Lanjut`,
            badge,
            tone: overdue > 0 ? "rose" : "amber",
            description: `Terdapat ${suratWarn.open_count} agenda persuratan aktif (${overdue} melewati batas waktu, ${dueSoon} mendekati H+3)${previewText}.`,
            actionLabel: "Kelola Persuratan",
            routeName: "persuratan.index",
            routeParams: { tab: "tindak_lanjut" },
            icon: Mail,
        });
    }

    return items;
});

function markSeenForSession() {
    if (typeof window === "undefined") return;
    try {
        sessionStorage.setItem(getSessionKey(), "1");
    } catch {
        // Abaikan error storage browser
    }
}

function closeModal() {
    showModal.value = false;
    markSeenForSession();
}

function navigateToWarning(item) {
    closeModal();
    try {
        router.visit(route(item.routeName, item.routeParams || {}));
    } catch {
        // Fallback jika route helper tidak tersedia
    }
}

onMounted(() => {
    if (typeof window === "undefined") return;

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
    if (openTimer) {
        clearTimeout(openTimer);
        openTimer = null;
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-250 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showModal && warningItems.length > 0"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto overscroll-contain"
            >
                <Transition
                    enter-active-class="transition duration-250 ease-out transform"
                    enter-from-class="opacity-0 scale-95 translate-y-2"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                    leave-active-class="transition duration-150 ease-in transform"
                    leave-from-class="opacity-100 scale-100 translate-y-0"
                    leave-to-class="opacity-0 scale-95 translate-y-2"
                >
                    <div
                        v-if="showModal"
                        class="relative w-full max-w-xl bg-white rounded-2xl sm:rounded-3xl shadow-2xl border border-slate-200 overflow-hidden text-slate-800 flex flex-col max-h-[calc(100dvh-1.5rem)] sm:max-h-[88dvh] my-auto"
                    >
                        <!-- Header Modal -->
                        <div class="relative px-4 py-4 sm:px-6 sm:py-5 bg-gradient-to-br from-amber-500 via-orange-500 to-rose-600 text-white shrink-0 overflow-hidden">
                            <div class="absolute -top-10 -right-10 w-32 h-32 bg-white/10 rounded-full blur-2xl pointer-events-none"></div>

                            <div class="flex items-start gap-3 sm:gap-4 relative z-10">
                                <div class="h-11 w-11 sm:h-12 sm:w-12 rounded-xl sm:rounded-2xl bg-white/20 border border-white/30 flex items-center justify-center shrink-0 shadow-sm">
                                    <BellRing class="h-5 w-5 sm:h-6 sm:w-6 text-white" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-black uppercase tracking-wider bg-white/20 border border-white/30 text-white mb-1">
                                        <AlertTriangle class="h-3 w-3 shrink-0" />
                                        <span>{{ warningItems.length }} Peringatan Aktif</span>
                                    </div>
                                    <h3 class="text-base sm:text-lg font-black leading-tight text-white">
                                        Pengingat Kelengkapan &amp; Status SPPG
                                    </h3>
                                    <p class="text-[11px] sm:text-xs text-white/90 mt-1 leading-snug">
                                        Terdapat beberapa hal penting yang perlu diperhatikan atau segera dilengkapi pada unit SPPG Anda.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Daftar Peringatan (Scrollable) -->
                        <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 space-y-3 bg-slate-50/70">
                            <div
                                v-for="item in warningItems"
                                :key="item.id"
                                :class="[
                                    'rounded-2xl border bg-white p-3.5 sm:p-4 shadow-2xs transition-all',
                                    item.tone === 'rose'
                                        ? 'border-rose-200/90 hover:border-rose-300'
                                        : 'border-amber-200/90 hover:border-amber-300',
                                ]"
                            >
                                <div class="flex items-start gap-3">
                                    <div
                                        :class="[
                                            'h-9 w-9 sm:h-10 sm:w-10 rounded-xl flex items-center justify-center shrink-0 border',
                                            item.tone === 'rose'
                                                ? 'bg-rose-50 text-rose-600 border-rose-200'
                                                : 'bg-amber-50 text-amber-700 border-amber-200',
                                        ]"
                                    >
                                        <component :is="item.icon" class="h-4 w-4 sm:h-5 sm:w-5" />
                                    </div>

                                    <div class="min-w-0 flex-1 space-y-1.5">
                                        <div class="flex items-start justify-between gap-2 flex-wrap">
                                            <h4 class="text-xs sm:text-sm font-black text-slate-900 leading-snug">
                                                {{ item.title }}
                                            </h4>
                                            <span
                                                :class="[
                                                    'inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold border shrink-0',
                                                    item.tone === 'rose'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                        : 'bg-amber-50 text-amber-800 border-amber-200',
                                                ]"
                                            >
                                                {{ item.badge }}
                                            </span>
                                        </div>

                                        <p class="text-[11px] sm:text-xs text-slate-600 leading-relaxed">
                                            {{ item.description }}
                                        </p>

                                        <div class="pt-1">
                                            <button
                                                type="button"
                                                @click="navigateToWarning(item)"
                                                :class="[
                                                    'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] sm:text-xs font-bold transition cursor-pointer shadow-2xs',
                                                    item.tone === 'rose'
                                                        ? 'bg-rose-600 hover:bg-rose-700 text-white'
                                                        : 'bg-amber-500 hover:bg-amber-600 text-white',
                                                ]"
                                            >
                                                <span>{{ item.actionLabel }}</span>
                                                <ArrowRight class="h-3.5 w-3.5 shrink-0" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="shrink-0 px-4 py-3 sm:px-6 sm:py-4 border-t border-slate-200/80 bg-white flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2">
                            <p class="text-[11px] text-slate-500 flex items-center gap-1.5">
                                <CheckCircle2 class="h-3.5 w-3.5 text-slate-400 shrink-0" />
                                <span>Pengingat ini muncul setiap kali web baru dibuka.</span>
                            </p>
                            <button
                                type="button"
                                @click="closeModal"
                                class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-slate-200 transition cursor-pointer"
                            >
                                Mengerti, Tutup
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>
