<script setup>
import { computed, ref, watch } from "vue";
import {
    X,
    Megaphone,
    Pin,
    ExternalLink,
    ChevronLeft,
    ChevronRight,
    Calendar,
} from "lucide-vue-next";

const props = defineProps({
    show: { type: Boolean, default: false },
    modalTitle: { type: String, default: "Informasi & Berita Terkini" },
    items: { type: Array, default: () => [] },
});

const emit = defineEmits(["close"]);

const activeIndex = ref(0);

watch(
    () => [props.show, props.items?.length],
    () => {
        activeIndex.value = 0;
    },
);

const activeItem = computed(() => {
    if (!Array.isArray(props.items) || props.items.length === 0) return null;
    return props.items[activeIndex.value] || props.items[0];
});

function getKategoriBadge(kategori) {
    switch (kategori) {
        case "Peringatan":
            return "bg-rose-50 text-rose-700 border-rose-200";
        case "Pembaruan Sistem":
            return "bg-indigo-50 text-indigo-700 border-indigo-200";
        case "Panduan":
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        case "Berita":
            return "bg-sky-50 text-sky-700 border-sky-200";
        default:
            return "bg-amber-50 text-amber-800 border-amber-200";
    }
}

function getKategoriAccent(kategori) {
    switch (kategori) {
        case "Peringatan":
            return "border-l-rose-500 bg-rose-50/50";
        case "Pembaruan Sistem":
            return "border-l-indigo-500 bg-indigo-50/50";
        case "Panduan":
            return "border-l-emerald-500 bg-emerald-50/50";
        case "Berita":
            return "border-l-sky-500 bg-sky-50/50";
        default:
            return "border-l-primary bg-primary/5";
    }
}

function isSafeUrl(url) {
    if (!url || typeof url !== "string") return false;
    const trimmed = url.trim();
    return (
        trimmed.startsWith("https://") ||
        trimmed.startsWith("http://") ||
        trimmed.startsWith("/")
    );
}

function prevItem() {
    if (!props.items || props.items.length <= 1) return;
    activeIndex.value =
        (activeIndex.value - 1 + props.items.length) % props.items.length;
}

function nextItem() {
    if (!props.items || props.items.length <= 1) return;
    activeIndex.value = (activeIndex.value + 1) % props.items.length;
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && activeItem"
            role="dialog"
            aria-modal="true"
            aria-labelledby="landing-berita-modal-title"
            tabindex="-1"
            @keydown.esc="$emit('close')"
            @click.self="$emit('close')"
            class="fixed inset-0 z-[99998] bg-slate-950/60 backdrop-blur-[2px] flex items-center justify-center p-3 sm:p-5 overflow-y-auto"
        >
            <div
                class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-xl max-h-[90dvh] flex flex-col overflow-hidden my-auto"
            >
                <!-- Header (Gaya Bersih Terang Sesuai UI SIPEGE) -->
                <div
                    class="px-5 py-4 bg-white border-b border-slate-200/80 flex items-center justify-between gap-3 shrink-0"
                >
                    <div class="flex items-center gap-3 min-w-0">
                        <div
                            class="h-10 w-10 rounded-xl bg-primary/10 text-primary border border-primary/15 flex items-center justify-center shrink-0"
                        >
                            <Megaphone class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <h2
                                id="landing-berita-modal-title"
                                class="text-sm sm:text-base font-bold text-slate-900 tracking-tight truncate"
                            >
                                {{ modalTitle }}
                            </h2>
                            <p
                                v-if="items.length > 1"
                                class="text-[11px] text-slate-500 mt-0.5"
                            >
                                Informasi {{ activeIndex + 1 }} dari {{ items.length }}
                            </p>
                            <p
                                v-else
                                class="text-[11px] text-slate-500 mt-0.5"
                            >
                                Pengumuman &amp; Informasi Resmi SIPEGE
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="$emit('close')"
                        aria-label="Tutup modal informasi"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer shrink-0"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Tab Selector bila lebih dari 1 item -->
                <div
                    v-if="items.length > 1"
                    class="px-5 py-2.5 bg-slate-50/80 border-b border-slate-200/80 flex items-center gap-1.5 overflow-x-auto shrink-0"
                >
                    <button
                        v-for="(it, idx) in items"
                        :key="it.id || idx"
                        type="button"
                        @click="activeIndex = idx"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors shrink-0 cursor-pointer flex items-center gap-1 border',
                            activeIndex === idx
                                ? 'bg-primary text-white border-primary shadow-2xs'
                                : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100',
                        ]"
                    >
                        <Pin v-if="it.is_pinned" class="h-3 w-3 shrink-0" />
                        <span class="max-w-[180px] truncate">{{ it.judul }}</span>
                    </button>
                </div>

                <!-- Body -->
                <div class="p-5 sm:p-6 overflow-y-auto space-y-4 flex-1 min-h-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                :class="[
                                    'px-2.5 py-0.5 rounded-full text-[11px] font-bold border',
                                    getKategoriBadge(activeItem.kategori),
                                ]"
                            >
                                {{ activeItem.kategori }}
                            </span>
                            <span
                                v-if="activeItem.is_pinned"
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-primary/10 text-primary border border-primary/20 inline-flex items-center gap-1"
                            >
                                <Pin class="h-3 w-3" />
                                <span>Disematkan</span>
                            </span>
                        </div>
                        <span
                            v-if="activeItem.updated_at"
                            class="text-[11px] text-slate-500 inline-flex items-center gap-1"
                        >
                            <Calendar class="h-3 w-3 text-slate-400" />
                            <span>{{ activeItem.updated_at }}</span>
                        </span>
                    </div>

                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 leading-snug">
                        {{ activeItem.judul }}
                    </h3>

                    <div
                        v-if="activeItem.ringkasan"
                        :class="[
                            'border-l-4 rounded-r-xl px-3.5 py-2.5 text-xs sm:text-sm font-medium text-slate-700 leading-relaxed',
                            getKategoriAccent(activeItem.kategori),
                        ]"
                    >
                        {{ activeItem.ringkasan }}
                    </div>

                    <div
                        class="text-xs sm:text-sm text-slate-600 leading-relaxed whitespace-pre-line break-words"
                    >
                        {{ activeItem.konten }}
                    </div>
                </div>

                <!-- Footer -->
                <div
                    class="px-5 py-3.5 bg-slate-50/90 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2 shrink-0"
                >
                    <div v-if="items.length > 1" class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="prevItem"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors"
                        >
                            <ChevronLeft class="h-3.5 w-3.5" />
                            <span>Sebelumnya</span>
                        </button>
                        <button
                            type="button"
                            @click="nextItem"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors"
                        >
                            <span>Berikutnya</span>
                            <ChevronRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <div v-else></div>

                    <div class="flex items-center gap-2 ml-auto">
                        <a
                            v-if="isSafeUrl(activeItem.tautan_url)"
                            :href="activeItem.tautan_url"
                            :target="activeItem.tautan_url.startsWith('/') ? '_self' : '_blank'"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-semibold shadow-2xs transition-colors"
                        >
                            <span>{{ activeItem.tautan_label || "Buka Tautan" }}</span>
                            <ExternalLink class="h-3.5 w-3.5" />
                        </a>
                        <button
                            type="button"
                            @click="$emit('close')"
                            class="px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
