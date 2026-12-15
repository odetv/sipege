<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";
import { AlertTriangle, Stamp, ArrowRight, Download, X } from "lucide-vue-next";

const instanceId = `mlw-${Math.random().toString(36).slice(2, 9)}`;
const isOpen = ref(false);
const docTitle = ref("Dokumen");
const missingSlots = ref([]);
let pendingResolver = null;

function settlePending(result) {
    const resolver = pendingResolver;
    pendingResolver = null;
    if (typeof resolver === "function") {
        resolver(Boolean(result));
    }
}

function handleMissingLogoEvent(event) {
    if (typeof window !== "undefined" && window.__SIPEGE_MISSING_LOGO_OWNER__ !== instanceId) {
        return;
    }
    // Batalkan konfirmasi sebelumnya jika ada panggilan baru
    if (pendingResolver) {
        settlePending(false);
    }
    const detail = event?.detail || {};
    docTitle.value = detail.docTitle || "Dokumen";
    missingSlots.value = Array.isArray(detail.missingSlots) ? detail.missingSlots : [];
    pendingResolver = typeof detail.resolve === "function" ? detail.resolve : null;
    isOpen.value = true;
}

function cancelModal() {
    isOpen.value = false;
    settlePending(false);
}

function proceedWithPlaceholder() {
    isOpen.value = false;
    settlePending(true);
}

function goToAsetDigital() {
    isOpen.value = false;
    settlePending(false);
    try {
        router.visit(route("aset-digital.logo"));
    } catch {
        window.location.href = "/aset-digital/logo";
    }
}

onMounted(() => {
    if (typeof window !== "undefined") {
        if (!window.__SIPEGE_MISSING_LOGO_OWNER__) {
            window.__SIPEGE_MISSING_LOGO_OWNER__ = instanceId;
        }
        window.addEventListener("sipege:missing-logos", handleMissingLogoEvent);
    }
});

onUnmounted(() => {
    settlePending(false);
    if (typeof window !== "undefined") {
        window.removeEventListener("sipege:missing-logos", handleMissingLogoEvent);
        if (window.__SIPEGE_MISSING_LOGO_OWNER__ === instanceId) {
            delete window.__SIPEGE_MISSING_LOGO_OWNER__;
        }
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isOpen"
                data-missing-logo-modal="centered"
                @click.self="cancelModal"
                class="fixed inset-0 z-[9999999] bg-slate-950/60 flex items-center justify-center p-4 overflow-y-auto"
            >
                <div class="bg-white rounded-2xl max-w-lg w-full border border-amber-200 shadow-2xl overflow-hidden text-xs my-auto">
                    <div class="px-5 py-4 bg-amber-50 border-b border-amber-100 flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <div class="p-2 rounded-xl bg-amber-100 text-amber-700 border border-amber-200 shrink-0">
                                <AlertTriangle class="h-5 w-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-extrabold text-slate-900 break-words">
                                    Logo Dokumen Belum Diisi
                                </h3>
                                <p class="text-[11px] text-amber-800 mt-0.5 leading-relaxed break-words">
                                    Konfirmasi unduhan <strong>{{ docTitle }}</strong>
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="cancelModal"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-amber-100/70 transition cursor-pointer shrink-0"
                            aria-label="Tutup"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-3">
                        <p class="text-xs text-slate-600 leading-relaxed break-words">
                            Slot logo berikut belum dipilih atau diunggah di <strong>Aset Digital</strong>. Anda dapat mengisinya terlebih dahulu atau tetap melanjutkan unduhan tanpa logo (bagian logo dibiarkan <strong>kosong / clear</strong>).
                        </p>

                        <div class="space-y-2 max-h-56 overflow-y-auto pr-0.5">
                            <div
                                v-for="slot in missingSlots"
                                :key="slot.key"
                                class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-start gap-2.5"
                            >
                                <Stamp class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-slate-900 text-xs break-words">{{ slot.label }}</div>
                                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug break-words">
                                        {{ slot.description }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <button
                            type="button"
                            @click="cancelModal"
                            class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer text-center"
                        >
                            Batal
                        </button>
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                            <button
                                type="button"
                                @click="goToAsetDigital"
                                class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold transition cursor-pointer"
                            >
                                <span>Isi Logo Dulu</span>
                                <ArrowRight class="w-3.5 h-3.5" />
                            </button>
                            <button
                                type="button"
                                @click="proceedWithPlaceholder"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold shadow-xs transition cursor-pointer"
                            >
                                <Download class="w-3.5 h-3.5" />
                                <span>Tetap Download</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
