<script setup>
import { ref, computed, watch, onBeforeUnmount, nextTick } from "vue";
import { Camera, X, RefreshCw, Check, RotateCcw, Loader2, AlertCircle } from "lucide-vue-next";
import {
    computeRelativeDeviceRotation,
    getEffectiveOrientationLabel,
    getWitaTimemarkParts,
} from "@/Services/keamananPhotoTimestamp";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: "Foto Langsung dari Kamera",
    },
    zIndexClass: {
        type: String,
        default: "z-50",
    },
    teleport: {
        type: Boolean,
        default: true,
    },
    allowGalleryFallback: {
        type: Boolean,
        default: true,
    },
    defaultFacingMode: {
        type: String,
        default: "environment",
    },
    allowCameraSwitch: {
        type: Boolean,
        default: true,
    },
    instructionText: {
        type: String,
        default: "",
    },
    showTimemarkOverlay: {
        type: Boolean,
        default: false,
    },
    timemarkMeta: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits(["close", "capture", "fallback-file"]);

const dialogRef = ref(null);
const videoRef = ref(null);
const previewBoxRef = ref(null);
const streamRef = ref(null);
const facingMode = ref(props.defaultFacingMode === "user" ? "user" : "environment");
const capturedPreviewUrl = ref("");
const capturedFile = ref(null);
const isStarting = ref(false);
const errorMsg = ref("");
const isPermissionBlocked = ref(false);
const videoDims = ref({ w: 4, h: 3 });
const capturedDims = ref({ w: 4, h: 3 });
const screenAngle = ref(0);
const relativeRotationDeg = ref(0);
const lastSensor = ref({ beta: null, gamma: null });
const boxSize = ref({ w: 0, h: 0 });
const liveNow = ref(new Date());

let resizeObs = null;
let clockInterval = null;

function readScreenOrientationAngle() {
    if (typeof window === "undefined") return 0;
    if (window.screen?.orientation && typeof window.screen.orientation.angle === "number") {
        return window.screen.orientation.angle;
    }
    if (typeof window.orientation === "number") {
        return window.orientation;
    }
    return window.innerWidth > window.innerHeight ? 90 : 0;
}

function syncVideoDims() {
    const v = videoRef.value;
    if (v && v.videoWidth > 0 && v.videoHeight > 0) {
        videoDims.value = { w: v.videoWidth, h: v.videoHeight };
    }
}

function isMobileTouchDevice() {
    if (typeof window === "undefined") return false;
    return "ontouchstart" in window || (navigator?.maxTouchPoints || 0) > 0;
}

function handleDeviceOrientationEvent(e) {
    if (!e || e.beta === null || e.gamma === null) return;
    if (!isMobileTouchDevice()) {
        relativeRotationDeg.value = 0;
        return;
    }
    lastSensor.value = { beta: e.beta, gamma: e.gamma };
    relativeRotationDeg.value = computeRelativeDeviceRotation({
        beta: e.beta,
        gamma: e.gamma,
        screenAngle: screenAngle.value,
        prevRelativeDeg: relativeRotationDeg.value,
    });
}

function handleScreenOrientationChange() {
    screenAngle.value = readScreenOrientationAngle();
    syncVideoDims();
    if (!isMobileTouchDevice()) {
        relativeRotationDeg.value = 0;
        return;
    }
    relativeRotationDeg.value = computeRelativeDeviceRotation({
        beta: lastSensor.value.beta,
        gamma: lastSensor.value.gamma,
        screenAngle: screenAngle.value,
        prevRelativeDeg: relativeRotationDeg.value,
    });
}

function measurePreviewBox() {
    const el = previewBoxRef.value;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    if (rect.width > 0 && rect.height > 0) {
        boxSize.value = { w: rect.width, h: rect.height };
    }
}

function attachOrientationListeners() {
    if (typeof window === "undefined") return;
    screenAngle.value = readScreenOrientationAngle();
    relativeRotationDeg.value = 0;
    lastSensor.value = { beta: null, gamma: null };
    window.addEventListener("deviceorientation", handleDeviceOrientationEvent);
    window.addEventListener("orientationchange", handleScreenOrientationChange);
    if (window.screen?.orientation?.addEventListener) {
        window.screen.orientation.addEventListener("change", handleScreenOrientationChange);
    }
    if (clockInterval) clearInterval(clockInterval);
    liveNow.value = new Date();
    clockInterval = setInterval(() => {
        liveNow.value = new Date();
    }, 1000);
}

function detachOrientationListeners() {
    if (typeof window === "undefined") return;
    window.removeEventListener("deviceorientation", handleDeviceOrientationEvent);
    window.removeEventListener("orientationchange", handleScreenOrientationChange);
    if (window.screen?.orientation?.removeEventListener) {
        window.screen.orientation.removeEventListener("change", handleScreenOrientationChange);
    }
    if (clockInterval) {
        clearInterval(clockInterval);
        clockInterval = null;
    }
}

const activeFrameDims = computed(() =>
    capturedPreviewUrl.value ? capturedDims.value : videoDims.value,
);

const previewBoxStyle = computed(() => {
    const w = Math.max(1, activeFrameDims.value.w || 4);
    const h = Math.max(1, activeFrameDims.value.h || 3);
    const isPortrait = h > w;
    return {
        aspectRatio: `${w} / ${h}`,
        width: isPortrait ? "auto" : "100%",
        height: isPortrait ? "min(58vh, 460px)" : "auto",
        maxWidth: "100%",
        maxHeight: "58vh",
    };
});

const orientationLabel = computed(() =>
    getEffectiveOrientationLabel(
        capturedPreviewUrl.value ? 0 : relativeRotationDeg.value,
        activeFrameDims.value.w,
        activeFrameDims.value.h,
    ),
);

const liveTimemarkData = computed(() => {
    const tm = getWitaTimemarkParts(liveNow.value);
    const meta = props.timemarkMeta || {};
    const hasCoord =
        meta.latitude !== null &&
        meta.latitude !== undefined &&
        meta.latitude !== "" &&
        meta.longitude !== null &&
        meta.longitude !== undefined &&
        meta.longitude !== "";
    return {
        hm: tm.hm,
        dateSlash: tm.dateSlash,
        dayName: tm.dayName,
        sppgName: String(meta.sppgName || "").trim(),
        address: String(meta.address || meta.lokasi || "").trim(),
        coordText: hasCoord
            ? `Koordinat: ${Number(meta.latitude).toFixed(6)}, ${Number(meta.longitude).toFixed(6)}`
            : "Koordinat GPS menunggu lokasi...",
        logoUrl: meta.logoUrl || "",
    };
});

const liveTimemarkOverlayStyle = computed(() => {
    const w = Math.max(200, boxSize.value.w || 320);
    const h = Math.max(200, boxSize.value.h || 240);
    const rel = relativeRotationDeg.value;
    if (rel === 90) {
        return {
            top: "0px",
            left: "0px",
            width: `${h}px`,
            transformOrigin: "0 0",
            transform: "rotate(90deg) translateY(-100%)",
        };
    }
    if (rel === 180) {
        return {
            top: "0px",
            left: "0px",
            width: `${w}px`,
            transformOrigin: "0 0",
            transform: "rotate(180deg) translate(-100%, -100%)",
        };
    }
    if (rel === 270) {
        return {
            top: "0px",
            left: "0px",
            width: `${h}px`,
            transformOrigin: "0 0",
            transform: `translate(${w}px, 0px) rotate(-90deg) translate(-100%, -100%)`,
        };
    }
    return {
        bottom: "0px",
        left: "0px",
        width: "100%",
    };
});

const liveTimemarkScaleStyle = computed(() => {
    const minSide = Math.min(boxSize.value.w || 320, boxSize.value.h || 240);
    const factor = Math.max(0.62, Math.min(1, minSide / 380));
    return {
        fontSize: `${Math.round(11 * factor)}px`,
    };
});

function stopStream() {
    if (streamRef.value) {
        streamRef.value.getTracks().forEach((t) => t.stop());
        streamRef.value = null;
    }
    if (videoRef.value) {
        videoRef.value.srcObject = null;
    }
}

async function startCamera() {
    stopStream();
    errorMsg.value = "";
    isPermissionBlocked.value = false;
    capturedPreviewUrl.value = "";
    capturedFile.value = null;

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        errorMsg.value = props.allowGalleryFallback
            ? "Peramban tidak mendukung akses kamera langsung. Gunakan kamera/galeri perangkat."
            : "Peramban/perangkat tidak mendukung akses kamera langsung. Laporan keamanan wajib mengambil foto langsung dari kamera (tidak bisa dari galeri).";
        return;
    }

    isStarting.value = true;
    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: facingMode.value },
                width: { ideal: 1280 },
                height: { ideal: 960 },
            },
            audio: false,
        });
        streamRef.value = stream;
        if (videoRef.value) {
            videoRef.value.srcObject = stream;
            await videoRef.value.play().catch(() => {});
        }
    } catch (err) {
        const name = String(err?.name || "");
        isPermissionBlocked.value =
            name === "NotAllowedError" ||
            name === "PermissionDeniedError" ||
            name === "SecurityError";
        errorMsg.value = props.allowGalleryFallback
            ? "Kamera tidak dapat diakses. Pastikan izin kamera aktif atau gunakan tombol Ambil via Sistem."
            : isPermissionBlocked.value
              ? "Izin kamera ditolak/diblokir oleh browser. Ketuk ikon pengaturan/gembok di bilah alamat browser, ubah izin Kamera ke Izinkan, lalu coba lagi."
              : "Kamera tidak dapat diakses. Fitur ini mewajibkan foto langsung dari kamera (tidak diperbolehkan dari galeri). Izinkan akses kamera lalu coba lagi.";
    } finally {
        isStarting.value = false;
    }
}

function handleModalVisibilityRecheck() {
    if (!props.show || !errorMsg.value) return;
    if (typeof document !== "undefined" && document.visibilityState === "hidden") return;
    startCamera();
}

function toggleFacing() {
    if (!props.allowCameraSwitch) return;
    facingMode.value = facingMode.value === "environment" ? "user" : "environment";
    startCamera();
}

function snapPhoto() {
    const video = videoRef.value;
    if (!video || !video.videoWidth || !video.videoHeight) return;

    const vw = video.videoWidth;
    const vh = video.videoHeight;
    const rel = relativeRotationDeg.value;
    const swapAxes = rel === 90 || rel === 270;
    const outW = swapAxes ? vh : vw;
    const outH = swapAxes ? vw : vh;

    const canvas = document.createElement("canvas");
    canvas.width = outW;
    canvas.height = outH;
    const ctx = canvas.getContext("2d");

    ctx.save();
    ctx.translate(outW / 2, outH / 2);
    if (rel !== 0) {
        ctx.rotate((-rel * Math.PI) / 180);
    }
    if (facingMode.value === "user") {
        ctx.scale(-1, 1);
    }
    ctx.drawImage(video, -vw / 2, -vh / 2, vw, vh);
    ctx.restore();

    capturedDims.value = { w: outW, h: outH };

    canvas.toBlob(
        (blob) => {
            if (!blob) return;
            const file = new File([blob], `kamera_${Date.now()}.jpg`, { type: "image/jpeg" });
            capturedFile.value = file;
            if (capturedPreviewUrl.value) URL.revokeObjectURL(capturedPreviewUrl.value);
            capturedPreviewUrl.value = URL.createObjectURL(blob);
            stopStream();
        },
        "image/jpeg",
        0.92,
    );
}

function retakePhoto() {
    if (capturedPreviewUrl.value) {
        URL.revokeObjectURL(capturedPreviewUrl.value);
        capturedPreviewUrl.value = "";
    }
    capturedFile.value = null;
    startCamera();
}

function useCapturedPhoto() {
    if (!capturedFile.value) return;
    const f = capturedFile.value;
    capturedFile.value = null;
    if (capturedPreviewUrl.value) {
        URL.revokeObjectURL(capturedPreviewUrl.value);
        capturedPreviewUrl.value = "";
    }
    emit("capture", f);
    emit("close");
}

function handleClose() {
    stopStream();
    if (capturedPreviewUrl.value) {
        URL.revokeObjectURL(capturedPreviewUrl.value);
        capturedPreviewUrl.value = "";
    }
    capturedFile.value = null;
    emit("close");
}

watch(
    () => props.show,
    async (open) => {
        if (open) {
            await nextTick();
            if (dialogRef.value && !dialogRef.value.open) {
                dialogRef.value.showModal();
            }
            facingMode.value = props.defaultFacingMode === "user" ? "user" : "environment";
            videoDims.value = { w: 4, h: 3 };
            attachOrientationListeners();
            window.addEventListener("focus", handleModalVisibilityRecheck);
            document.addEventListener("visibilitychange", handleModalVisibilityRecheck);
            startCamera();
        } else {
            if (dialogRef.value && dialogRef.value.open) {
                dialogRef.value.close();
            }
            detachOrientationListeners();
            window.removeEventListener("focus", handleModalVisibilityRecheck);
            document.removeEventListener("visibilitychange", handleModalVisibilityRecheck);
            stopStream();
        }
    },
);

watch(
    previewBoxRef,
    (el) => {
        if (resizeObs) {
            resizeObs.disconnect();
            resizeObs = null;
        }
        if (el && typeof ResizeObserver !== "undefined") {
            measurePreviewBox();
            resizeObs = new ResizeObserver(() => measurePreviewBox());
            resizeObs.observe(el);
        }
    },
    { flush: "post" },
);

onBeforeUnmount(() => {
    detachOrientationListeners();
    if (typeof window !== "undefined") {
        window.removeEventListener("focus", handleModalVisibilityRecheck);
    }
    if (typeof document !== "undefined") {
        document.removeEventListener("visibilitychange", handleModalVisibilityRecheck);
    }
    if (resizeObs) {
        resizeObs.disconnect();
        resizeObs = null;
    }
    stopStream();
    if (capturedPreviewUrl.value) URL.revokeObjectURL(capturedPreviewUrl.value);
});
</script>

<template>
    <Teleport to="body">
        <dialog
            ref="dialogRef"
            role="dialog"
            aria-modal="true"
            @cancel.prevent="handleClose"
            @keydown.esc="handleClose"
            :class="[
                'm-0 min-h-full min-w-full overflow-y-auto bg-transparent backdrop:bg-transparent p-0 border-none outline-none focus:outline-none',
                zIndexClass,
            ]"
            style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
        >
            <div
                v-if="show"
                class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/75"
            >
                <button type="button" aria-label="Tutup kamera" tabindex="-1" class="fixed inset-0 cursor-default" @click="handleClose"></button>
                <div class="relative z-10 w-full max-w-lg rounded-2xl bg-slate-900 border border-white/15 shadow-lg overflow-hidden text-white outline-none">
                <div class="flex items-center justify-between px-4 py-3 border-b border-white/10">
                    <div class="flex items-center gap-2 min-w-0">
                        <Camera class="h-4 w-4 text-emerald-400 shrink-0" />
                        <h3 class="text-sm font-bold truncate">{{ title }}</h3>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span
                            v-if="showTimemarkOverlay && !errorMsg && !isStarting"
                            class="px-2 py-0.5 rounded-md bg-white/10 border border-white/15 text-[10px] font-semibold text-amber-300"
                        >
                            {{ orientationLabel }}
                        </span>
                        <button
                            type="button"
                            @click="handleClose"
                            aria-label="Tutup kamera"
                            class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <div class="p-4 space-y-3">
                    <div
                        v-if="instructionText && !errorMsg && !capturedPreviewUrl"
                        class="px-3 py-2 rounded-xl bg-amber-500/15 border border-amber-400/30 text-[11px] font-semibold text-amber-200 text-center"
                    >
                        {{ instructionText }}
                    </div>
                    <div class="w-full flex justify-center">
                        <div
                            ref="previewBoxRef"
                            :style="previewBoxStyle"
                            class="relative rounded-xl overflow-hidden bg-black border border-white/10 flex items-center justify-center"
                        >
                            <div v-if="isStarting" class="flex flex-col items-center gap-2 text-slate-300 text-xs">
                                <Loader2 class="h-6 w-6 animate-spin text-emerald-400" />
                                <span>Membuka kamera...</span>
                            </div>
                            <div v-else-if="errorMsg" class="p-5 text-center space-y-2.5">
                                <AlertCircle class="h-7 w-7 text-amber-400 mx-auto" />
                                <p class="text-xs text-slate-300 leading-relaxed">{{ errorMsg }}</p>
                                <button
                                    v-if="allowGalleryFallback"
                                    type="button"
                                    @click="$emit('fallback-file'); handleClose()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-xs font-bold cursor-pointer"
                                >
                                    <Camera class="h-3.5 w-3.5" />
                                    <span>Buka Kamera / Pilih Berkas Sistem</span>
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    @click="startCamera"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-bold cursor-pointer"
                                >
                                    <RefreshCw class="h-3.5 w-3.5" />
                                    <span>Coba Buka Kamera Lagi</span>
                                </button>
                            </div>
                            <img
                                v-else-if="capturedPreviewUrl"
                                :src="capturedPreviewUrl"
                                width="480"
                                height="360"
                                class="w-full h-full object-contain"
                                alt="Hasil Foto"
                            />
                            <video
                                v-show="!errorMsg && !capturedPreviewUrl && !isStarting"
                                ref="videoRef"
                                autoplay
                                playsinline
                                muted
                                @loadedmetadata="syncVideoDims(); measurePreviewBox()"
                                @resize="syncVideoDims(); measurePreviewBox()"
                                :class="[
                                    'w-full h-full object-cover',
                                    facingMode === 'user' ? '-scale-x-100' : '',
                                ]"
                            />

                            <!-- Pratinjau Langsung Timemark yang Ikut Berputar Mengikuti Orientasi Perangkat -->
                            <div
                                v-if="showTimemarkOverlay && !errorMsg && !capturedPreviewUrl && !isStarting"
                                :style="liveTimemarkOverlayStyle"
                                class="pointer-events-none select-none absolute z-10 bg-gradient-to-t from-black/65 via-black/30 to-transparent px-3 pb-2.5 pt-5 text-white"
                            >
                                <div :style="liveTimemarkScaleStyle" class="space-y-1 drop-shadow-[0_1px_2px_rgba(0,0,0,0.85)]">
                                    <div v-if="liveTimemarkData.logoUrl" class="h-8 w-8 rounded-full bg-white p-0.5 shadow-md overflow-hidden mb-1">
                                        <img
                                            :src="liveTimemarkData.logoUrl"
                                            alt="Logo BGN"
                                            width="32"
                                            height="32"
                                            class="h-full w-full object-contain rounded-full"
                                        />
                                    </div>
                                    <div class="flex items-stretch gap-2">
                                        <span
                                            style="font-family: 'Roboto Condensed', sans-serif"
                                            class="text-[2.1em] font-medium leading-none tracking-tight text-white"
                                        >
                                            {{ liveTimemarkData.hm }}
                                        </span>
                                        <span class="w-[2.5px] bg-[#FACC15] rounded-full shrink-0 my-0.5"></span>
                                        <div
                                            style="font-family: 'Roboto', sans-serif"
                                            class="flex flex-col justify-center leading-tight text-[0.88em] font-medium"
                                        >
                                            <span>{{ liveTimemarkData.dateSlash }}</span>
                                            <span>{{ liveTimemarkData.dayName }}</span>
                                        </div>
                                    </div>
                                    <div style="font-family: 'Roboto', sans-serif" class="leading-snug space-y-0.5 text-[0.82em] max-w-[92%]">
                                        <div v-if="liveTimemarkData.sppgName" class="font-bold truncate">
                                            {{ liveTimemarkData.sppgName }}
                                        </div>
                                        <div v-if="liveTimemarkData.address" class="line-clamp-2 opacity-95">
                                            {{ liveTimemarkData.address }}
                                        </div>
                                        <div class="text-[0.88em] text-slate-200 font-medium truncate">
                                            {{ liveTimemarkData.coordText }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="!errorMsg && !capturedPreviewUrl"
                        :class="[
                            'flex items-center gap-2',
                            allowCameraSwitch ? 'justify-between' : 'justify-center',
                        ]"
                    >
                        <button
                            v-if="allowCameraSwitch"
                            type="button"
                            @click="toggleFacing"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-xs font-semibold cursor-pointer"
                        >
                            <RefreshCw class="h-3.5 w-3.5" />
                            <span>Ganti Kamera</span>
                        </button>
                        <button
                            type="button"
                            @click="snapPhoto"
                            :disabled="isStarting"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-bold shadow-md cursor-pointer disabled:opacity-50"
                        >
                            <Camera class="h-4 w-4" />
                            <span>Ambil Foto</span>
                        </button>
                    </div>

                    <div v-else-if="capturedPreviewUrl" class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="retakePhoto"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-xs font-semibold cursor-pointer"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                            <span>Foto Ulang</span>
                        </button>
                        <button
                            type="button"
                            @click="useCapturedPhoto"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-bold cursor-pointer"
                        >
                            <Check class="h-3.5 w-3.5" />
                            <span>Gunakan Foto Ini</span>
                        </button>
                    </div>
                </div>
            </div>
            </div>
        </dialog>
    </Teleport>
</template>
