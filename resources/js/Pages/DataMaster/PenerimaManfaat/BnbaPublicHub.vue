<script setup>
import { ref, computed } from "vue";
import { Head } from "@inertiajs/vue3";
import ApplicationLogo from "@/Components/ApplicationLogo.vue";
import {
    Search,
    ExternalLink,
    AlertTriangle,
    School,
    Baby,
} from "lucide-vue-next";

const currentYear = new Date().getFullYear();

const props = defineProps({
    invalidReason: { type: String, default: null },
    unitSppg: { type: Object, default: () => ({}) },
    kpmItems: { type: Array, default: () => [] },
});

const search = ref("");

const PERMISSION_LABELS = {
    view: "Lihat Saja",
    edit_only: "Edit Saja",
    edit_delete: "Edit & Hapus",
    full: "Penuh (Tambah, Edit, Hapus)",
    edit: "Penuh (Tambah, Edit, Hapus)",
};

function getPermLabel(p) {
    return PERMISSION_LABELS[p] || "Lihat Saja";
}

function isPosyandu(kategori) {
    const k = (kategori || "").toLowerCase();
    return k.includes("posyandu") || k.includes("b3");
}

const filteredItems = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.kpmItems;
    return props.kpmItems.filter(
        (item) =>
            item.nama_kelompok.toLowerCase().includes(q) ||
            (item.kategori || "").toLowerCase().includes(q) ||
            (item.wilayah || "").toLowerCase().includes(q) ||
            (item.links || []).some((l) =>
                (l.label || "").toLowerCase().includes(q)
            )
    );
});
</script>

<template>
    <Head
        :title="
            invalidReason
                ? 'Link Induk BNBA Tidak Aktif'
                : `Portal BNBA - ${unitSppg.nama}`
        "
    />

    <div class="min-h-screen flex flex-col bg-gradient-to-b from-slate-50 to-slate-100 text-slate-900">
        <!-- Invalid State -->
        <div
            v-if="invalidReason"
            class="flex flex-1 items-center justify-center p-4"
        >
            <div
                class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm space-y-3"
            >
                <div
                    class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600"
                >
                    <AlertTriangle class="h-6 w-6" />
                </div>
                <h1 class="text-base font-bold text-slate-900">
                    Akses Link Tidak Tersedia
                </h1>
                <p class="text-xs text-slate-600">
                    {{ invalidReason }}
                </p>
            </div>
        </div>

        <!-- Linktree-Style Portal -->
        <div v-else class="w-full flex-1 px-4 py-6 sm:px-6 lg:px-8 space-y-5">
            <!-- Header -->
            <div class="text-center space-y-2">
                <ApplicationLogo class="mx-auto h-16 w-16" />
                <h1 class="text-lg font-extrabold text-slate-900">
                    {{ unitSppg.nama }}
                </h1>
                <p class="text-xs text-slate-500">
                    Portal Data BNBA Penerima Manfaat — Pilih KPM Anda di bawah ini
                </p>
            </div>

            <!-- Search -->
            <div class="relative mx-auto max-w-2xl">
                <Search
                    class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="search"
                    type="text"
                    placeholder="Cari nama sekolah, posyandu, atau tujuan..."
                    class="h-11 w-full rounded-2xl border border-slate-200 bg-white pl-10 pr-4 text-xs text-slate-800 shadow-2xs focus:border-primary focus:outline-none"
                />
            </div>

            <!-- Empty State -->
            <div
                v-if="filteredItems.length === 0"
                class="mx-auto max-w-xl rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-xs text-slate-500"
            >
                Belum ada link KPM yang aktif saat ini.
            </div>

            <!-- KPM Linktree Cards (Responsif Penuh Layar Tanpa Ruang Kosong) -->
            <div
                v-else
                class="flex flex-wrap gap-3.5"
            >
                <div
                    v-for="kpm in filteredItems"
                    :key="kpm.uid"
                    class="flex-1 min-w-full sm:min-w-[360px] flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                :class="
                                    isPosyandu(kpm.kategori)
                                        ? 'bg-pink-50 text-pink-600'
                                        : 'bg-blue-50 text-blue-600'
                                "
                            >
                                <Baby
                                    v-if="isPosyandu(kpm.kategori)"
                                    class="h-4 w-4"
                                />
                                <School v-else class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="truncate text-sm font-bold text-slate-900">
                                    {{ kpm.nama_kelompok }}
                                </h2>
                                <p class="truncate text-[11px] text-slate-500">
                                    {{ kpm.kategori }}
                                    <span v-if="kpm.wilayah">
                                        • {{ kpm.wilayah }}
                                    </span>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <a
                            v-for="link in kpm.links"
                            :key="link.uid"
                            :href="link.url"
                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs transition hover:border-primary hover:bg-primary/5 group"
                        >
                            <div class="min-w-0 space-y-0.5">
                                <div class="font-bold text-slate-800 group-hover:text-primary truncate">
                                    {{ link.label }}
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500">
                                    <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200 font-semibold text-slate-600">
                                        {{ getPermLabel(link.permission) }}
                                    </span>
                                    <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">
                                        {{ link.scope_text }}
                                    </span>
                                    <span v-if="link.expires_at">
                                        • s/d {{ link.expires_at }}
                                    </span>
                                </div>
                            </div>

                            <span
                                class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-[11px] font-semibold text-white group-hover:bg-primary/90"
                            >
                                Buka
                                <ExternalLink class="h-3 w-3" />
                            </span>
                        </a>
                    </div>
                </div>
            </div>

        </div>

        <footer class="mt-auto py-4 text-center text-[11px] text-slate-400">
            &copy; {{ currentYear }} SIPEGE - Sistem Pengelolaan SPPG
        </footer>
    </div>
</template>
