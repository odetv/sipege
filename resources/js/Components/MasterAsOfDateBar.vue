<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import {
    Calendar,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    History,
    RotateCcw,
} from "lucide-vue-next";

const props = defineProps({
    asOfDate: { type: String, default: "" },
    entityLabel: { type: String, default: "Data" },
    historyDates: { type: [Object, Array], default: () => ({}) },
});

const emit = defineEmits(["change", "reset"]);

const NAMA_BULAN = [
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

const showDatePickerPopover = ref(false);
const datePickerContainerRef = ref(null);

function localTodayStr() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

const todayStr = computed(() => localTodayStr());

const historyCountMap = computed(() => {
    const src = props.historyDates;
    if (!src) return {};
    if (Array.isArray(src)) {
        return src.reduce((acc, d) => {
            const key = String(d || "").slice(0, 10);
            if (key) acc[key] = (acc[key] || 0) + 1;
            return acc;
        }, {});
    }
    const map = {};
    Object.entries(src).forEach(([k, v]) => {
        const key = String(k || "").slice(0, 10);
        if (key && Number(v) > 0) {
            map[key] = Number(v);
        }
    });
    return map;
});

const sortedHistoryDates = computed(() =>
    Object.keys(historyCountMap.value).sort((a, b) => b.localeCompare(a)),
);

const recentHistoryDates = computed(() => sortedHistoryDates.value.slice(0, 4));

function resolveInitialCalendarParts() {
    const target =
        (props.asOfDate && String(props.asOfDate).slice(0, 10)) ||
        sortedHistoryDates.value[0] ||
        todayStr.value;
    const parts = target.split("-").map(Number);
    if (parts[0] && parts[1]) {
        return { year: parts[0], month: parts[1] - 1 };
    }
    const now = new Date();
    return { year: now.getFullYear(), month: now.getMonth() };
}

const initialParts = resolveInitialCalendarParts();
const pickerCalendarYear = ref(initialParts.year);
const pickerCalendarMonth = ref(initialParts.month);

const pickerMonthLabel = computed(
    () => `${NAMA_BULAN[pickerCalendarMonth.value]} ${pickerCalendarYear.value}`,
);

function syncPickerMonthWithDate(dateStr) {
    const target =
        (dateStr && String(dateStr).slice(0, 10)) ||
        sortedHistoryDates.value[0] ||
        todayStr.value;
    const parts = target.split("-").map(Number);
    if (parts[0] && parts[1]) {
        pickerCalendarYear.value = parts[0];
        pickerCalendarMonth.value = parts[1] - 1;
    }
}

function toggleDatePickerPopover() {
    showDatePickerPopover.value = !showDatePickerPopover.value;
    if (showDatePickerPopover.value) {
        syncPickerMonthWithDate(props.asOfDate);
    }
}

function closeDatePickerPopover() {
    showDatePickerPopover.value = false;
}

function prevPickerMonth() {
    if (pickerCalendarMonth.value === 0) {
        pickerCalendarMonth.value = 11;
        pickerCalendarYear.value -= 1;
    } else {
        pickerCalendarMonth.value -= 1;
    }
}

function nextPickerMonth() {
    if (pickerCalendarMonth.value === 11) {
        pickerCalendarMonth.value = 0;
        pickerCalendarYear.value += 1;
    } else {
        pickerCalendarMonth.value += 1;
    }
}

function formatDateYmd(year, monthIdx, dayNum) {
    return `${year}-${String(monthIdx + 1).padStart(2, "0")}-${String(dayNum).padStart(2, "0")}`;
}

function buildDayCell(dateStr, dayNumber, isCurrentMonth) {
    const count = historyCountMap.value[dateStr] || 0;
    return {
        dateStr,
        dayNumber,
        isCurrentMonth,
        isToday: dateStr === todayStr.value,
        isSelected: Boolean(props.asOfDate && props.asOfDate.slice(0, 10) === dateStr),
        hasHistory: count > 0,
        historyCount: count,
    };
}

const pickerCalendarDays = computed(() => {
    const year = pickerCalendarYear.value;
    const month = pickerCalendarMonth.value;
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    let startDayOfWeek = firstDay.getDay() - 1;
    if (startDayOfWeek === -1) startDayOfWeek = 6;

    const days = [];
    const prevMonthLastDay = new Date(year, month, 0).getDate();

    for (let i = startDayOfWeek - 1; i >= 0; i--) {
        const dayNum = prevMonthLastDay - i;
        const prevDate = new Date(year, month - 1, dayNum);
        days.push(
            buildDayCell(
                formatDateYmd(prevDate.getFullYear(), prevDate.getMonth(), dayNum),
                dayNum,
                false,
            ),
        );
    }

    const totalDays = lastDay.getDate();
    for (let dayNum = 1; dayNum <= totalDays; dayNum++) {
        days.push(buildDayCell(formatDateYmd(year, month, dayNum), dayNum, true));
    }

    const remaining = (7 - (days.length % 7)) % 7;
    for (let i = 1; i <= remaining; i++) {
        const nextDate = new Date(year, month + 1, i);
        days.push(
            buildDayCell(
                formatDateYmd(nextDate.getFullYear(), nextDate.getMonth(), i),
                i,
                false,
            ),
        );
    }

    return days;
});

function handleSelectPickerDate(dateStr) {
    showDatePickerPopover.value = false;
    emit("change", dateStr);
}

function handleResetDate() {
    showDatePickerPopover.value = false;
    emit("reset");
}

function handleDocumentMouseDown(e) {
    if (
        showDatePickerPopover.value &&
        datePickerContainerRef.value &&
        !datePickerContainerRef.value.contains(e.target)
    ) {
        showDatePickerPopover.value = false;
    }
}

function handleDocumentKeydown(e) {
    if (e.key === "Escape" && showDatePickerPopover.value) {
        showDatePickerPopover.value = false;
    }
}

onMounted(() => {
    document.addEventListener("mousedown", handleDocumentMouseDown);
    document.addEventListener("keydown", handleDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener("mousedown", handleDocumentMouseDown);
    document.removeEventListener("keydown", handleDocumentKeydown);
});

function formatTanggalIndo(tgl) {
    if (!tgl) return "";
    const d = new Date(String(tgl).slice(0, 10) + "T00:00:00");
    if (isNaN(d.getTime())) return tgl;
    return d.toLocaleDateString("id-ID", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

function formatTanggalShort(tgl) {
    if (!tgl) return "";
    const d = new Date(String(tgl).slice(0, 10) + "T00:00:00");
    if (isNaN(d.getTime())) return tgl;
    return d.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
    });
}
</script>

<template>
    <div class="space-y-2">
        <div
            class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs text-xs"
        >
            <div class="flex items-center gap-2 min-w-0">
                <History class="h-4 w-4 text-indigo-600 shrink-0" aria-hidden="true" />
                <div class="min-w-0">
                    <span class="font-bold text-slate-800">Tinjau Riwayat Perubahan</span>
                    <span class="hidden sm:inline text-slate-600 ml-1">
                        - lihat komposisi {{ entityLabel }} yang berlaku pada tanggal tertentu di masa lalu
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-1.5 w-full sm:w-auto min-w-0">
                <div ref="datePickerContainerRef" class="relative flex-1 sm:flex-initial min-w-0 max-w-full">
                    <button
                        type="button"
                        @click="toggleDatePickerPopover"
                        :aria-expanded="showDatePickerPopover"
                        aria-label="Pilih tanggal peninjauan historis"
                        class="w-full sm:w-auto sm:min-w-[230px] h-9 flex items-center justify-between gap-2 text-xs font-bold rounded-xl border px-3 bg-white cursor-pointer transition select-none shadow-2xs hover:border-primary/60 text-left overflow-hidden"
                        :class="[
                            asOfDate
                                ? 'border-primary/60 text-slate-900 bg-blue-50/30'
                                : 'border-slate-300 text-slate-700',
                        ]"
                        title="Klik untuk membuka kalender pemilihan tanggal riwayat"
                    >
                        <div class="flex items-center gap-2 min-w-0 truncate">
                            <Calendar class="h-3.5 w-3.5 shrink-0 text-primary" aria-hidden="true" />
                            <span v-if="asOfDate" class="font-bold truncate">
                                {{ formatTanggalShort(asOfDate) }}
                            </span>
                            <span v-else class="font-semibold text-slate-500 truncate">
                                Pilih tanggal tinjauan...
                            </span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span
                                v-if="asOfDate && (historyCountMap[asOfDate] || 0) > 0"
                                class="text-[9.5px] font-bold uppercase px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300"
                            >
                                {{ historyCountMap[asOfDate] }} Riwayat
                            </span>
                            <span
                                v-else-if="sortedHistoryDates.length > 0 && !asOfDate"
                                class="text-[9.5px] font-bold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200"
                            >
                                {{ sortedHistoryDates.length }} Riwayat
                            </span>
                            <ChevronDown
                                class="h-3.5 w-3.5 text-slate-500 transition-transform duration-200"
                                :class="showDatePickerPopover ? 'rotate-180 text-primary' : ''"
                                aria-hidden="true"
                            />
                        </div>
                    </button>

                    <!-- Kalender Dropdown Popover (gaya pemilihan tanggal WO) -->
                    <div
                        v-if="showDatePickerPopover"
                        class="absolute z-50 top-full left-0 sm:left-auto sm:right-0 mt-2 w-[320px] sm:w-[350px] bg-white rounded-2xl shadow-lg border border-slate-200 p-4 space-y-3"
                    >
                        <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                            <button
                                type="button"
                                aria-label="Bulan sebelumnya"
                                @click.stop="prevPickerMonth"
                                class="p-2 rounded-lg hover:bg-slate-100 text-slate-700 transition-colors cursor-pointer"
                                title="Bulan Sebelumnya"
                            >
                                <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <div class="text-xs font-bold text-slate-800">
                                {{ pickerMonthLabel }}
                            </div>
                            <button
                                type="button"
                                aria-label="Bulan berikutnya"
                                @click.stop="nextPickerMonth"
                                class="p-2 rounded-lg hover:bg-slate-100 text-slate-700 transition-colors cursor-pointer"
                                title="Bulan Berikutnya"
                            >
                                <ChevronRight class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>

                        <!-- Nama Hari (Sen - Min) -->
                        <div class="grid grid-cols-7 gap-1 text-center text-[10.5px] font-bold text-slate-500 uppercase">
                            <span class="py-1">Sen</span>
                            <span class="py-1">Sel</span>
                            <span class="py-1">Rab</span>
                            <span class="py-1">Kam</span>
                            <span class="py-1">Jum</span>
                            <span class="py-1 text-amber-600">Sab</span>
                            <span class="py-1 text-rose-600">Min</span>
                        </div>

                        <!-- Grid Tanggal -->
                        <div class="grid grid-cols-7 gap-1 text-center">
                            <button
                                v-for="(day, dIdx) in pickerCalendarDays"
                                :key="'history-day-' + dIdx + '-' + day.dateStr"
                                type="button"
                                @click.stop="handleSelectPickerDate(day.dateStr)"
                                :title="
                                    day.hasHistory
                                        ? `${day.dateStr}: ${day.historyCount} catatan riwayat perubahan`
                                        : `Tinjau kondisi per ${day.dateStr}`
                                "
                                class="h-9 relative rounded-xl text-xs font-bold transition flex flex-col items-center justify-center select-none cursor-pointer"
                                :class="[
                                    day.isSelected
                                        ? 'bg-primary text-white font-extrabold shadow-md ring-2 ring-primary/40'
                                        : day.hasHistory
                                          ? 'bg-emerald-50 border border-emerald-300 text-emerald-800 hover:bg-emerald-100'
                                          : day.isToday
                                            ? 'border border-primary text-primary hover:bg-primary/10'
                                            : day.isCurrentMonth
                                              ? 'text-slate-800 hover:bg-slate-100'
                                              : 'text-slate-300 hover:bg-slate-50',
                                ]"
                            >
                                <span>{{ day.dayNumber }}</span>

                                <span
                                    v-if="day.hasHistory"
                                    class="text-[7.5px] font-black leading-none tracking-tighter"
                                    :class="day.isSelected ? 'text-white/90' : 'text-emerald-700'"
                                >
                                    {{ day.historyCount }}x
                                </span>
                                <span
                                    v-else-if="day.isToday && !day.isSelected"
                                    class="h-1 w-1 rounded-full bg-primary mt-0.5"
                                ></span>
                            </button>
                        </div>

                        <!-- Legenda & Loncat Cepat Riwayat -->
                        <div class="pt-2.5 border-t border-slate-100 space-y-2.5">
                            <div class="flex items-center justify-between text-[10px] text-slate-600 font-semibold px-0.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded bg-emerald-100 border border-emerald-300"></span>
                                    <span>Ada Riwayat</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded bg-primary"></span>
                                    <span>Terpilih</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded border border-primary"></span>
                                    <span>Hari Ini</span>
                                </div>
                            </div>

                            <div v-if="recentHistoryDates.length > 0" class="space-y-1.5">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">
                                    Riwayat Perubahan Terbaru
                                </p>
                                <div class="flex flex-wrap gap-1">
                                    <button
                                        v-for="hDate in recentHistoryDates"
                                        :key="'quick-hist-' + hDate"
                                        type="button"
                                        @click.stop="handleSelectPickerDate(hDate)"
                                        :class="[
                                            'inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[10.5px] font-bold transition-colors cursor-pointer',
                                            asOfDate === hDate
                                                ? 'bg-primary text-white border-primary'
                                                : 'bg-emerald-50/80 hover:bg-emerald-100 text-emerald-800 border-emerald-200',
                                        ]"
                                    >
                                        <span>{{ formatTanggalShort(hDate) }}</span>
                                        <span
                                            class="text-[9.5px] font-extrabold opacity-80"
                                        >
                                            ({{ historyCountMap[hDate] }})
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <button
                    v-if="asOfDate"
                    type="button"
                    @click="handleResetDate"
                    class="inline-flex items-center gap-1 h-9 px-3 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-700 cursor-pointer shrink-0 shadow-2xs"
                    title="Kembali ke data aktif saat ini"
                >
                    <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Saat Ini</span>
                </button>
            </div>
        </div>

        <div
            v-if="asOfDate"
            class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-950 text-xs"
        >
            <div class="flex items-center gap-2 min-w-0">
                <Calendar class="h-4 w-4 text-indigo-600 shrink-0" aria-hidden="true" />
                <span class="font-semibold">
                    Menampilkan potret riil {{ entityLabel }} per <strong>{{ formatTanggalIndo(asOfDate) }}</strong> (Mode Arsip / Pratinjau Historis).
                </span>
            </div>
            <button
                type="button"
                @click="handleResetDate"
                class="text-[11px] font-bold text-indigo-700 hover:underline cursor-pointer shrink-0"
            >
                Kembali ke Data Terkini
            </button>
        </div>
    </div>
</template>
