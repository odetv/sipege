<script setup>
import { ref, watch, computed } from "vue";
import {
    RefreshCw,
    X,
    AlertTriangle,
    CheckCircle2,
    Calendar,
} from "lucide-vue-next";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    kelompok: {
        type: Object,
        default: null,
    },
    bnbaSync: {
        type: Object,
        default: null,
    },
    processing: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["close", "confirm"]);

function todayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

const berlakuMulai = ref(todayIso());
const historyMode = ref("versioned");
const alasanPerubahan = ref("Sinkronisasi jumlah rincian sub-kategori dari data BNBA");

watch(
    () => props.show,
    (val) => {
        if (val) {
            berlakuMulai.value = todayIso();
            historyMode.value = "versioned";
            alasanPerubahan.value =
                "Sinkronisasi jumlah rincian sub-kategori dari data BNBA";
        }
    },
);

const rows = computed(() =>
    Array.isArray(props.bnbaSync?.rows) ? props.bnbaSync.rows : [],
);

const totals = computed(() => {
    return rows.value.reduce(
        (acc, r) => {
            if (r.is_kader) return acc;
            acc.kpm_l += Number(r.kpm_l || 0);
            acc.kpm_p += Number(r.kpm_p || 0);
            acc.kpm_total += Number(r.kpm_total || 0);
            acc.bnba_l += Number(r.bnba_l || 0);
            acc.bnba_p += Number(r.bnba_p || 0);
            acc.bnba_total += Number(r.bnba_total || 0);
            acc.diff_total += Number(r.diff_total || 0);
            return acc;
        },
        {
            kpm_l: 0,
            kpm_p: 0,
            kpm_total: 0,
            bnba_l: 0,
            bnba_p: 0,
            bnba_total: 0,
            diff_total: 0,
        },
    );
});

const hasUnknownGender = computed(
    () => Number(props.bnbaSync?.unknown_gender_count || 0) > 0,
);

const hasZeroSheets = computed(
    () => Number(props.bnbaSync?.zero_sheet_count || 0) > 0,
);

const canConfirm = computed(
    () =>
        !props.processing &&
        Number(props.bnbaSync?.bnba_total || 0) > 0 &&
        !hasUnknownGender.value,
);

function formatDiff(val) {
    const n = Number(val || 0);
    if (n > 0) return `+${n}`;
    return `${n}`;
}

function submit() {
    if (!canConfirm.value) return;
    emit("confirm", {
        berlaku_mulai: berlakuMulai.value,
        history_mode: historyMode.value,
        alasan_perubahan: alasanPerubahan.value,
    });
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && kelompok && bnbaSync"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs"
            @click.self="!processing && emit('close')"
        >
            <div
                class="w-full max-w-4xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[90vh]"
            >
                <!-- Header -->
                <div
                    class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-start justify-between gap-3"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="h-10 w-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 border border-amber-200"
                        >
                            <RefreshCw class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">
                                Sinkronkan Rincian KPM dari Data BNBA
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                <span class="font-semibold text-slate-800">{{
                                    kelompok.nama_kelompok
                                }}</span>
                                <span class="mx-1.5 text-slate-300">•</span>
                                <span>{{ kelompok.kategori }}</span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('close')"
                        :disabled="processing"
                        class="h-8 w-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-40"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Body -->
                <div class="p-5 overflow-y-auto space-y-4">
                    <!-- Ringkasan Total -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div
                            class="p-3 rounded-xl bg-slate-50 border border-slate-200"
                        >
                            <div
                                class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider"
                            >
                                Target KPM Saat Ini
                            </div>
                            <div class="text-lg font-extrabold text-slate-800 mt-0.5">
                                {{ Number(bnbaSync.kpm_total || 0).toLocaleString("id-ID") }}
                                <span class="text-xs font-semibold text-slate-500">PM</span>
                            </div>
                        </div>

                        <div
                            class="p-3 rounded-xl bg-primary/5 border border-primary/20"
                        >
                            <div
                                class="text-[11px] font-semibold text-primary uppercase tracking-wider"
                            >
                                Total Data Riil BNBA
                            </div>
                            <div class="text-lg font-extrabold text-primary mt-0.5">
                                {{ Number(bnbaSync.bnba_total || 0).toLocaleString("id-ID") }}
                                <span class="text-xs font-semibold text-primary/80">PM</span>
                                <span class="text-[11px] font-medium text-slate-600 ml-1">
                                    (L: {{ bnbaSync.bnba_l || 0 }}, P: {{ bnbaSync.bnba_p || 0 }})
                                </span>
                            </div>
                        </div>

                        <div
                            class="p-3 rounded-xl border"
                            :class="
                                bnbaSync.has_diff
                                    ? 'bg-amber-50 border-amber-200'
                                    : 'bg-emerald-50 border-emerald-200'
                            "
                        >
                            <div
                                class="text-[11px] font-semibold uppercase tracking-wider"
                                :class="
                                    bnbaSync.has_diff
                                        ? 'text-amber-700'
                                        : 'text-emerald-700'
                                "
                            >
                                Status Perbandingan
                            </div>
                            <div
                                class="text-sm font-bold mt-1 flex items-center gap-1.5"
                                :class="
                                    bnbaSync.has_diff
                                        ? 'text-amber-800'
                                        : 'text-emerald-800'
                                "
                            >
                                <AlertTriangle
                                    v-if="bnbaSync.has_diff"
                                    class="h-4 w-4 shrink-0"
                                />
                                <CheckCircle2 v-else class="h-4 w-4 shrink-0" />
                                <span>
                                    {{
                                        bnbaSync.has_diff
                                            ? `${bnbaSync.diff_sub_count} sub-kategori berbeda`
                                            : "Sudah sinkron dengan BNBA"
                                    }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Peringatan Validasi -->
                    <div
                        v-if="hasUnknownGender"
                        class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2.5"
                    >
                        <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold">
                                Terdapat {{ bnbaSync.unknown_gender_count }} baris BNBA tanpa Jenis Kelamin (L/P)
                            </div>
                            <p class="mt-0.5 text-rose-700">
                                Lengkapi kolom <strong>Jenis Kelamin (L/P)</strong> di spreadsheet BNBA terlebih dahulu agar jumlah Laki-Laki, Perempuan, dan Total di rincian KPM tetap akurat.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="hasZeroSheets"
                        class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-2.5"
                    >
                        <AlertTriangle class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold">
                                Ada {{ bnbaSync.zero_sheet_count }} sub-kategori KPM yang BNBA-nya masih 0
                            </div>
                            <p class="mt-0.5 text-amber-800">
                                Pastikan seluruh sheet pada BNBA sudah selesai diisi sebelum menyinkronkan, karena sub-kategori yang masih 0 di BNBA akan ikut menjadi 0 pada KPM.
                            </p>
                        </div>
                    </div>

                    <!-- Tabel Perbandingan Terstruktur -->
                    <div class="border border-slate-200 rounded-xl overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-xs border-collapse">
                            <thead>
                                <tr
                                    class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-600 uppercase tracking-wider"
                                >
                                    <th
                                        rowspan="2"
                                        class="px-3.5 py-2.5 border-r border-slate-200 align-middle"
                                    >
                                        Sub-Kategori
                                    </th>
                                    <th
                                        colspan="3"
                                        class="px-3 py-1.5 text-center border-r border-slate-200 bg-slate-100/70"
                                    >
                                        KPM Saat Ini
                                    </th>
                                    <th
                                        colspan="3"
                                        class="px-3 py-1.5 text-center border-r border-slate-200 bg-primary/5 text-primary"
                                    >
                                        Data BNBA
                                    </th>
                                    <th
                                        rowspan="2"
                                        class="px-3 py-2.5 text-center align-middle w-24"
                                    >
                                        Selisih
                                    </th>
                                </tr>
                                <tr
                                    class="bg-slate-50/90 border-b border-slate-200 text-[10px] font-bold text-slate-500 uppercase tracking-wider"
                                >
                                    <th class="px-2.5 py-1.5 text-center w-14">L</th>
                                    <th class="px-2.5 py-1.5 text-center w-14">P</th>
                                    <th class="px-2.5 py-1.5 text-center w-16 border-r border-slate-200 text-slate-700">
                                        Total
                                    </th>
                                    <th class="px-2.5 py-1.5 text-center w-14 bg-primary/[0.03]">L</th>
                                    <th class="px-2.5 py-1.5 text-center w-14 bg-primary/[0.03]">P</th>
                                    <th class="px-2.5 py-1.5 text-center w-16 border-r border-slate-200 bg-primary/[0.03] text-primary">
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="r in rows"
                                    :key="r.sub_kategori"
                                    :class="
                                        r.has_diff
                                            ? 'bg-amber-50/40'
                                            : 'bg-white'
                                    "
                                >
                                    <td class="px-3.5 py-2.5 font-semibold text-slate-800 border-r border-slate-100">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span>{{ r.sub_kategori }}</span>
                                            <span
                                                v-if="!r.in_kpm"
                                                class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-blue-50 text-blue-700 border border-blue-200"
                                            >
                                                Baru
                                            </span>
                                            <span
                                                v-if="r.is_kader"
                                                class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-violet-50 text-violet-700 border border-violet-200"
                                            >
                                                Kader
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums text-slate-600">
                                        {{ r.is_kader ? "-" : r.kpm_l }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums text-slate-600">
                                        {{ r.is_kader ? "-" : r.kpm_p }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums font-bold text-slate-800 border-r border-slate-100">
                                        {{ r.kpm_total }}
                                    </td>
                                    <td
                                        class="px-2.5 py-2.5 text-center tabular-nums bg-primary/[0.02]"
                                        :class="
                                            !r.is_kader && r.kpm_l !== r.bnba_l
                                                ? 'font-bold text-amber-700'
                                                : 'text-slate-700'
                                        "
                                    >
                                        {{ r.is_kader ? "-" : r.bnba_l }}
                                    </td>
                                    <td
                                        class="px-2.5 py-2.5 text-center tabular-nums bg-primary/[0.02]"
                                        :class="
                                            !r.is_kader && r.kpm_p !== r.bnba_p
                                                ? 'font-bold text-amber-700'
                                                : 'text-slate-700'
                                        "
                                    >
                                        {{ r.is_kader ? "-" : r.bnba_p }}
                                    </td>
                                    <td
                                        class="px-2.5 py-2.5 text-center tabular-nums font-bold border-r border-slate-100 bg-primary/[0.02]"
                                        :class="
                                            r.has_diff
                                                ? 'text-primary'
                                                : 'text-slate-800'
                                        "
                                    >
                                        {{ r.bnba_total }}
                                        <span
                                            v-if="r.bnba_unknown > 0"
                                            class="ml-0.5 text-[10px] text-rose-600 font-bold"
                                            :title="`${r.bnba_unknown} baris belum ada L/P`"
                                        >
                                            (?{{ r.bnba_unknown }})
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-semibold">
                                        <span
                                            v-if="r.has_diff"
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border tabular-nums"
                                            :class="
                                                r.diff_total > 0
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : r.diff_total < 0
                                                      ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                      : 'bg-amber-50 text-amber-700 border-amber-200'
                                            "
                                        >
                                            {{
                                                r.diff_total !== 0
                                                    ? formatDiff(r.diff_total)
                                                    : "L/P beda"
                                            }}
                                        </span>
                                        <span v-else class="text-slate-400 font-normal">
                                            Sama
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="bg-slate-50 border-t border-slate-200 font-bold text-slate-800">
                                    <td class="px-3.5 py-2.5 border-r border-slate-200 uppercase text-[11px] tracking-wider text-slate-600">
                                        Total
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums">
                                        {{ totals.kpm_l }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums">
                                        {{ totals.kpm_p }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums border-r border-slate-200">
                                        {{ totals.kpm_total }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums bg-primary/[0.03]">
                                        {{ totals.bnba_l }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums bg-primary/[0.03]">
                                        {{ totals.bnba_p }}
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center tabular-nums border-r border-slate-200 bg-primary/[0.03] text-primary">
                                        {{ totals.bnba_total }}
                                    </td>
                                    <td class="px-3 py-2.5 text-center tabular-nums">
                                        <span
                                            v-if="totals.diff_total !== 0"
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                            :class="
                                                totals.diff_total > 0
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-rose-50 text-rose-700 border-rose-200'
                                            "
                                        >
                                            {{ formatDiff(totals.diff_total) }}
                                        </span>
                                        <span v-else class="text-slate-400 font-normal">
                                            0
                                        </span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Pengaturan Riwayat Perubahan KPM (Seragam di semua halaman) -->
                    <div
                        class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-3"
                    >
                        <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <Calendar class="h-3.5 w-3.5 text-primary" />
                            <span>Pencatatan Riwayat Perubahan KPM</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                                    Berlaku Mulai Tanggal
                                </label>
                                <input
                                    v-model="berlakuMulai"
                                    type="date"
                                    class="w-full h-9 px-3 text-xs rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                                    Mode Pencatatan
                                </label>
                                <select
                                    v-model="historyMode"
                                    class="w-full h-9 px-3 text-xs rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                >
                                    <option value="versioned">
                                        Versi Baru (Simpan riwayat sebelumnya)
                                    </option>
                                    <option value="corrective">
                                        Koreksi Data (Timpa versi tanggal sama)
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                                Catatan / Alasan Perubahan
                            </label>
                            <input
                                v-model="alasanPerubahan"
                                type="text"
                                class="w-full h-9 px-3 text-xs rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                placeholder="Contoh: Sinkronisasi jumlah rincian dari data BNBA"
                            />
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div
                    class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2.5"
                >
                    <button
                        type="button"
                        @click="emit('close')"
                        :disabled="processing"
                        class="h-9 px-4 rounded-lg text-xs font-semibold border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submit"
                        :disabled="!canConfirm"
                        class="h-9 px-4 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 bg-primary hover:bg-primary/90 text-white shadow-xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <RefreshCw
                            class="h-3.5 w-3.5"
                            :class="{ 'animate-spin': processing }"
                        />
                        <span>
                            {{
                                processing
                                    ? "Menyinkronkan..."
                                    : "Terapkan Sinkronisasi ke KPM"
                            }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
