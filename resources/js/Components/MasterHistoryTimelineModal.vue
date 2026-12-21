<script setup>
import { computed, onMounted, onUnmounted } from "vue";
import { X, History, Calendar, UserCheck, ArrowRight, Layers } from "lucide-vue-next";

const props = defineProps({
    show: { type: Boolean, default: false },
    entityType: { type: String, required: true }, // 'petugas' | 'kpm' | 'supplier'
    title: { type: String, default: "Riwayat Perubahan Data" },
    subtitle: { type: String, default: "" },
    histories: { type: Array, default: () => [] },
});

const emit = defineEmits(["close"]);

function handleKeydown(e) {
    if (props.show && e.key === "Escape") {
        e.preventDefault();
        emit("close");
    }
}

onMounted(() => document.addEventListener("keydown", handleKeydown));
onUnmounted(() => document.removeEventListener("keydown", handleKeydown));

function formatTanggal(tgl) {
    if (!tgl) return "Sekarang";
    const raw = String(tgl).slice(0, 10);
    const d = new Date(raw + "T00:00:00");
    if (isNaN(d.getTime())) return raw;
    return d.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
    });
}

function formatRupiah(val) {
    return "Rp " + Number(val || 0).toLocaleString("id-ID");
}

const sortedHistories = computed(() => {
    return [...(props.histories || [])].sort((a, b) => {
        const da = String(a.berlaku_mulai || "");
        const db = String(b.berlaku_mulai || "");
        if (da !== db) return db.localeCompare(da);
        return (b.id || 0) - (a.id || 0);
    });
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            role="dialog"
            aria-modal="true"
            aria-labelledby="history-timeline-title"
            class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-4 bg-slate-950/60 overflow-y-auto"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto max-h-[90vh] flex flex-col">
                <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 bg-slate-50 flex items-center justify-between gap-2 shrink-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="p-2 rounded-lg bg-blue-100 text-blue-800 border border-blue-200 shrink-0">
                            <History class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <h3 id="history-timeline-title" class="text-sm font-extrabold text-slate-900 truncate">{{ title }}</h3>
                            <p v-if="subtitle" class="text-[11px] text-slate-600 truncate">{{ subtitle }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('close')"
                        aria-label="Tutup dialog riwayat"
                        class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-white flex items-center justify-center cursor-pointer shrink-0"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div class="p-4 sm:p-5 overflow-y-auto flex-1 space-y-3 text-xs">
                    <div
                        v-if="sortedHistories.length === 0"
                        class="p-8 text-center rounded-xl border border-dashed border-slate-200 text-slate-500"
                    >
                        Belum ada catatan riwayat perubahan pada entitas ini.
                    </div>

                    <div
                        v-for="(h, idx) in sortedHistories"
                        :key="h.id || idx"
                        :class="[
                            'rounded-xl border p-3.5 space-y-2 transition-colors',
                            !h.berlaku_sampai ? 'border-emerald-300 bg-emerald-50/35' : 'border-slate-200 bg-white',
                        ]"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-extrabold border',
                                        !h.berlaku_sampai
                                            ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                                            : 'bg-slate-100 text-slate-700 border-slate-200',
                                    ]"
                                >
                                    <Calendar class="h-3 w-3" />
                                    <span>{{ formatTanggal(h.berlaku_mulai) }}</span>
                                    <ArrowRight class="h-2.5 w-2.5" />
                                    <span>{{ h.berlaku_sampai ? formatTanggal(h.berlaku_sampai) : "Sekarang (Aktif)" }}</span>
                                </span>

                                <span
                                    v-if="h.is_koreksi"
                                    class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-200 text-[9.5px] font-bold"
                                >
                                    Koreksi
                                </span>
                            </div>

                            <span
                                v-if="h.changed_by_user?.nama || h.changed_by_user?.name"
                                class="inline-flex items-center gap-1 text-[10.5px] text-slate-600 font-medium"
                            >
                                <UserCheck class="h-3 w-3 text-slate-500" />
                                {{ h.changed_by_user.nama || h.changed_by_user.name }}
                            </span>
                        </div>

                        <p v-if="h.alasan_perubahan" class="text-[11px] font-semibold text-indigo-900 bg-indigo-50/70 px-2.5 py-1 rounded-lg border border-indigo-100">
                            {{ h.alasan_perubahan }}
                        </p>

                        <!-- Ringkasan Snapshot Petugas -->
                        <div v-if="entityType === 'petugas'" class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 text-[11px]">
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Nama &amp; Status</span>
                                <span class="font-bold text-slate-800 block truncate">{{ h.nama }}</span>
                                <span
                                    :class="[
                                        'inline-block mt-0.5 px-1.5 py-0.2 rounded text-[9.5px] font-bold',
                                        h.status === 'Aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700',
                                    ]"
                                >
                                    {{ h.status }}
                                </span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Jabatan &amp; Jam</span>
                                <span class="font-bold text-slate-800 block break-words">{{ h.jabatan || "-" }}</span>
                                <span class="text-[10px] text-slate-600">{{ h.jam_kerja || "-" }}</span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Gaji Harian / Bonus</span>
                                <span class="font-bold text-slate-900 font-mono block">{{ formatRupiah(h.gaji_harian_bgn) }}</span>
                                <span class="text-[10px] text-slate-600 font-mono">Bonus: {{ formatRupiah(h.bonus_harian_mitra) }}</span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">BPJS TK &amp; Bank</span>
                                <span class="font-bold text-slate-800 font-mono block">{{ formatRupiah(h.iuran_bpjs_tk) }}</span>
                                <span class="text-[10px] text-slate-600 truncate block">{{ h.jenis_bank }} {{ h.nomor_rekening }}</span>
                            </div>
                        </div>

                        <!-- Ringkasan Snapshot Penerima Manfaat -->
                        <div v-else-if="entityType === 'kpm'" class="space-y-2 pt-1 text-[11px]">
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Kelompok &amp; Status</span>
                                    <span class="font-bold text-slate-800 block break-words">{{ h.nama_kelompok }}</span>
                                    <span
                                        :class="[
                                            'inline-block mt-0.5 px-1.5 py-0.2 rounded text-[9.5px] font-bold',
                                            h.is_aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700',
                                        ]"
                                    >
                                        {{ h.is_aktif ? "Aktif" : "Nonaktif" }} &bull; {{ h.kategori }}
                                    </span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Total PM</span>
                                    <span class="font-black text-slate-900 text-sm font-mono block">{{ h.total_penerima }}</span>
                                    <span class="text-[10px] text-slate-600">L: {{ h.total_laki_laki }} &bull; P: {{ h.total_perempuan }}</span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Porsi Kecil / Besar</span>
                                    <span class="font-bold text-slate-800 font-mono block">PK: {{ h.total_porsi_kecil }} &bull; PB: {{ h.total_porsi_besar }}</span>
                                    <span v-if="h.kategori === 'Posyandu'" class="text-[10px] text-slate-600">Kader: {{ h.jumlah_kader || 0 }}</span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Alergi &amp; Rincian</span>
                                    <span class="font-bold text-slate-800 block">Alergi: {{ (h.alergi_porsi_kecil || 0) + (h.alergi_porsi_besar || 0) }}</span>
                                    <span class="text-[10px] text-slate-600 inline-flex items-center gap-1">
                                        <Layers class="h-3 w-3" /> {{ (h.rincian_snapshot || []).length }} Sub-kategori
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Ringkasan Snapshot Supplier -->
                        <div v-else-if="entityType === 'supplier'" class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 text-[11px]">
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Usaha &amp; Status</span>
                                <span class="font-bold text-slate-800 block break-words">{{ h.nama_usaha }}</span>
                                <span
                                    :class="[
                                        'inline-block mt-0.5 px-1.5 py-0.2 rounded text-[9.5px] font-bold',
                                        h.is_aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700',
                                    ]"
                                >
                                    {{ h.is_aktif ? "Aktif" : "Nonaktif" }} &bull; {{ h.jenis_supplier }}
                                </span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Pemilik &amp; Telp</span>
                                <span class="font-bold text-slate-800 block truncate">{{ h.nama_pemilik || "-" }}</span>
                                <span class="text-[10px] text-slate-600 font-mono">{{ h.no_telp || "-" }}</span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Legalitas (NIB / NPWP)</span>
                                <span class="font-bold text-slate-800 font-mono block truncate">{{ h.nib || "-" }}</span>
                                <span class="text-[10px] text-slate-600 block truncate">{{ h.nama_sesuai_nib || "-" }}</span>
                                <span class="text-[10px] text-slate-600 font-mono block truncate">NPWP: {{ h.npwp || "-" }}</span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Rekening Bank</span>
                                <span class="font-bold text-slate-800 block truncate">{{ h.nama_bank || "-" }}</span>
                                <span class="text-[10px] text-slate-700 font-mono block truncate">{{ h.nomor_rekening || "-" }}</span>
                                <span class="text-[10px] text-slate-600 block truncate">a.n. {{ h.nama_pemilik_rekening || "-" }}</span>
                            </div>
                            <div class="bg-slate-50 rounded-lg p-2 border border-slate-100 col-span-2 sm:col-span-4">
                                <span class="text-[9.5px] font-bold text-slate-600 uppercase block">Komoditas &amp; Alamat</span>
                                <span class="font-semibold text-slate-800 block break-words">
                                    {{ Array.isArray(h.komoditas) && h.komoditas.length > 0 ? h.komoditas.join(", ") : "-" }}
                                </span>
                                <span class="text-[10px] text-slate-600 block break-words">{{ h.alamat_lengkap || "-" }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-4 sm:px-5 py-3 border-t border-slate-200 bg-slate-50 flex justify-end shrink-0">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
