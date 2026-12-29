<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    maxWidth: {
        type: String,
        default: '2xl',
    },
    closeable: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close']);
const dialog = ref();
const panelRef = ref(null);
const showSlot = ref(props.show);
let previousActiveElement = null;
let closeTimer = null;

function getFocusableElements() {
    if (!panelRef.value) return [];
    return Array.from(
        panelRef.value.querySelectorAll(
            'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    ).filter((el) => el.offsetParent !== null || el.getClientRects().length > 0);
}

watch(
    () => props.show,
    async () => {
        if (closeTimer) {
            clearTimeout(closeTimer);
            closeTimer = null;
        }
        if (props.show) {
            previousActiveElement = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.body.style.overflow = 'hidden';
            showSlot.value = true;

            if (dialog.value && !dialog.value.open) {
                dialog.value.showModal();
            }
            await nextTick();
            panelRef.value?.focus({ preventScroll: true });
        } else {
            document.body.style.overflow = '';

            closeTimer = setTimeout(() => {
                if (dialog.value && dialog.value.open) {
                    dialog.value.close();
                }
                showSlot.value = false;
                if (previousActiveElement && typeof previousActiveElement.focus === 'function') {
                    previousActiveElement.focus();
                }
                previousActiveElement = null;
                closeTimer = null;
            }, 105);
        }
    },
);

const close = () => {
    if (props.closeable) {
        emit('close');
    }
};

const handleKeydown = (e) => {
    if (!props.show) return;
    if (e.key === 'Escape') {
        e.preventDefault();
        close();
        return;
    }
    if (e.key === 'Tab' && panelRef.value) {
        const focusables = getFocusableElements();
        if (focusables.length === 0) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }
};

onMounted(() => document.addEventListener('keydown', handleKeydown));

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);

    document.body.style.overflow = '';
});

const maxWidthClass = computed(() => {
    return {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '3xl': 'sm:max-w-3xl',
        '4xl': 'sm:max-w-4xl',
        '5xl': 'sm:max-w-5xl',
        '6xl': 'sm:max-w-6xl',
        '7xl': 'sm:max-w-7xl',
        'full': 'sm:max-w-[96vw]',
        'landscape': 'sm:max-w-[95vw] lg:max-w-[92vw] xl:max-w-[90vw]',
    }[props.maxWidth] || (props.maxWidth?.startsWith('max-w-') ? props.maxWidth : 'sm:max-w-2xl');
});
</script>

<template>
    <Teleport to="body">
        <dialog
            class="z-[99999] m-0 min-h-full min-w-full overflow-y-auto bg-transparent backdrop:bg-transparent p-0 border-none outline-none focus:outline-none"
            ref="dialog"
            role="dialog"
            aria-modal="true"
            style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
        >
            <div
                class="fixed inset-0 z-[99999] overflow-y-auto p-2.5 sm:p-5 lg:p-6 flex min-h-full items-center justify-center"
                scroll-region
                style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
            >
                <Transition
                    enter-active-class="transition ease-out duration-150"
                    enter-from-class="opacity-0"
                    enter-to-class="opacity-100"
                    leave-active-class="transition ease-in duration-100"
                    leave-from-class="opacity-100"
                    leave-to-class="opacity-0"
                >
                    <div
                        v-show="show"
                        class="fixed inset-0 bg-slate-950/60 transition-opacity cursor-pointer"
                        style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                        @click="close"
                    />
                </Transition>

                <Transition
                    enter-active-class="transition ease-out duration-150"
                    enter-from-class="opacity-0 scale-95"
                    enter-to-class="opacity-100 scale-100"
                    leave-active-class="transition ease-in duration-100"
                    leave-from-class="opacity-100 scale-100"
                    leave-to-class="opacity-0 scale-95"
                >
                    <div
                        ref="panelRef"
                        tabindex="-1"
                        v-show="show"
                        class="relative transform overflow-x-hidden overflow-y-auto rounded-2xl bg-white shadow-lg transition-all w-full max-w-[95vw] max-h-[92dvh] border border-slate-200 my-auto outline-none focus:outline-none empty:hidden"
                        :class="maxWidthClass"
                    >
                        <slot v-if="showSlot" />
                    </div>
                </Transition>
            </div>
        </dialog>
    </Teleport>
</template>
