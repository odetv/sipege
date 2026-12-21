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
    Sliders,
    Eraser,
    Paintbrush,
    MousePointerClick,
    Undo2,
    Square,
    ScanSearch,
} from "lucide-vue-next";
import {
    removeBackgroundWithAI,
    detectOmprengBounds,
    buildOmprengCutoutCanvas,
    buildFreeAiWithHoleFillCanvas,
    createRotatedSourceCanvas,
    eraseSpotAtNormalizedPoint,
    paintBrushSegmentOnCanvas,
    applyManualOpsToCanvas,
    applyAlphaFeatherToCanvas,
} from "@/Services/imageBackgroundRemover";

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
    allowRemoveBg: {
        type: Boolean,
        default: false,
    },
    initialRemoveBg: {
        type: Boolean,
        default: false,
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

// State Remove Background AI + Mode Koreksi
const removeBgEnabled = ref(false);
const bgMode = ref("ompreng"); // 'ompreng' | 'free'
const aiTolerance = ref(45); // 0..100
const edgeFeatherPx = ref(2); // 0..12 px (default pudar sedikit agar tepi halus)
const isRemovingBg = ref(false);
const removeBgProgress = ref({ phase: "", percent: 0 });
const removeBgError = ref("");

const aiRawImg = ref(null);
const aiBaseRot = ref(0);
const activeCutoutCanvas = ref(null);

// Batas kotak ompreng dalam koordinat ternormalisasi [0..1] relatif terhadap gambar berotasi aiBaseRot
const trayBounds = ref({
    left: 0.1,
    top: 0.08,
    right: 0.9,
    bottom: 0.92,
    radius: 0.075,
    tiltDeg: 0,
});

// Drag state untuk 4 handle tepi bingkai ompreng
const activeEdgeDrag = ref(null); // { side, startX, startY, snapshot } | null
const handlePositions = ref({
    top: null,
    bottom: null,
    left: null,
    right: null,
});

// Koreksi manual area tertentu (Kuas Hapus / Kuas Pulihkan / Klik Area)
const manualTool = ref("pan"); // 'pan' | 'erase' | 'restore' | 'spot'
const brushSizePx = ref(24); // diameter kuas di layar (px)
const manualOps = ref([]); // riwayat { kind: 'spot'|'brush', ... }
const hoverCursor = ref(null); // { x, y } px di kontainer pratinjau

let activeBrushStroke = null;
let rotatedOrigCanvas = null;
let rotatedOrigKey = "";
const aiSessionCache = new Map();
let aiRequestSeq = 0;

const activeDrawSource = computed(() => {
    if (props.allowRemoveBg && removeBgEnabled.value && activeCutoutCanvas.value) {
        return activeCutoutCanvas.value;
    }
    return loadedImg.value;
});

const activeDrawRotation = computed(() => {
    if (props.allowRemoveBg && removeBgEnabled.value && activeCutoutCanvas.value) {
        return (rotation.value - aiBaseRot.value + 360) % 360;
    }
    return rotation.value;
});

function getSourceDimensions(src) {
    if (!src) return { w: 400, h: 300 };
    return {
        w: src.naturalWidth || src.width || 400,
        h: src.naturalHeight || src.height || 300,
    };
}

const effectiveDims = computed(() => {
    const src = activeDrawSource.value;
    const { w: natW, h: natH } = getSourceDimensions(src);
    const isSwapped = activeDrawRotation.value % 180 !== 0;
    return {
        w: isSwapped ? natH : natW,
        h: isSwapped ? natW : natH,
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
    const src = activeDrawSource.value;
    if (!src) return { x: 0, y: 0 };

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

function drawCheckerboard(ctx, width, height) {
    const size = 14;
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, width, height);
    ctx.fillStyle = "#e2e8f0";
    for (let y = 0; y < height; y += size) {
        const offset = Math.floor(y / size) % 2 === 0 ? 0 : size;
        for (let x = offset; x < width; x += size * 2) {
            ctx.fillRect(x, y, size, size);
        }
    }
}

function ensureRotatedOriginalCanvas() {
    if (!loadedImg.value) return null;
    const key = `${props.imageSrc}__rot=${aiBaseRot.value}`;
    if (rotatedOrigCanvas && rotatedOrigKey === key) {
        return rotatedOrigCanvas;
    }
    if (rotatedOrigCanvas) {
        rotatedOrigCanvas.width = 0;
        rotatedOrigCanvas.height = 0;
    }
    rotatedOrigCanvas = createRotatedSourceCanvas(loadedImg.value, aiBaseRot.value, 1280);
    rotatedOrigKey = key;
    return rotatedOrigCanvas;
}

function rebuildActiveCutout() {
    if (!loadedImg.value || !removeBgEnabled.value) {
        activeCutoutCanvas.value = null;
        return;
    }

    let base = null;
    if (bgMode.value === "ompreng") {
        base = buildOmprengCutoutCanvas(
            loadedImg.value,
            aiBaseRot.value,
            trayBounds.value,
            1280,
            aiRawImg.value,
            aiTolerance.value,
        );
    } else if (aiRawImg.value) {
        base = buildFreeAiWithHoleFillCanvas(
            loadedImg.value,
            aiRawImg.value,
            aiBaseRot.value,
            1280,
            aiTolerance.value,
        );
    }

    if (base && manualOps.value.length > 0) {
        const orig = ensureRotatedOriginalCanvas();
        applyManualOpsToCanvas(base, orig, manualOps.value);
    }

    if (base && edgeFeatherPx.value > 0) {
        applyAlphaFeatherToCanvas(base, edgeFeatherPx.value);
    }

    activeCutoutCanvas.value = base;
}

function updateHandlePositions(vw, vh, cw, ch, scale, drawRotDeg, clamped) {
    if (
        !props.allowRemoveBg ||
        !removeBgEnabled.value ||
        bgMode.value !== "ompreng" ||
        !activeCutoutCanvas.value ||
        manualTool.value !== "pan"
    ) {
        handlePositions.value = { top: null, bottom: null, left: null, right: null };
        return;
    }

    const b = trayBounds.value;
    const cxN = (b.left + b.right) / 2;
    const cyN = (b.top + b.bottom) / 2;
    const halfW = ((b.right - b.left) * cw) / 2;
    const halfH = ((b.bottom - b.top) * ch) / 2;

    const tiltRad = (Number(b.tiltDeg || 0) * Math.PI) / 180;
    const drawRad = (drawRotDeg * Math.PI) / 180;

    const projectLocalPoint = (lx, ly) => {
        const tx = lx * Math.cos(tiltRad) - ly * Math.sin(tiltRad);
        const ty = lx * Math.sin(tiltRad) + ly * Math.cos(tiltRad);
        const ix = (cxN - 0.5) * cw + tx;
        const iy = (cyN - 0.5) * ch + ty;
        const rx = ix * Math.cos(drawRad) - iy * Math.sin(drawRad);
        const ry = ix * Math.sin(drawRad) + iy * Math.cos(drawRad);
        return {
            x: Math.max(30, Math.min(vw - 30, vw / 2 + clamped.x + rx * scale)),
            y: Math.max(16, Math.min(vh - 16, vh / 2 + clamped.y + ry * scale)),
        };
    };

    handlePositions.value = {
        top: projectLocalPoint(0, -halfH),
        bottom: projectLocalPoint(0, halfH),
        left: projectLocalPoint(-halfW, 0),
        right: projectLocalPoint(halfW, 0),
    };
}

function drawPreview() {
    const canvas = previewCanvasRef.value;
    const src = activeDrawSource.value;
    if (!canvas || !src) return;

    const { vw, vh } = getViewportSize();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const cw = Math.round(vw * dpr);
    const ch = Math.round(vh * dpr);
    if (canvas.width !== cw || canvas.height !== ch) {
        canvas.width = cw;
        canvas.height = ch;
    }

    const ctx = canvas.getContext("2d");
    if (!ctx) return;

    const { w: natW, h: natH } = getSourceDimensions(src);
    const { w, h } = effectiveDims.value;
    const baseScale = Math.max(vw / w, vh / h);
    const scale = baseScale * zoom.value;
    const drawRot = activeDrawRotation.value;

    const clamped = clampPan(panX.value, panY.value);
    panX.value = clamped.x;
    panY.value = clamped.y;

    const showingCutout =
        props.allowRemoveBg && removeBgEnabled.value && Boolean(activeCutoutCanvas.value);

    updateHandlePositions(vw, vh, natW, natH, scale, drawRot, clamped);

    ctx.save();
    if (showingCutout) {
        drawCheckerboard(ctx, cw, ch);
    } else {
        ctx.fillStyle = "#0f172a";
        ctx.fillRect(0, 0, cw, ch);
    }

    ctx.scale(dpr, dpr);
    ctx.translate(vw / 2 + clamped.x, vh / 2 + clamped.y);
    ctx.rotate((drawRot * Math.PI) / 180);
    ctx.scale(scale, scale);
    ctx.drawImage(src, -natW / 2, -natH / 2);

    // Garis panduan tipis bingkai ompreng hanya saat mode Geser (tidak menghalangi saat menguas)
    if (showingCutout && bgMode.value === "ompreng" && manualTool.value === "pan") {
        const b = trayBounds.value;
        const bx = (b.left - 0.5) * natW;
        const by = (b.top - 0.5) * natH;
        const bw = (b.right - b.left) * natW;
        const bh = (b.bottom - b.top) * natH;
        const radPx = Math.max(0, Number(b.radius || 0.075) * Math.min(bw, bh));
        const tiltRad = (Number(b.tiltDeg || 0) * Math.PI) / 180;

        ctx.save();
        ctx.translate(bx + bw / 2, by + bh / 2);
        ctx.rotate(tiltRad);
        ctx.strokeStyle = "rgba(79, 70, 229, 0.85)";
        ctx.lineWidth = Math.max(1.5, 2 / scale);
        ctx.setLineDash([Math.max(4, 6 / scale), Math.max(3, 4 / scale)]);

        const rr = Math.min(radPx, bw / 2, bh / 2);
        const x0 = -bw / 2;
        const y0 = -bh / 2;
        ctx.beginPath();
        ctx.moveTo(x0 + rr, y0);
        ctx.lineTo(x0 + bw - rr, y0);
        ctx.quadraticCurveTo(x0 + bw, y0, x0 + bw, y0 + rr);
        ctx.lineTo(x0 + bw, y0 + bh - rr);
        ctx.quadraticCurveTo(x0 + bw, y0 + bh, x0 + bw - rr, y0 + bh);
        ctx.lineTo(x0 + rr, y0 + bh);
        ctx.quadraticCurveTo(x0, y0 + bh, x0, y0 + bh - rr);
        ctx.lineTo(x0, y0 + rr);
        ctx.quadraticCurveTo(x0, y0, x0 + rr, y0);
        ctx.closePath();
        ctx.stroke();
        ctx.restore();
    }

    ctx.restore();
}

function resetTransform() {
    zoom.value = 1;
    panX.value = 0;
    panY.value = 0;
    rotation.value = 0;
    nextTick(drawPreview);
}

async function runAiBackgroundRemoval() {
    if (!props.allowRemoveBg || !loadedImg.value || isRemovingBg.value) return;
    const srcKey = `${props.imageSrc}__rot=${rotation.value}`;

    removeBgError.value = "";
    removeBgEnabled.value = true;
    manualTool.value = "pan";
    manualOps.value = [];

    const cached = aiSessionCache.get(srcKey);
    if (cached) {
        aiRawImg.value = cached.aiImg;
        aiBaseRot.value = cached.baseRot;
        trayBounds.value = { ...cached.bounds };
        rebuildActiveCutout();
        nextTick(drawPreview);
        return;
    }

    const reqId = ++aiRequestSeq;
    isRemovingBg.value = true;
    removeBgProgress.value = { phase: "Menyiapkan AI...", percent: 5 };

    try {
        const res = await removeBackgroundWithAI(loadedImg.value, {
            rotationDeg: rotation.value,
            onProgress: (info) => {
                if (reqId === aiRequestSeq) {
                    removeBgProgress.value = info;
                }
            },
        });
        if (reqId !== aiRequestSeq || !props.show) return;

        const detectedBounds = detectOmprengBounds(
            loadedImg.value,
            res.image,
            rotation.value,
        );

        aiSessionCache.set(srcKey, {
            aiImg: res.image,
            baseRot: rotation.value,
            bounds: detectedBounds,
        });

        aiRawImg.value = res.image;
        aiBaseRot.value = rotation.value;
        trayBounds.value = { ...detectedBounds };
        rebuildActiveCutout();
        nextTick(drawPreview);
    } catch (err) {
        if (reqId !== aiRequestSeq) return;
        removeBgEnabled.value = false;
        aiRawImg.value = null;
        activeCutoutCanvas.value = null;
        removeBgError.value =
            err?.message ||
            "Gagal memproses hapus latar belakang. Pastikan koneksi internet stabil atau coba foto ulang.";
        nextTick(drawPreview);
    } finally {
        if (reqId === aiRequestSeq) {
            isRemovingBg.value = false;
        }
    }
}

function toggleRemoveBg(enable) {
    if (!props.allowRemoveBg) return;
    if (enable) {
        runAiBackgroundRemoval();
    } else {
        aiRequestSeq++;
        isRemovingBg.value = false;
        removeBgEnabled.value = false;
        removeBgError.value = "";
        manualTool.value = "pan";
        manualOps.value = [];
        hoverCursor.value = null;
        activeCutoutCanvas.value = null;
        nextTick(drawPreview);
    }
}

function switchBgMode(mode) {
    bgMode.value = mode;
    rebuildActiveCutout();
    nextTick(drawPreview);
}

function redetectTrayBounds() {
    if (!loadedImg.value) return;
    trayBounds.value = detectOmprengBounds(
        loadedImg.value,
        aiRawImg.value,
        aiBaseRot.value,
    );
    rebuildActiveCutout();
    nextTick(drawPreview);
}

function undoLastManualOp() {
    if (!manualOps.value.length) return;
    manualOps.value = manualOps.value.slice(0, -1);
    rebuildActiveCutout();
    nextTick(drawPreview);
}

function resetManualOps() {
    if (!manualOps.value.length) return;
    manualOps.value = [];
    rebuildActiveCutout();
    nextTick(drawPreview);
}

function startEdgeHandleDrag(side, e) {
    if (!activeCutoutCanvas.value || isRemovingBg.value || manualTool.value !== "pan") return;
    e.stopPropagation();
    e.preventDefault();
    activeEdgeDrag.value = {
        side,
        startX: e.clientX,
        startY: e.clientY,
        snapshot: { ...trayBounds.value },
    };
    e.currentTarget?.setPointerCapture?.(e.pointerId);
}

function moveEdgeHandleDrag(e) {
    if (!activeEdgeDrag.value || !activeCutoutCanvas.value) return;
    const dx = e.clientX - activeEdgeDrag.value.startX;
    const dy = e.clientY - activeEdgeDrag.value.startY;

    const { vw, vh } = getViewportSize();
    const { w: natW, h: natH } = getSourceDimensions(activeCutoutCanvas.value);
    const { w, h } = effectiveDims.value;
    const scale = Math.max(vw / w, vh / h) * zoom.value;

    const totalAngleRad =
        ((activeDrawRotation.value + Number(trayBounds.value.tiltDeg || 0)) * Math.PI) / 180;
    const du = (dx * Math.cos(totalAngleRad) + dy * Math.sin(totalAngleRad)) / scale;
    const dv = (-dx * Math.sin(totalAngleRad) + dy * Math.cos(totalAngleRad)) / scale;

    const s = activeEdgeDrag.value.snapshot;
    const next = { ...trayBounds.value };
    const minSpan = 0.25;

    if (activeEdgeDrag.value.side === "top") {
        next.top = Math.max(0, Math.min(next.bottom - minSpan, s.top + dv / natH));
    } else if (activeEdgeDrag.value.side === "bottom") {
        next.bottom = Math.min(1, Math.max(next.top + minSpan, s.bottom + dv / natH));
    } else if (activeEdgeDrag.value.side === "left") {
        next.left = Math.max(0, Math.min(next.right - minSpan, s.left + du / natW));
    } else if (activeEdgeDrag.value.side === "right") {
        next.right = Math.min(1, Math.max(next.left + minSpan, s.right + du / natW));
    }

    trayBounds.value = next;
    rebuildActiveCutout();
    drawPreview();
}

function endEdgeHandleDrag(e) {
    if (!activeEdgeDrag.value) return;
    activeEdgeDrag.value = null;
    e.currentTarget?.releasePointerCapture?.(e.pointerId);
}

function clientPointToImageNorm(clientX, clientY) {
    const el = containerRef.value;
    const src = activeCutoutCanvas.value;
    if (!el || !src) return null;
    const rect = el.getBoundingClientRect();
    const { vw, vh } = getViewportSize();
    const { w: natW, h: natH } = getSourceDimensions(src);
    const { w, h } = effectiveDims.value;
    const scale = Math.max(vw / w, vh / h) * zoom.value;
    const clamped = clampPan(panX.value, panY.value);

    const sx = ((clientX - rect.left) / Math.max(1, rect.width)) * vw;
    const sy = ((clientY - rect.top) / Math.max(1, rect.height)) * vh;

    const dx = sx - (vw / 2 + clamped.x);
    const dy = sy - (vh / 2 + clamped.y);
    const rad = (-activeDrawRotation.value * Math.PI) / 180;
    const ix = (dx * Math.cos(rad) - dy * Math.sin(rad)) / scale;
    const iy = (dx * Math.sin(rad) + dy * Math.cos(rad)) / scale;

    return {
        nx: Math.max(0, Math.min(1, ix / natW + 0.5)),
        ny: Math.max(0, Math.min(1, iy / natH + 0.5)),
        sx: clientX - rect.left,
        sy: clientY - rect.top,
        scale,
        natW,
        natH,
    };
}

function loadImage(src) {
    if (!src) {
        loadedImg.value = null;
        return;
    }
    const isRemoteHttp = /^https?:\/\//i.test(src) && !src.startsWith(window.location.origin);
    const img = new Image();
    if (isRemoteHttp) {
        img.crossOrigin = "anonymous";
    }
    img.onload = () => {
        loadedImg.value = img;
        resetTransform();
        if (props.allowRemoveBg && props.initialRemoveBg) {
            nextTick(() => runAiBackgroundRemoval());
        }
    };
    img.onerror = () => {
        if (isRemoteHttp) {
            const fallbackImg = new Image();
            fallbackImg.onload = () => {
                loadedImg.value = fallbackImg;
                resetTransform();
            };
            fallbackImg.src = src;
        }
    };
    img.src = src;
}

watch(
    () => [props.show, props.imageSrc],
    ([visible, src]) => {
        if (visible && src) {
            aiRequestSeq++;
            isRemovingBg.value = false;
            removeBgEnabled.value = Boolean(props.allowRemoveBg && props.initialRemoveBg);
            bgMode.value = "ompreng";
            aiTolerance.value = 45;
            edgeFeatherPx.value = 2;
            aiRawImg.value = null;
            aiBaseRot.value = 0;
            activeCutoutCanvas.value = null;
            manualTool.value = "pan";
            manualOps.value = [];
            hoverCursor.value = null;
            activeBrushStroke = null;
            removeBgError.value = "";
            removeBgProgress.value = { phase: "", percent: 0 };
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

watch(
    () => [trayBounds.value.radius, trayBounds.value.tiltDeg, aiTolerance.value, edgeFeatherPx.value, manualTool.value],
    () => {
        if (props.allowRemoveBg && removeBgEnabled.value && !activeEdgeDrag.value) {
            rebuildActiveCutout();
            nextTick(drawPreview);
        }
    },
);

function onPointerDown(e) {
    if (props.isSaving || isExporting.value || isRemovingBg.value || activeEdgeDrag.value) return;

    if (props.allowRemoveBg && removeBgEnabled.value && activeCutoutCanvas.value) {
        if (manualTool.value === "spot") {
            const pt = clientPointToImageNorm(e.clientX, e.clientY);
            if (!pt) return;
            const op = { kind: "spot", nx: pt.nx, ny: pt.ny, tol: aiTolerance.value };
            manualOps.value = [...manualOps.value, op];
            eraseSpotAtNormalizedPoint(
                activeCutoutCanvas.value,
                [{ nx: pt.nx, ny: pt.ny }],
                aiTolerance.value,
            );
            drawPreview();
            return;
        }

        if (manualTool.value === "erase" || manualTool.value === "restore") {
            const pt = clientPointToImageNorm(e.clientX, e.clientY);
            if (!pt) return;
            const radiusN = (brushSizePx.value / 2) / (pt.scale * Math.min(pt.natW, pt.natH));
            const mode = manualTool.value;
            const orig = mode === "restore" ? ensureRotatedOriginalCanvas() : null;

            activeBrushStroke = {
                kind: "brush",
                mode,
                radiusN,
                points: [{ nx: pt.nx, ny: pt.ny }],
            };
            hoverCursor.value = { x: pt.sx, y: pt.sy };
            paintBrushSegmentOnCanvas(
                activeCutoutCanvas.value,
                orig,
                mode,
                { nx: pt.nx, ny: pt.ny },
                { nx: pt.nx, ny: pt.ny },
                radiusN,
                edgeFeatherPx.value,
            );
            drawPreview();
            e.currentTarget?.setPointerCapture?.(e.pointerId);
            return;
        }
    }

    isDragging.value = true;
    dragStartX.value = e.clientX;
    dragStartY.value = e.clientY;
    startPanX.value = panX.value;
    startPanY.value = panY.value;
    e.currentTarget?.setPointerCapture?.(e.pointerId);
}

function onPointerMove(e) {
    if (
        props.allowRemoveBg &&
        removeBgEnabled.value &&
        (manualTool.value === "erase" || manualTool.value === "restore")
    ) {
        const el = containerRef.value;
        if (el) {
            const rect = el.getBoundingClientRect();
            hoverCursor.value = {
                x: e.clientX - rect.left,
                y: e.clientY - rect.top,
            };
        }
    }

    if (activeBrushStroke && activeCutoutCanvas.value) {
        const pt = clientPointToImageNorm(e.clientX, e.clientY);
        if (!pt) return;
        const pts = activeBrushStroke.points;
        const prev = pts[pts.length - 1];
        const next = { nx: pt.nx, ny: pt.ny };
        pts.push(next);

        const orig =
            activeBrushStroke.mode === "restore" ? ensureRotatedOriginalCanvas() : null;
        paintBrushSegmentOnCanvas(
            activeCutoutCanvas.value,
            orig,
            activeBrushStroke.mode,
            prev,
            next,
            activeBrushStroke.radiusN,
            edgeFeatherPx.value,
        );
        drawPreview();
        return;
    }

    if (!isDragging.value) return;
    const dx = e.clientX - dragStartX.value;
    const dy = e.clientY - dragStartY.value;
    const clamped = clampPan(startPanX.value + dx, startPanY.value + dy);
    panX.value = clamped.x;
    panY.value = clamped.y;
    drawPreview();
}

function onPointerUp(e) {
    if (activeBrushStroke) {
        manualOps.value = [...manualOps.value, activeBrushStroke];
        activeBrushStroke = null;
        e.currentTarget?.releasePointerCapture?.(e.pointerId);
        return;
    }
    if (!isDragging.value) return;
    isDragging.value = false;
    e.currentTarget?.releasePointerCapture?.(e.pointerId);
}

function onPointerLeave() {
    hoverCursor.value = null;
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
    const src = activeDrawSource.value;
    if (!src || props.isSaving || isExporting.value || isRemovingBg.value) return;

    isExporting.value = true;
    try {
        const { vw, vh } = getViewportSize();
        const { w: natW, h: natH } = getSourceDimensions(src);
        const { w, h } = effectiveDims.value;
        const baseScale = Math.max(vw / w, vh / h);
        const scale = baseScale * zoom.value;
        const drawRot = activeDrawRotation.value;

        const useTransparent = Boolean(
            props.allowRemoveBg && removeBgEnabled.value && activeCutoutCanvas.value,
        );
        const outW = useTransparent ? Math.min(1000, props.outputWidth) : props.outputWidth;
        const outH = useTransparent
            ? Math.round((outW * props.outputHeight) / props.outputWidth)
            : props.outputHeight;
        const outRatio = outW / vw;

        const outCanvas = document.createElement("canvas");
        outCanvas.width = outW;
        outCanvas.height = outH;
        const ctx = outCanvas.getContext("2d");

        if (!useTransparent) {
            ctx.fillStyle = "#ffffff";
            ctx.fillRect(0, 0, outW, outH);
        } else {
            ctx.clearRect(0, 0, outW, outH);
        }

        ctx.save();
        ctx.translate(outW / 2 + panX.value * outRatio, outH / 2 + panY.value * outRatio);
        ctx.rotate((drawRot * Math.PI) / 180);
        ctx.scale(scale * outRatio, scale * outRatio);
        ctx.drawImage(src, -natW / 2, -natH / 2);
        ctx.restore();

        const mimeType = useTransparent ? "image/webp" : "image/jpeg";
        let blob = await new Promise((resolve) =>
            outCanvas.toBlob((b) => resolve(b), mimeType, 0.90)
        );
        let finalExt = useTransparent ? "webp" : "jpg";
        let finalMime = mimeType;

        if (!blob && useTransparent) {
            blob = await new Promise((resolve) =>
                outCanvas.toBlob((b) => resolve(b), "image/png")
            );
            finalExt = "png";
            finalMime = "image/png";
        }
        if (!blob) throw new Error("Gagal memproses hasil crop gambar.");

        const baseName = (props.fileName || "foto-unit-sppg").replace(/\.[^.]+$/, "");
        const croppedFile = new File([blob], `${baseName}.${finalExt}`, {
            type: finalMime,
        });

        emit("confirm", croppedFile);
    } finally {
        isExporting.value = false;
    }
}

onBeforeUnmount(() => {
    aiRequestSeq++;
    loadedImg.value = null;
    aiRawImg.value = null;
    activeCutoutCanvas.value = null;
    aiSessionCache.clear();
    if (rotatedOrigCanvas) {
        rotatedOrigCanvas.width = 0;
        rotatedOrigCanvas.height = 0;
        rotatedOrigCanvas = null;
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            role="dialog"
            aria-modal="true"
            tabindex="-1"
            @keydown.esc="$emit('close')"
            :class="[
                'fixed inset-0 flex items-center justify-center p-3 sm:p-4 bg-slate-950/75 animate-in fade-in duration-150',
                zIndexClass,
            ]"
        >
            <div
                class="w-full max-w-xl max-h-[94dvh] flex flex-col rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden"
            >
                <!-- Header -->
                <div
                    class="flex items-center justify-between px-4 py-3 border-b border-slate-100 bg-slate-50/70 shrink-0"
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
                            <p class="text-[11px] text-slate-600">
                                {{ subtitle }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="$emit('close')"
                        :disabled="isSaving || isExporting"
                        aria-label="Tutup modal potong gambar"
                        class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer disabled:opacity-40"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Area Crop 4:3 + Opsi Hapus Latar Belakang -->
                <div class="p-3.5 sm:p-4 space-y-3 bg-slate-50/40 overflow-y-auto flex-1 min-h-0">
                    <div
                        ref="containerRef"
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @pointerleave="onPointerLeave"
                        @wheel="onWheel"
                        class="relative w-full aspect-[4/3] rounded-xl overflow-hidden bg-slate-900 border-2 border-blue-500/70 shadow-inner select-none touch-none"
                        :class="
                            removeBgEnabled && (manualTool === 'erase' || manualTool === 'restore')
                                ? 'cursor-none'
                                : removeBgEnabled && manualTool === 'spot'
                                  ? 'cursor-crosshair'
                                  : isDragging
                                    ? 'cursor-grabbing'
                                    : 'cursor-grab'
                        "
                    >
                        <canvas
                            ref="previewCanvasRef"
                            class="w-full h-full block pointer-events-none"
                        />

                        <!-- Kursor Lingkaran Kuas (Kuas Hapus / Kuas Pulihkan) -->
                        <div
                            v-if="
                                removeBgEnabled &&
                                activeCutoutCanvas &&
                                (manualTool === 'erase' || manualTool === 'restore') &&
                                hoverCursor
                            "
                            :style="{
                                left: `${hoverCursor.x}px`,
                                top: `${hoverCursor.y}px`,
                                width: `${brushSizePx}px`,
                                height: `${brushSizePx}px`,
                            }"
                            :class="[
                                'pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 rounded-full border-2 shadow-sm z-20',
                                manualTool === 'erase'
                                    ? 'border-rose-500 bg-rose-500/15'
                                    : 'border-emerald-500 bg-emerald-500/15',
                            ]"
                        />

                        <!-- 4 Handle Interaktif (Mode AI Koreksi saat alat = Geser) -->
                        <template
                            v-if="
                                removeBgEnabled &&
                                bgMode === 'ompreng' &&
                                manualTool === 'pan' &&
                                activeCutoutCanvas &&
                                !isRemovingBg
                            "
                        >
                            <button
                                v-if="handlePositions.top"
                                type="button"
                                @pointerdown="(e) => startEdgeHandleDrag('top', e)"
                                @pointermove="moveEdgeHandleDrag"
                                @pointerup="endEdgeHandleDrag"
                                @pointercancel="endEdgeHandleDrag"
                                :style="{
                                    left: `${handlePositions.top.x}px`,
                                    top: `${handlePositions.top.y}px`,
                                }"
                                class="absolute -translate-x-1/2 -translate-y-1/2 z-20 px-2.5 py-1 rounded-md bg-indigo-600 text-white shadow-md border-2 border-white text-[9.5px] font-black cursor-ns-resize touch-none hover:bg-indigo-700 whitespace-nowrap"
                            >
                                Atas
                            </button>
                            <button
                                v-if="handlePositions.bottom"
                                type="button"
                                @pointerdown="(e) => startEdgeHandleDrag('bottom', e)"
                                @pointermove="moveEdgeHandleDrag"
                                @pointerup="endEdgeHandleDrag"
                                @pointercancel="endEdgeHandleDrag"
                                :style="{
                                    left: `${handlePositions.bottom.x}px`,
                                    top: `${handlePositions.bottom.y}px`,
                                }"
                                class="absolute -translate-x-1/2 -translate-y-1/2 z-20 px-2.5 py-1 rounded-md bg-indigo-600 text-white shadow-md border-2 border-white text-[9.5px] font-black cursor-ns-resize touch-none hover:bg-indigo-700 whitespace-nowrap"
                            >
                                Bawah
                            </button>
                            <button
                                v-if="handlePositions.left"
                                type="button"
                                @pointerdown="(e) => startEdgeHandleDrag('left', e)"
                                @pointermove="moveEdgeHandleDrag"
                                @pointerup="endEdgeHandleDrag"
                                @pointercancel="endEdgeHandleDrag"
                                :style="{
                                    left: `${handlePositions.left.x}px`,
                                    top: `${handlePositions.left.y}px`,
                                }"
                                class="absolute -translate-x-1/2 -translate-y-1/2 z-20 px-2 py-1 rounded-md bg-indigo-600 text-white shadow-md border-2 border-white text-[9.5px] font-black cursor-ew-resize touch-none hover:bg-indigo-700 whitespace-nowrap"
                            >
                                Kiri
                            </button>
                            <button
                                v-if="handlePositions.right"
                                type="button"
                                @pointerdown="(e) => startEdgeHandleDrag('right', e)"
                                @pointermove="moveEdgeHandleDrag"
                                @pointerup="endEdgeHandleDrag"
                                @pointercancel="endEdgeHandleDrag"
                                :style="{
                                    left: `${handlePositions.right.x}px`,
                                    top: `${handlePositions.right.y}px`,
                                }"
                                class="absolute -translate-x-1/2 -translate-y-1/2 z-20 px-2 py-1 rounded-md bg-indigo-600 text-white shadow-md border-2 border-white text-[9.5px] font-black cursor-ew-resize touch-none hover:bg-indigo-700 whitespace-nowrap"
                            >
                                Kanan
                            </button>
                        </template>

                        <!-- Overlay Loading Progress -->
                        <div
                            v-if="isRemovingBg"
                            class="absolute inset-0 bg-slate-950/75 flex flex-col items-center justify-center p-4 text-center z-30"
                        >
                            <div class="w-full max-w-xs rounded-2xl bg-white p-4 shadow-lg space-y-2.5">
                                <div class="flex items-center justify-center gap-2 text-indigo-700">
                                    <Loader2 class="h-5 w-5 animate-spin" />
                                    <span class="text-xs font-extrabold">Hapus Latar Belakang</span>
                                </div>
                                <p class="text-[11px] font-semibold text-slate-600">
                                    {{ removeBgProgress.phase || "Memproses gambar..." }}
                                </p>
                                <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                                    <div
                                        class="h-full bg-indigo-600 transition-all duration-200"
                                        :style="{ width: `${Math.max(8, removeBgProgress.percent || 10)}%` }"
                                    />
                                </div>
                                <p class="text-[10px] text-slate-600 font-mono">
                                    {{ removeBgProgress.percent || 0 }}%
                                </p>
                            </div>
                        </div>

                        <!-- Grid Rule-of-Thirds Overlay -->
                        <div
                            class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3"
                        >
                            <div class="border-r border-b border-white/20" />
                            <div class="border-r border-b border-white/20" />
                            <div class="border-b border-white/20" />
                            <div class="border-r border-b border-white/20" />
                            <div class="border-r border-b border-white/20" />
                            <div class="border-b border-white/20" />
                            <div class="border-r border-white/20" />
                            <div class="border-r border-white/20" />
                            <div />
                        </div>

                        <!-- Petunjuk Alat Aktif -->
                        <div
                            v-if="!removeBgEnabled || bgMode === 'free' || manualTool !== 'pan'"
                            class="pointer-events-none absolute bottom-2 left-1/2 -translate-x-1/2 px-2.5 py-1 rounded-md bg-slate-950/85 text-white text-[10px] font-medium flex items-center gap-1.5 whitespace-nowrap"
                        >
                            <Eraser v-if="removeBgEnabled && manualTool === 'erase'" class="h-3 w-3 text-rose-300" />
                            <Paintbrush v-else-if="removeBgEnabled && manualTool === 'restore'" class="h-3 w-3 text-emerald-300" />
                            <MousePointerClick v-else-if="removeBgEnabled && manualTool === 'spot'" class="h-3 w-3 text-amber-300" />
                            <Move v-else class="h-3 w-3 text-blue-300" />
                            <span>
                                {{
                                    removeBgEnabled && manualTool === "erase"
                                        ? "Usap area yang ingin dihapus"
                                        : removeBgEnabled && manualTool === "restore"
                                          ? "Usap area yang ingin dikembalikan"
                                          : removeBgEnabled && manualTool === "spot"
                                            ? "Klik area sisa yang ingin dihapus"
                                            : "Geser gambar & atur zoom"
                                }}
                            </span>
                        </div>
                    </div>

                    <!-- Panel Hapus Latar Belakang -->
                    <div
                        v-if="allowRemoveBg"
                        :class="[
                            'rounded-xl border p-3 transition-all',
                            removeBgEnabled
                                ? 'bg-indigo-50/80 border-indigo-200 space-y-2.5'
                                : 'bg-indigo-50/60 border-indigo-200/80',
                        ]"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                <div class="p-1.5 rounded-lg bg-indigo-600 text-white shrink-0">
                                    <Sliders class="h-3.5 w-3.5" />
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold text-slate-900">
                                        {{
                                            isRemovingBg
                                                ? "Memproses Hapus Latar Belakang..."
                                                : removeBgEnabled && activeCutoutCanvas
                                                  ? "Hapus Latar Belakang"
                                                  : "Hapus Latar Belakang?"
                                        }}
                                    </p>
                                    <p
                                        v-if="!removeBgEnabled && !isRemovingBg"
                                        class="text-[10.5px] text-slate-600 leading-snug"
                                    >
                                        Bersihkan latar belakang di sekitar foto menu.
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    v-if="!removeBgEnabled || !activeCutoutCanvas"
                                    type="button"
                                    @click="toggleRemoveBg(true)"
                                    :disabled="isRemovingBg || !loadedImg"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-60"
                                >
                                    <Loader2 v-if="isRemovingBg" class="h-3.5 w-3.5 animate-spin" />
                                    <Eraser v-else class="h-3.5 w-3.5" />
                                    <span>{{ isRemovingBg ? "Memproses..." : "Hapus Background" }}</span>
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    @click="toggleRemoveBg(false)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-bold transition cursor-pointer"
                                >
                                    <RotateCcw class="h-3 w-3" />
                                    <span>Kembalikan Asli</span>
                                </button>
                            </div>
                        </div>

                        <p
                            v-if="removeBgError"
                            class="text-[11px] font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5"
                        >
                            {{ removeBgError }}
                        </p>

                        <!-- Kontrol Mode, Toleransi, & Kuas Koreksi Manual -->
                        <div
                            v-if="removeBgEnabled && activeCutoutCanvas && !removeBgError"
                            class="pt-2 border-t border-indigo-200/70 space-y-2.5"
                        >
                            <!-- Baris Mode AI Koreksi / AI Fix -->
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="inline-flex p-0.5 rounded-lg bg-white border border-indigo-200">
                                    <button
                                        type="button"
                                        @click="switchBgMode('ompreng')"
                                        :class="[
                                            'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold transition cursor-pointer',
                                            bgMode === 'ompreng'
                                                ? 'bg-indigo-600 text-white shadow-2xs'
                                                : 'text-slate-600 hover:text-slate-900',
                                        ]"
                                    >
                                        <Square class="h-3 w-3" />
                                        <span>AI Koreksi</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="switchBgMode('free')"
                                        :class="[
                                            'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold transition cursor-pointer',
                                            bgMode === 'free'
                                                ? 'bg-indigo-600 text-white shadow-2xs'
                                                : 'text-slate-600 hover:text-slate-900',
                                        ]"
                                    >
                                        <ScanSearch class="h-3 w-3" />
                                        <span>AI Fix</span>
                                    </button>
                                </div>

                                <button
                                    v-if="bgMode === 'ompreng'"
                                    type="button"
                                    @click="redetectTrayBounds"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-indigo-200 bg-white hover:bg-indigo-50 text-indigo-700 text-[10.5px] font-bold cursor-pointer"
                                >
                                    <RotateCcw class="h-3 w-3" />
                                    <span>Deteksi Ulang Tepi</span>
                                </button>
                            </div>

                            <!-- Slider Toleransi AI & Pudar Tepian -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div class="flex items-center gap-2 bg-white/85 rounded-lg px-2.5 py-1.5 border border-indigo-100">
                                    <span class="text-[10.5px] font-bold text-slate-700 shrink-0">Toleransi AI:</span>
                                    <input
                                        v-model.number="aiTolerance"
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        class="flex-1 accent-indigo-600 cursor-pointer"
                                    />
                                    <button
                                        type="button"
                                        @click="aiTolerance = 45"
                                        class="text-[10px] font-mono font-bold text-indigo-800 hover:underline w-8 text-right cursor-pointer"
                                        title="Klik untuk reset toleransi bawaan (45%)"
                                    >
                                        {{ aiTolerance }}%
                                    </button>
                                </div>
                                <div class="flex items-center gap-2 bg-white/85 rounded-lg px-2.5 py-1.5 border border-indigo-100">
                                    <span class="text-[10.5px] font-bold text-slate-700 shrink-0">Pudar Tepian:</span>
                                    <input
                                        v-model.number="edgeFeatherPx"
                                        type="range"
                                        min="0"
                                        max="12"
                                        step="1"
                                        class="flex-1 accent-indigo-600 cursor-pointer"
                                    />
                                    <button
                                        type="button"
                                        @click="edgeFeatherPx = 2"
                                        class="text-[10px] font-mono font-bold text-indigo-800 hover:underline w-8 text-right cursor-pointer"
                                        title="Klik untuk reset pudar tepian bawaan (2px)"
                                    >
                                        {{ edgeFeatherPx }}px
                                    </button>
                                </div>
                            </div>

                            <!-- Slider Sudut & Miring (Khusus AI Koreksi) -->
                            <div
                                v-if="bgMode === 'ompreng'"
                                class="grid grid-cols-1 sm:grid-cols-2 gap-2.5"
                            >
                                <div class="flex items-center gap-2 bg-white/85 rounded-lg px-2.5 py-1.5 border border-indigo-100">
                                    <span class="text-[10.5px] font-bold text-slate-700 shrink-0">Sudut:</span>
                                    <input
                                        v-model.number="trayBounds.radius"
                                        type="range"
                                        min="0"
                                        max="0.14"
                                        step="0.005"
                                        class="flex-1 accent-indigo-600 cursor-pointer"
                                    />
                                    <span class="text-[10px] font-mono font-bold text-indigo-800 w-7 text-right">
                                        {{ Math.round((trayBounds.radius || 0) * 100) }}%
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 bg-white/85 rounded-lg px-2.5 py-1.5 border border-indigo-100">
                                    <span class="text-[10.5px] font-bold text-slate-700 shrink-0">Miring:</span>
                                    <input
                                        v-model.number="trayBounds.tiltDeg"
                                        type="range"
                                        min="-12"
                                        max="12"
                                        step="0.5"
                                        class="flex-1 accent-indigo-600 cursor-pointer"
                                    />
                                    <button
                                        type="button"
                                        @click="trayBounds.tiltDeg = 0"
                                        class="text-[10px] font-mono font-bold text-indigo-800 hover:underline w-9 text-right cursor-pointer"
                                        title="Klik untuk reset 0°"
                                    >
                                        {{ Number(trayBounds.tiltDeg || 0).toFixed(1) }}°
                                    </button>
                                </div>
                            </div>

                            <!-- Alat Koreksi Area Manual (Kuas Hapus, Kuas Pulihkan, Klik Area) -->
                            <div class="p-2 rounded-lg bg-white/90 border border-indigo-100 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <button
                                            type="button"
                                            @click="manualTool = 'pan'"
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10.5px] font-bold border transition cursor-pointer',
                                                manualTool === 'pan'
                                                    ? 'bg-slate-800 border-slate-800 text-white'
                                                    : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100',
                                            ]"
                                        >
                                            <Move class="h-3 w-3" />
                                            <span>Geser</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="manualTool = 'erase'"
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10.5px] font-bold border transition cursor-pointer',
                                                manualTool === 'erase'
                                                    ? 'bg-rose-600 border-rose-600 text-white shadow-2xs'
                                                    : 'bg-rose-50/70 border-rose-200 text-rose-700 hover:bg-rose-100',
                                            ]"
                                        >
                                            <Eraser class="h-3 w-3" />
                                            <span>Kuas Hapus</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="manualTool = 'restore'"
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10.5px] font-bold border transition cursor-pointer',
                                                manualTool === 'restore'
                                                    ? 'bg-emerald-600 border-emerald-600 text-white shadow-2xs'
                                                    : 'bg-emerald-50/70 border-emerald-200 text-emerald-700 hover:bg-emerald-100',
                                            ]"
                                        >
                                            <Paintbrush class="h-3 w-3" />
                                            <span>Kuas Pulihkan</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="manualTool = 'spot'"
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10.5px] font-bold border transition cursor-pointer',
                                                manualTool === 'spot'
                                                    ? 'bg-amber-500 border-amber-600 text-white shadow-2xs'
                                                    : 'bg-amber-50/70 border-amber-200 text-amber-800 hover:bg-amber-100',
                                            ]"
                                        >
                                            <MousePointerClick class="h-3 w-3" />
                                            <span>Klik Area</span>
                                        </button>
                                    </div>

                                    <div v-if="manualOps.length > 0" class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            @click="undoLastManualOp"
                                            class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-[10.5px] font-semibold cursor-pointer"
                                            title="Batalkan koreksi terakhir"
                                        >
                                            <Undo2 class="h-3 w-3" />
                                            <span>Undo ({{ manualOps.length }})</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="resetManualOps"
                                            class="px-2 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-[10.5px] font-semibold cursor-pointer"
                                            title="Reset semua koreksi kuas"
                                        >
                                            Reset Kuas
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-if="manualTool === 'erase' || manualTool === 'restore'"
                                    class="flex items-center gap-2 pt-1 border-t border-slate-100"
                                >
                                    <span class="text-[10.5px] font-bold text-slate-700 shrink-0">
                                        Ukuran Kuas:
                                    </span>
                                    <input
                                        v-model.number="brushSizePx"
                                        type="range"
                                        min="8"
                                        max="56"
                                        step="2"
                                        class="flex-1 cursor-pointer"
                                        :class="manualTool === 'erase' ? 'accent-rose-600' : 'accent-emerald-600'"
                                    />
                                    <span class="text-[10px] font-mono font-bold text-slate-700 w-10 text-right">
                                        {{ brushSizePx }}px
                                    </span>
                                </div>
                            </div>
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
                                aria-label="Perkecil zoom"
                                class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer"
                                title="Perkecil"
                            >
                                <ZoomOut class="h-3.5 w-3.5" />
                            </button>
                            <input
                                v-model.number="zoom"
                                type="range"
                                aria-label="Tingkat zoom gambar"
                                min="1"
                                max="3"
                                step="0.02"
                                class="flex-1 accent-blue-600 cursor-pointer"
                            />
                            <button
                                type="button"
                                @click="zoom = Math.min(3, Number((zoom + 0.15).toFixed(2)))"
                                aria-label="Perbesar zoom"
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
                    class="flex items-center justify-end gap-2 px-4 py-3 border-t border-slate-100 bg-white shrink-0"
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
                        :disabled="isSaving || isExporting || isRemovingBg || !loadedImg"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isSaving || isExporting" class="h-3.5 w-3.5 animate-spin" />
                        <Check v-else class="h-3.5 w-3.5" />
                        <span>
                            {{
                                isSaving
                                    ? "Menyimpan..."
                                    : removeBgEnabled && activeCutoutCanvas
                                      ? "Gunakan Foto (Tanpa BG)"
                                      : "Simpan Foto"
                            }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
