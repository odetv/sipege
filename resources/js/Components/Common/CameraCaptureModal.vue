<script setup>
import { ref, watch, onBeforeUnmount } from "vue";
import { Camera, X, RefreshCw, Check, RotateCcw, Loader2, AlertCircle } from "lucide-vue-next";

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
});

const emit = defineEmits(["close", "capture", "fallback-file"]);

const videoRef = ref(null);
const streamRef = ref(null);
const facingMode = ref("environment");
const capturedPreviewUrl = ref("");
const capturedFile = ref(null);
const isStarting = ref(false);
const errorMsg = ref("");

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
    capturedPreviewUrl.value = "";
    capturedFile.value = null;

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        errorMsg.value = "Peramban tidak mendukung akses kamera langsung. Gunakan kamera/galeri perangkat.";
        return;
    }

    isStarting.value = true;
    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: facingMode.value } },
            audio: false,
        });
        streamRef.value = stream;
        if (videoRef.value) {
            videoRef.value.srcObject = stream;
            await videoRef.value.play().catch(() => {});
        }
    } catch (err) {
        errorMsg.value = "Kamera tidak dapat diakses. Pastikan izin kamera aktif atau gunakan tombol Ambil via Sistem.";
    } finally {
        isStarting.value = false;
    }
}

function toggleFacing() {
    facingMode.value = facingMode.value === "environment" ? "user" : "environment";
    startCamera();
}

function snapPhoto() {
    const video = videoRef.value;
    if (!video || !video.videoWidth) return;

    const canvas = document.createElement("canvas");
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const ctx = canvas.getContext("2d");
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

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
    (open) => {
        if (open) {
            startCamera();
        } else {
            stopStream();
        }
    },
);

onBeforeUnmount(() => {
    stopStream();
    if (capturedPreviewUrl.value) URL.revokeObjectURL(capturedPreviewUrl.value);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            :class="[
                'fixed inset-0 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs',
                zIndexClass,
            ]"
            @click.self="handleClose"
        >
            <div class="w-full max-w-lg rounded-2xl bg-slate-900 border border-white/15 shadow-2xl overflow-hidden text-white">
                <div class="flex items-center justify-between px-4 py-3 border-b border-white/10">
                    <div class="flex items-center gap-2">
                        <Camera class="h-4 w-4 text-emerald-400" />
                        <h3 class="text-sm font-bold">{{ title }}</h3>
                    </div>
                    <button
                        type="button"
                        @click="handleClose"
                        class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="p-4 space-y-3">
                    <div class="relative aspect-[4/3] w-full rounded-xl overflow-hidden bg-black border border-white/10 flex items-center justify-center">
                        <div v-if="isStarting" class="flex flex-col items-center gap-2 text-slate-300 text-xs">
                            <Loader2 class="h-6 w-6 animate-spin text-emerald-400" />
                            <span>Membuka kamera...</span>
                        </div>
                        <div v-else-if="errorMsg" class="p-5 text-center space-y-2.5">
                            <AlertCircle class="h-7 w-7 text-amber-400 mx-auto" />
                            <p class="text-xs text-slate-300 leading-relaxed">{{ errorMsg }}</p>
                            <button
                                type="button"
                                @click="$emit('fallback-file'); handleClose()"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-xs font-bold cursor-pointer"
                            >
                                <Camera class="h-3.5 w-3.5" />
                                <span>Buka Kamera / Pilih Berkas Sistem</span>
                            </button>
                        </div>
                        <img
                            v-else-if="capturedPreviewUrl"
                            :src="capturedPreviewUrl"
                            class="w-full h-full object-contain"
                            alt="Hasil Foto"
                        />
                        <video
                            v-show="!errorMsg && !capturedPreviewUrl && !isStarting"
                            ref="videoRef"
                            autoplay
                            playsinline
                            muted
                            class="w-full h-full object-cover"
                        />
                    </div>

                    <div v-if="!errorMsg && !capturedPreviewUrl" class="flex items-center justify-between gap-2">
                        <button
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
                            class="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-bold shadow-md cursor-pointer disabled:opacity-50"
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
    </Teleport>
</template>
