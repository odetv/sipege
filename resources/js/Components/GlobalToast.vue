<script setup>
import { ref, watch, nextTick } from "vue";
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from "lucide-vue-next";
import { useToast } from "@/Services/toast";

const { toasts, dismiss, pause, resume } = useToast();
const toastHostRef = ref(null);

watch(
    () => toasts.value.map((t) => t.id).join(","),
    async (ids) => {
        await nextTick();
        const el = toastHostRef.value;
        if (!el || typeof el.showPopover !== "function") return;
        try {
            if (ids) {
                if (el.matches(":popover-open")) {
                    el.hidePopover();
                }
                el.showPopover();
            } else if (el.matches(":popover-open")) {
                el.hidePopover();
            }
        } catch {
            // Fallback ke z-index normal jika browser tidak mendukung popover top-layer
        }
    },
    { immediate: true },
);

const VARIANT_STYLES = {
    success: {
        border: "border-emerald-200",
        iconWrap: "bg-emerald-50 text-emerald-700 border-emerald-200",
        title: "text-emerald-900",
        bar: "bg-emerald-500",
        icon: CheckCircle2,
        role: "status",
        ariaLive: "polite",
    },
    error: {
        border: "border-rose-200",
        iconWrap: "bg-rose-50 text-rose-700 border-rose-200",
        title: "text-rose-900",
        bar: "bg-rose-500",
        icon: AlertCircle,
        role: "alert",
        ariaLive: "assertive",
    },
    warning: {
        border: "border-amber-200",
        iconWrap: "bg-amber-50 text-amber-700 border-amber-200",
        title: "text-amber-950",
        bar: "bg-amber-500",
        icon: AlertTriangle,
        role: "alert",
        ariaLive: "assertive",
    },
    info: {
        border: "border-blue-200",
        iconWrap: "bg-blue-50 text-blue-700 border-blue-200",
        title: "text-blue-950",
        bar: "bg-blue-500",
        icon: Info,
        role: "status",
        ariaLive: "polite",
    },
};

function getVariant(type) {
    return VARIANT_STYLES[type] || VARIANT_STYLES.info;
}
</script>

<template>
    <Teleport to="body">
        <div
            ref="toastHostRef"
            popover="manual"
            aria-label="Notifikasi sistem"
            class="fixed top-4 right-4 left-4 sm:left-auto sm:w-[390px] m-0 p-0 border-0 bg-transparent overflow-visible z-[999999] pointer-events-none flex flex-col gap-2.5 print:hidden"
        >
            <TransitionGroup
                enter-active-class="transform transition ease-out duration-200"
                enter-from-class="translate-x-4 -translate-y-1 opacity-0"
                enter-to-class="translate-x-0 translate-y-0 opacity-100"
                leave-active-class="transform transition ease-in duration-150"
                leave-from-class="translate-x-0 opacity-100"
                leave-to-class="translate-x-4 opacity-0"
                move-class="transition-transform duration-200"
            >
                <div
                    v-for="item in toasts"
                    :key="item.id"
                    :role="getVariant(item.type).role"
                    :aria-live="getVariant(item.type).ariaLive"
                    @mouseenter="pause(item.id)"
                    @mouseleave="resume(item.id)"
                    @focusin="pause(item.id)"
                    @focusout="resume(item.id)"
                    :class="[
                        'pointer-events-auto relative overflow-hidden rounded-xl bg-white border shadow-lg text-slate-900',
                        getVariant(item.type).border,
                    ]"
                >
                    <div class="p-3.5 flex items-start gap-3">
                        <div
                            :class="[
                                'w-8 h-8 rounded-lg border flex items-center justify-center shrink-0',
                                getVariant(item.type).iconWrap,
                            ]"
                        >
                            <component
                                :is="getVariant(item.type).icon"
                                class="w-4 h-4"
                                aria-hidden="true"
                            />
                        </div>

                        <div class="flex-1 min-w-0">
                            <p
                                :class="[
                                    'text-xs font-bold leading-tight',
                                    getVariant(item.type).title,
                                ]"
                            >
                                {{ item.title }}
                            </p>
                            <p
                                class="text-xs text-slate-600 mt-1 leading-snug whitespace-pre-line break-words"
                            >
                                {{ item.message }}
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="dismiss(item.id)"
                            aria-label="Tutup notifikasi"
                            class="p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div
                        v-if="item.duration > 0"
                        class="h-0.5 w-full bg-slate-100"
                    >
                        <div
                            :class="[
                                'h-full global-toast-progress',
                                getVariant(item.type).bar,
                            ]"
                            :style="{
                                animationDuration: `${item.duration}ms`,
                                animationPlayState: item.paused
                                    ? 'paused'
                                    : 'running',
                            }"
                        ></div>
                    </div>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<style scoped>
@keyframes global-toast-shrink {
    from {
        width: 100%;
    }
    to {
        width: 0%;
    }
}

.global-toast-progress {
    width: 100%;
    animation-name: global-toast-shrink;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@media (prefers-reduced-motion: reduce) {
    .global-toast-progress {
        animation: none;
    }
}
</style>
