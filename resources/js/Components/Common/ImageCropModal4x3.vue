<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from "vue";
import {
    X,
    ZoomIn,
    ZoomOut,
    RotateCw,
    RotateCcw,
    Crop,
    Check,
    Loader2,
    Move,
} from "lucide-vue-next";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    imageSrc: {
        type: String,
        default: "",
    },
    fileName: {
        type: String,
        default: "foto-unit-sppg.jpg",
    },
    isSaving: {
        type: Boolean,
        default: false,
    },
    aspectRatio: {
        type: Number,
        default: 4 / 3,
    },
    outputWidth: {
        type: Number,
        default: 1200,
    },
    outputHeight: {
        type: Number,
        default: 900,
    },
    title: {
        type: String,
        default: "Sesuaikan & Crop Foto Unit SPPG",
    },
    subtitle: {
        type: String,
        default: "Geser dan atur perbesaran foto sebelum disimpan",
    },
    zIndexClass: {
        type: String,
        default: "z-50",
    },
});

const emit = defineEmits(["close", "confirm"]);

const containerRef = ref(null);
const previewCanvasRef = ref(null);

const loadedImg = ref(null);
const rotation = ref(0); // 0, 90, 180, 270
const zoom = ref(1);
const panX = ref(0);
const panY = ref(0);

const isDragging = ref(false);
const dragStartX = ref(0);
const dragStartY = ref(0);
const startPanX = ref(0);
const startPanY = ref(0);

const isExporting = ref(false);

const effectiveDims = computed(() => {
    if (!loadedImg.value) return { w: 400, h: 300 };
    const isSwapped = rotation.value % 180 !== 0;
    return {
        w: isSwapped ? loadedImg.value.naturalHeight : loadedImg.value.naturalWidth,
        h: isSwapped ? loadedImg.value.naturalWidth : loadedImg.value.naturalHeight,
    };
});

function getViewportSize() {
    const el = containerRef.value;
    if (!el) return { vw: 480, vh: 360 };
    const rect = el.getBoundingClientRect();
    return {
        vw: Math.max(200, rect.width),
        vh: Math.max(150, rect.height),
    };
}

function clampPan(nextX, nextY) {
    const img = loadedImg.value;
    if (!img) return { x: 0, y: 0 };

    const { vw, vh } = getViewportSize();
    const { w, h } = effectiveDims.value;

    const baseScale = Math.max(vw / w, vh / h);
    const drawnW = w * baseScale * zoom.value;
    const drawnH = h * baseScale * zoom.value;

    const maxOffsetX = Math.max(0, (drawnW - vw) / 2);
    const maxOffsetY = Math.max(0, (drawnH - vh) / 2);

    return {
        x: Math.max(-maxOffsetX, Math.min(maxOffsetX, nextX)),
        y: Math.max(-maxOffsetY, Math.min(maxOffsetY, nextY)),
    };
}

function drawPreview() {
    const canvas = previewCanvasRef.value;
    const img = loadedImg.value;
    if (!canvas || !img) return;

    const { vw, vh } = getViewportSize();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    canvas.width = Math.round(vw * dpr);
    canvas.height = Math.round(vh * dpr);

    const ctx = canvas.getContext("2d");
    if (!ctx) return;

    ctx.save();
    ctx.scale(dpr, dpr);
    ctx.clearRect(0, 0, vw, vh);
    ctx.fillStyle = "#0f172a";
    ctx.fillRect(0, 0, vw, vh);

    const { w, h } = effectiveDims.value;
    const baseScale = Math.max(vw / w, vh / h);
    const scale = baseScale * zoom.value;

    const clamped = clampPan(panX.value, panY.value);
    panX.value = clamped.x;
    panY.value = clamped.y;

    ctx.translate(vw / 2 + clamped.x, vh / 2 + clamped.y);
    ctx.rotate((rotation.value * Math.PI) / 180);
    ctx.scale(scale, scale);
    ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
    ctx.restore();
}

function resetTransform() {
    zoom.value = 1;
    panX.value = 0;
    panY.value = 0;
    rotation.value = 0;
    nextTick(drawPreview);
}

function loadImage(src) {
    if (!src) {
        loadedImg.value = null;
        return;
    }
    const img = new Image();
    img.onload = () => {
        loadedImg.value = img;
        resetTransform();
    };
    img.src = src;
}

watch(
    () => [props.show, props.imageSrc],
    ([visible, src]) => {
        if (visible && src) {
            loadImage(src);
        }
    },
    { immediate: true }
);

watch([zoom, rotation], () => {
    const clamped = clampPan(panX.value, panY.value);
    panX.value = clamped.x;
    panY.value = clamped.y;
    nextTick(drawPreview);
});

function onPointerDown(e) {
    if (props.isSaving || isExporting.value) return;
    isDragging.value = true;
    dragStartX.value = e.clientX;
    dragStartY.value = e.clientY;
    startPanX.value = panX.value;
    startPanY.value = panY.value;
    e.currentTarget?.setPointerCapture?.(e.pointerId);
}

function onPointerMove(e) {
    if (!isDragging.value) return;
    const dx = e.clientX - dragStartX.value;
    const dy = e.clientY - dragStartY.value;
    const clamped = clampPan(startPanX.value + dx, startPanY.value + dy);
    panX.value = clamped.x;
    panY.value = clamped.y;
    drawPreview();
}

function onPointerUp(e) {
    if (!isDragging.value) return;
    isDragging.value = false;
    e.currentTarget?.releasePointerCapture?.(e.pointerId);
}

function onWheel(e) {
    e.preventDefault();
    const delta = e.deltaY < 0 ? 0.1 : -0.1;
    zoom.value = Number(Math.max(1, Math.min(3, zoom.value + delta)).toFixed(2));
}

function rotateImage() {
    rotation.value = (rotation.value + 90) % 360;
}

async function handleConfirm() {
    const img = loadedImg.value;
    if (!img || props.isSaving || isExporting.value) return;

    isExporting.value = true;
    try {
        const { vw, vh } = getViewportSize();
        const { w, h } = effectiveDims.value;
        const baseScale = Math.max(vw / w, vh / h);
        const scale = baseScale * zoom.value;

        const outW = props.outputWidth;
        const outH = props.outputHeight;
        const outRatio = outW / vw;

        const outCanvas = document.createElement("canvas");
        outCanvas.width = outW;
        outCanvas.height = outH;
        const ctx = outCanvas.getContext("2d");

        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, outW, outH);

        ctx.translate(outW / 2 + panX.value * outRatio, outH / 2 + panY.value * outRatio);
        ctx.rotate((rotation.value * Math.PI) / 180);
        ctx.scale(scale * outRatio, scale * outRatio);
        ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);

        const blob = await new Promise((resolve) =>
            outCanvas.toBlob((b) => resolve(b), "image/jpeg", 0.88)
        );
        if (!blob) throw new Error("Gagal memproses hasil crop gambar.");

        const baseName = (props.fileName || "foto-unit-sppg").replace(/\.[^.]+$/, "");
        const croppedFile = new File([blob], `${baseName}.jpg`, {
            type: "image/jpeg",
        });

        emit("confirm", croppedFile);
    } finally {
        isExporting.value = false;
    }
}

onBeforeUnmount(() => {
    loadedImg.value = null;
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            :class="[
                'fixed inset-0 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs animate-in fade-in duration-150',
                zIndexClass,
            ]"
        >
            <div
                class="w-full max-w-xl rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden"
            >
                <!-- Header -->
                <div
                    class="flex items-center justify-between px-4 py-3 border-b border-slate-100 bg-slate-50/70"
                >
                    <div class="flex items-center gap-2">
                        <div
                            class="p-1.5 rounded-lg bg-blue-50 text-blue-600 border border-blue-100"
                        >
                            <Crop class="h-4 w-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                {{ title }}
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                {{ subtitle }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="$emit('close')"
                        :disabled="isSaving || isExporting"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer disabled:opacity-40"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Area Crop 4:3 -->
                <div class="p-4 space-y-3.5 bg-slate-50/40">
                    <div
                        ref="containerRef"
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @wheel="onWheel"
                        class="relative w-full aspect-[4/3] rounded-xl overflow-hidden bg-slate-900 border-2 border-blue-500/70 shadow-inner select-none touch-none"
                        :class="isDragging ? 'cursor-grabbing' : 'cursor-grab'"
                    >
                        <canvas
                            ref="previewCanvasRef"
                            class="w-full h-full block pointer-events-none"
                        />

                        <!-- Grid Rule-of-Thirds Overlay -->
                        <div
                            class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3"
                        >
                            <div class="border-r border-b border-white/25" />
                            <div class="border-r border-b border-white/25" />
                            <div class="border-b border-white/25" />
                            <div class="border-r border-b border-white/25" />
                            <div class="border-r border-b border-white/25" />
                            <div class="border-b border-white/25" />
                            <div class="border-r border-white/25" />
                            <div class="border-r border-white/25" />
                            <div />
                        </div>

                        <!-- Petunjuk Drag -->
                        <div
                            class="pointer-events-none absolute bottom-2 left-1/2 -translate-x-1/2 px-2.5 py-1 rounded-full bg-slate-950/65 text-white text-[10px] font-medium flex items-center gap-1.5 backdrop-blur-xs"
                        >
                            <Move class="h-3 w-3 text-blue-300" />
                            <span>Geser gambar &amp; atur zoom</span>
                        </div>
                    </div>

                    <!-- Kontrol Zoom & Putar -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 p-2.5 rounded-xl bg-white border border-slate-200"
                    >
                        <div class="flex items-center gap-2 flex-1 min-w-[190px]">
                            <button
                                type="button"
                                @click="zoom = Math.max(1, Number((zoom - 0.15).toFixed(2)))"
                                class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer"
                                title="Perkecil"
                            >
                                <ZoomOut class="h-3.5 w-3.5" />
                            </button>
                            <input
                                v-model.number="zoom"
                                type="range"
                                min="1"
                                max="3"
                                step="0.02"
                                class="flex-1 accent-blue-600 cursor-pointer"
                            />
                            <button
                                type="button"
                                @click="zoom = Math.min(3, Number((zoom + 0.15).toFixed(2)))"
                                class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer"
                                title="Perbesar"
                            >
                                <ZoomIn class="h-3.5 w-3.5" />
                            </button>
                            <span
                                class="text-[11px] font-mono font-semibold text-slate-600 w-11 text-right"
                            >
                                {{ Math.round(zoom * 100) }}%
                            </span>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="rotateImage"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium cursor-pointer"
                            >
                                <RotateCw class="h-3.5 w-3.5 text-slate-600" />
                                <span>Putar 90&deg;</span>
                            </button>
                            <button
                                type="button"
                                @click="resetTransform"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-medium cursor-pointer"
                            >
                                <RotateCcw class="h-3.5 w-3.5" />
                                <span>Reset</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer Tombol -->
                <div
                    class="flex items-center justify-end gap-2 px-4 py-3 border-t border-slate-100 bg-white"
                >
                    <button
                        type="button"
                        @click="$emit('close')"
                        :disabled="isSaving || isExporting"
                        class="px-3.5 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="handleConfirm"
                        :disabled="isSaving || isExporting || !loadedImg"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isSaving || isExporting" class="h-3.5 w-3.5 animate-spin" />
                        <Check v-else class="h-3.5 w-3.5" />
                        <span>{{ isSaving ? "Menyimpan..." : "Simpan Foto" }}</span>
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
