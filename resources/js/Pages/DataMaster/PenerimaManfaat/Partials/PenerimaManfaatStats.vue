<script setup>
import { computed } from "vue";
import Card from "@/Components/ui/Card.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import { School, Building2, Utensils, User, Users } from "lucide-vue-next";

const props = defineProps({
    stats: {
        type: Object,
        default: () => ({
            total_kelompok: 0,
            total_laki_laki: 0,
            total_perempuan: 0,
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
            total_aktif: 0,
            total_nonaktif: 0,
        }),
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    totalSekolahCount: {
        type: Number,
        default: 0,
    },
    totalPosyanduCount: {
        type: Number,
        default: 0,
    },
    totalSekolahNonaktifCount: {
        type: Number,
        default: 0,
    },
    totalPosyanduNonaktifCount: {
        type: Number,
        default: 0,
    },
    categoryStats: {
        type: Object,
        required: true,
    },
});

const activeCount = computed(() => {
    if (props.stats && props.stats.total_aktif !== undefined) {
        return Number(props.stats.total_aktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => item.is_aktif).length;
});

const inactiveCount = computed(() => {
    if (props.stats && props.stats.total_nonaktif !== undefined) {
        return Number(props.stats.total_nonaktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => !item.is_aktif).length;
});
</script>

<template>
    <!-- ================= 5 RINGKASAN UTAMA METRIC CARDS (Responsive 2 Kolom di HP) ================= -->
    <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 sm:gap-4">
        <!-- 1. Total Kelompok -->
        <Card
            className="col-span-2 sm:col-span-1 bg-white border-slate-200/80 shadow-xs hover:shadow-md transition-shadow"
        >
            <CardContent
                className="p-3.5 sm:p-5 flex flex-row items-center justify-between gap-2.5 sm:gap-3"
            >
                <div class="min-w-0 w-full flex-1">
                    <p class="text-xs font-medium text-slate-500 truncate">
                        Total Kelompok Aktif
                    </p>
                    <div class="flex items-baseline gap-1.5 sm:gap-2 mt-1 flex-wrap">
                        <span class="text-lg sm:text-xl font-bold text-blue-700">
                            {{ totalSekolahCount.toLocaleString("id-ID") }}
                            <span
                                class="text-[10px] font-sans font-bold text-blue-600"
                                >Sekolah</span
                            >
                        </span>
                        <span class="text-slate-300 font-light">/</span>
                        <span class="text-lg sm:text-xl font-bold text-emerald-700">
                            {{ totalPosyanduCount.toLocaleString("id-ID") }}
                            <span
                                class="text-[10px] font-sans font-bold text-emerald-600"
                                >Posyandu</span
                            >
                        </span>
                    </div>
                    <p
                        class="text-[11px] text-slate-500 mt-0.5 truncate"
                    >
                        Total: <strong class="text-slate-800">{{ activeCount.toLocaleString("id-ID") }}</strong> Satuan PM Aktif
                    </p>
                    <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                        <span
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                            title="Kelompok Aktif Dilayani"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            <span>{{ activeCount.toLocaleString("id-ID") }} Aktif</span>
                        </span>
                        <span
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200"
                            title="Kelompok Nonaktif Sementara"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                            <span>{{ inactiveCount.toLocaleString("id-ID") }} Nonaktif</span>
                        </span>
                    </div>
                </div>
                <div
                    class="h-8 w-8 sm:h-11 sm:w-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-2xs self-end sm:self-center"
                >
                    <School class="h-5 w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- 2. PM Sekolah & Posyandu -->
        <Card
            className="bg-white border-slate-200/80 shadow-xs hover:shadow-md transition-shadow"
        >
            <CardContent
                className="p-3.5 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3"
            >
                <div class="min-w-0 w-full flex-1">
                    <p class="text-xs font-medium text-slate-500 truncate">
                        PM Sekolah & Posyandu
                    </p>
                    <div class="flex items-baseline gap-1.5 sm:gap-2 mt-1 flex-wrap">
                        <span class="text-lg sm:text-xl font-bold text-blue-700">
                            {{ (categoryStats.sekolahPM?.total || 0).toLocaleString("id-ID") }}
                            <span
                                class="text-[10px] font-sans font-bold text-blue-600"
                                >Sekolah</span
                            >
                        </span>
                        <span class="text-slate-300 font-light">/</span>
                        <span class="text-lg sm:text-xl font-bold text-emerald-700">
                            {{ (categoryStats.posyanduPM?.total || 0).toLocaleString("id-ID") }}
                            <span
                                class="text-[10px] font-sans font-bold text-emerald-600"
                                >Posyandu</span
                            >
                        </span>
                    </div>
                    <p
                        class="text-[11px] text-slate-500 mt-0.5 truncate"
                    >
                        Total: <strong class="text-slate-800">{{ ((categoryStats.sekolahPM?.total || 0) + (categoryStats.posyanduPM?.total || 0)).toLocaleString("id-ID") }}</strong> Porsi Aktif
                    </p>
                    <p
                        v-if="categoryStats.nonactivePM > 0"
                        class="text-[10px] text-slate-400 mt-0.5 font-medium truncate"
                    >
                        (+ {{ categoryStats.nonactivePM.toLocaleString("id-ID") }} nonaktif)
                    </p>
                </div>
                <div
                    class="h-8 w-8 sm:h-11 sm:w-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0 shadow-2xs self-end sm:self-center"
                >
                    <Building2 class="h-5 w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- 3. Rincian Porsi -->
        <Card
            className="bg-white border-slate-200/80 shadow-xs hover:shadow-md transition-shadow"
        >
            <CardContent
                className="p-3.5 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3"
            >
                <div class="min-w-0 w-full flex-1">
                    <p class="text-xs font-medium text-slate-500 truncate">
                        Rincian Porsi Aktif
                    </p>
                    <div class="flex items-baseline gap-1.5 sm:gap-2 mt-1 flex-wrap">
                        <span class="text-lg sm:text-xl font-bold text-amber-700">
                            {{
                                (
                                    categoryStats.activePK !== undefined
                                        ? categoryStats.activePK
                                        : (stats.total_porsi_kecil || 0)
                                ).toLocaleString("id-ID")
                            }}
                            <span
                                class="text-[10px] font-sans font-bold text-amber-600"
                                >Kecil</span
                            >
                        </span>
                        <span class="text-slate-300 font-light">/</span>
                        <span class="text-lg sm:text-xl font-bold text-blue-700">
                            {{
                                (
                                    categoryStats.activePB !== undefined
                                        ? categoryStats.activePB
                                        : (stats.total_porsi_besar || 0)
                                ).toLocaleString("id-ID")
                            }}
                            <span
                                class="text-[10px] font-sans font-bold text-blue-600"
                                >Besar</span
                            >
                        </span>
                    </div>
                    <p
                        class="text-[11px] text-slate-500 mt-0.5 truncate"
                    >
                        Porsi Kecil & Porsi Besar
                    </p>
                    <p
                        v-if="categoryStats.nonactivePK !== undefined && (categoryStats.nonactivePK + categoryStats.nonactivePB) > 0"
                        class="text-[10px] text-slate-400 mt-0.5 font-medium truncate"
                    >
                        (+ {{ (categoryStats.nonactivePK + categoryStats.nonactivePB).toLocaleString("id-ID") }} nonaktif)
                    </p>
                </div>
                <div
                    class="h-8 w-8 sm:h-11 sm:w-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-2xs self-end sm:self-center"
                >
                    <Utensils class="h-5 w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- 4. Rincian Gender -->
        <Card
            className="bg-white border-slate-200/80 shadow-xs hover:shadow-md transition-shadow"
        >
            <CardContent
                className="p-3.5 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3"
            >
                <div class="min-w-0 w-full flex-1">
                    <p class="text-xs font-medium text-slate-500 truncate">
                        Rincian Gender Aktif
                    </p>
                    <div class="flex items-baseline gap-1.5 sm:gap-2 mt-1 flex-wrap">
                        <span class="text-lg sm:text-xl font-bold text-sky-700">
                            {{
                                (
                                    categoryStats.activeL !== undefined
                                        ? categoryStats.activeL
                                        : (stats.total_laki_laki || 0)
                                ).toLocaleString("id-ID")
                            }}
                            <span
                                class="text-[10px] font-sans font-bold text-sky-600"
                                >L</span
                            >
                        </span>
                        <span class="text-slate-300 font-light">/</span>
                        <span class="text-lg sm:text-xl font-bold text-pink-700">
                            {{
                                (
                                    categoryStats.activeP !== undefined
                                        ? categoryStats.activeP
                                        : (stats.total_perempuan || 0)
                                ).toLocaleString("id-ID")
                            }}
                            <span
                                class="text-[10px] font-sans font-bold text-pink-600"
                                >P</span
                            >
                        </span>
                    </div>
                    <p
                        class="text-[11px] text-slate-500 mt-0.5 truncate"
                    >
                        Laki-Laki & Perempuan
                    </p>
                    <p
                        v-if="categoryStats.nonactiveL !== undefined && (categoryStats.nonactiveL + categoryStats.nonactiveP) > 0"
                        class="text-[10px] text-slate-400 mt-0.5 font-medium truncate"
                    >
                        (+ {{ (categoryStats.nonactiveL + categoryStats.nonactiveP).toLocaleString("id-ID") }} nonaktif)
                    </p>
                </div>
                <div
                    class="h-8 w-8 sm:h-11 sm:w-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-2xs self-end sm:self-center"
                >
                    <User class="h-5 w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- 5. Total Penerima -->
        <Card
            className="bg-white border-slate-200/80 shadow-xs hover:shadow-md transition-shadow"
        >
            <CardContent
                className="p-3.5 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3"
            >
                <div class="min-w-0 w-full flex-1">
                    <p class="text-xs font-medium text-slate-500 truncate">
                        Total PM Aktif Dilayani
                    </p>
                    <h3
                        class="text-xl sm:text-2xl font-bold text-primary mt-1 truncate"
                    >
                        {{
                            (
                                categoryStats.activePM !== undefined
                                    ? categoryStats.activePM
                                    : (stats.total_penerima || 0)
                            ).toLocaleString("id-ID")
                        }}
                    </h3>
                    <p
                        class="text-[11px] text-slate-500 mt-0.5 truncate"
                    >
                        Porsi Penerima Manfaat
                    </p>
                    <p
                        v-if="categoryStats.nonactivePM > 0"
                        class="text-[10px] text-slate-400 mt-0.5 font-medium truncate"
                    >
                        (+ {{ categoryStats.nonactivePM.toLocaleString("id-ID") }} nonaktif)
                    </p>
                </div>
                <div
                    class="h-8 w-8 sm:h-11 sm:w-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-2xs self-end sm:self-center"
                >
                    <Users class="h-5 w-5" />
                </div>
            </CardContent>
        </Card>
    </div>
</template>
