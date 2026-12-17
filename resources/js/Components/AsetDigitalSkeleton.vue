<script setup>
defineProps({
    viewMode: {
        type: String,
        default: "grid",
    },
    isLogoTab: {
        type: Boolean,
        default: true,
    },
    slotCount: {
        type: Number,
        default: 5,
    },
});
</script>

<template>
    <div class="space-y-5 animate-pulse" aria-busy="true" aria-label="Memuat Aset Digital">
        <!-- 1. SKELETON HERO HEADER BANNER -->
        <div
            class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4"
        >
            <div class="space-y-3 flex-1 max-w-2xl">
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="h-6 w-48 rounded-full bg-slate-200/80"></div>
                    <div class="h-6 w-40 rounded-full bg-slate-100 border border-slate-200/70"></div>
                </div>
                <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
                    <div class="h-7 sm:h-8 w-44 rounded-lg bg-slate-200/90"></div>
                    <div class="h-5 w-32 rounded-full bg-slate-100"></div>
                    <div class="h-5 w-20 rounded-full bg-slate-100"></div>
                    <div class="h-5 w-20 rounded-full bg-slate-100"></div>
                </div>
                <div class="space-y-1.5 pt-0.5">
                    <div class="h-3.5 w-full rounded bg-slate-100"></div>
                    <div class="h-3.5 w-4/5 rounded bg-slate-100"></div>
                </div>
            </div>

            <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
                <div class="h-10 w-32 rounded-xl bg-slate-200/80"></div>
                <div class="h-10 w-28 sm:w-36 rounded-xl bg-slate-100 border border-slate-200/70"></div>
            </div>
        </div>

        <!-- 2. SKELETON PANEL KUOTA PENYIMPANAN SPPG -->
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="w-4 h-4 rounded bg-slate-200/80"></div>
                    <div class="h-4 w-40 rounded bg-slate-200/90"></div>
                    <div class="h-5 w-44 rounded-full bg-slate-100"></div>
                    <div class="h-5 w-36 rounded-full bg-slate-100"></div>
                    <div class="h-5 w-28 rounded-full bg-slate-100"></div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="h-3.5 w-32 rounded bg-slate-200/80"></div>
                        <div class="h-4 w-24 rounded bg-slate-200/80"></div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="h-3 w-full rounded bg-slate-200/60"></div>
                        <div class="h-3 w-3/4 rounded bg-slate-200/60"></div>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <div class="h-3.5 w-36 rounded bg-slate-200/80"></div>
                        <div class="h-4 w-28 rounded bg-slate-200/80"></div>
                    </div>
                    <div class="w-full h-2 rounded-full bg-slate-200/80"></div>
                    <div class="h-3 w-28 rounded bg-slate-200/60"></div>
                </div>
            </div>
        </div>

        <!-- 3. SKELETON SUB-MENU TABS -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none">
            <div
                v-for="(w, idx) in ['w-36', 'w-28', 'w-32', 'w-36', 'w-28', 'w-28']"
                :key="idx"
                :class="[
                    'h-10 sm:h-11 rounded-xl border shrink-0 flex items-center gap-2 px-4',
                    idx === 0
                        ? 'bg-slate-200/80 border-slate-200'
                        : 'bg-white border-slate-200/80',
                    w,
                ]"
            >
                <div class="w-4 h-4 rounded bg-slate-300/70 shrink-0"></div>
                <div class="h-3.5 flex-1 rounded bg-slate-300/60"></div>
            </div>
        </div>

        <!-- 4. SKELETON METRIC CARDS (6 KOLOM) -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4">
            <div
                v-for="idx in 6"
                :key="idx"
                class="p-4 rounded-2xl border border-slate-200/70 bg-white shadow-2xs flex flex-col justify-between"
            >
                <div class="flex items-center justify-between">
                    <div class="h-3 w-16 rounded bg-slate-200/80"></div>
                    <div class="w-8 h-8 rounded-xl bg-slate-100 border border-slate-200/60"></div>
                </div>
                <div class="mt-3 space-y-1.5">
                    <div class="h-7 w-10 rounded-md bg-slate-200/90"></div>
                    <div class="h-3 w-24 rounded bg-slate-100"></div>
                </div>
            </div>
        </div>

        <!-- 5. SKELETON SLOT PENEMPATAN LOGO EKSPOR (KHUSUS TAB LOGO) -->
        <div
            v-if="isLogoTab"
            class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4"
        >
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-7 h-7 rounded-lg bg-slate-100 border border-slate-200/70"></div>
                    <div class="h-5 w-72 sm:w-96 rounded bg-slate-200/90"></div>
                    <div class="h-5 w-24 rounded-full bg-slate-100"></div>
                </div>
                <div class="h-3.5 w-full max-w-3xl rounded bg-slate-100"></div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3.5">
                <div
                    v-for="idx in slotCount"
                    :key="idx"
                    class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 flex flex-col justify-between gap-3"
                >
                    <div class="space-y-2.5">
                        <div class="flex items-start justify-between gap-1.5">
                            <div class="h-4 w-24 rounded bg-slate-200/80"></div>
                            <div class="h-4 w-20 rounded-full bg-slate-200/70 shrink-0"></div>
                        </div>
                        <div class="flex items-center gap-2.5 p-2 rounded-lg bg-white border border-slate-200/80">
                            <div class="w-11 h-11 rounded-lg bg-slate-200/80 shrink-0"></div>
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="h-3.5 w-24 rounded bg-slate-200/80"></div>
                                <div class="h-2.5 w-20 rounded bg-slate-100"></div>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <div class="h-2.5 w-full rounded bg-slate-200/60"></div>
                            <div class="h-2.5 w-4/5 rounded bg-slate-200/60"></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 pt-2 border-t border-slate-200/70">
                        <div class="h-7 flex-1 rounded-lg bg-slate-200/70"></div>
                        <div class="h-7 flex-1 rounded-lg bg-slate-200/80"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 6. SKELETON SEARCH & FILTER TOOLBAR -->
        <div
            class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs"
        >
            <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full lg:w-auto">
                <div class="h-9 w-full sm:w-72 rounded-xl bg-slate-100 border border-slate-200/70"></div>
                <div class="h-9 w-60 rounded-xl bg-slate-100 border border-slate-200/70"></div>
            </div>
            <div class="h-4 w-36 rounded bg-slate-100"></div>
        </div>

        <!-- 7. SKELETON GALERI ASET (GRID / LIST) -->
        <div
            v-if="viewMode === 'list'"
            class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/80">
                            <th class="py-3 px-4 w-14"><div class="h-3 w-10 rounded bg-slate-200 mx-auto"></div></th>
                            <th class="py-3 px-4"><div class="h-3 w-32 rounded bg-slate-200"></div></th>
                            <th class="py-3 px-4 w-24"><div class="h-3 w-12 rounded bg-slate-200"></div></th>
                            <th class="py-3 px-4 w-32"><div class="h-3 w-16 rounded bg-slate-200"></div></th>
                            <th class="py-3 px-4 w-24"><div class="h-3 w-14 rounded bg-slate-200"></div></th>
                            <th class="py-3 px-4 w-44"><div class="h-3 w-24 rounded bg-slate-200"></div></th>
                            <th class="py-3 px-4 w-52"><div class="h-3 w-14 rounded bg-slate-200 ml-auto"></div></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in 6" :key="row">
                            <td class="py-3 px-4">
                                <div class="w-10 h-10 rounded-lg bg-slate-200/80 mx-auto"></div>
                            </td>
                            <td class="py-3 px-4 space-y-1.5">
                                <div class="h-3.5 w-44 rounded bg-slate-200/80"></div>
                                <div class="h-2.5 w-32 rounded bg-slate-100"></div>
                            </td>
                            <td class="py-3 px-4"><div class="h-5 w-12 rounded bg-slate-100"></div></td>
                            <td class="py-3 px-4"><div class="h-5 w-16 rounded-full bg-slate-100"></div></td>
                            <td class="py-3 px-4"><div class="h-3.5 w-14 rounded bg-slate-100"></div></td>
                            <td class="py-3 px-4"><div class="h-3.5 w-28 rounded bg-slate-100"></div></td>
                            <td class="py-3 px-4">
                                <div class="flex items-center justify-end gap-1.5">
                                    <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                                    <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                                    <div class="h-7 w-16 rounded-lg bg-slate-200/80"></div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-else
            class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-5"
        >
            <div
                v-for="idx in 8"
                :key="idx"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col justify-between"
            >
                <div class="h-44 sm:h-48 bg-slate-100/90 border-b border-slate-100 flex items-center justify-center p-4">
                    <div class="w-24 h-24 rounded-2xl bg-slate-200/80"></div>
                </div>
                <div class="p-4 space-y-3">
                    <div class="space-y-1.5">
                        <div class="h-4 w-3/4 rounded bg-slate-200/90"></div>
                        <div class="h-3 w-1/2 rounded bg-slate-100"></div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <div class="h-5 w-12 rounded-md bg-slate-100"></div>
                        <div class="h-5 w-16 rounded-md bg-slate-100"></div>
                        <div class="h-5 w-14 rounded-md bg-slate-100"></div>
                    </div>
                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1">
                            <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                            <div class="w-7 h-7 rounded-lg bg-slate-100"></div>
                        </div>
                        <div class="h-7 w-20 rounded-lg bg-slate-200/80"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
