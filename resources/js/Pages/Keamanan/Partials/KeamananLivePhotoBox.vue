<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { Camera, CheckCircle2, AlertCircle, Loader2, RefreshCw } from "lucide-vue-next";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import {
    ASSET_MAX_IMAGE_BYTES,
    compressImageToMaxBytes,
    formatBytesReadable,
} from "@/Services/fileCompressionHelper";
import {
    requestDeviceOrientationPermissionIfNeeded,
    resolveTimemarkLocationMeta,
    stampKeamananPhotoTimestamp,
} from "@/Services/keamananPhotoTimestamp";

const props = defineProps({
    modelValue: {
        type: Object,
        default: null,
    },
    existingUrl: {
        type: String,
        default: "",
    },
    label: {
        type: String,
        default: "Dokumentasi Foto Langsung (Kamera)",
    },
    stampCategory: {
        type: String,
        default: "",
    },
    sppgName: {
        type: String,
        default: "",
    },
    sppgAddress: {
        type: String,
        default: "",
    },
    publicToken: {
        type: String,
        default: "",
    },
    logoUrl: {
        type: String,
        default: "/images/logo/BGN_LOGO_MAIN.png",
    },
    lokasi: {
        type: String,
        default: "",
    },
    latitude: {
        type: [Number, String],
        default: null,
    },
    longitude: {
        type: [Number, String],
        default: null,
    },
    required: {
        type: Boolean,
        default: true,
    },
    error: {
        type: String,
        default: "",
    },
    zIndexClass: {
        type: String,
        default: "z-[100000]",
    },
});

const emit = defineEmits(["update:modelValue"]);

const isCameraOpen = ref(false);
const isProcessing = ref(false);
const localError = ref("");
const localPreviewUrl = ref("");
const lastStampText = ref("");
const liveGeoMeta = ref({
    address: "",
    latitude: null,
    longitude: null,
});

const timemarkMeta = computed(() => ({
    sppgName: props.sppgName,
    address: liveGeoMeta.value.address || props.sppgAddress || props.lokasi,
    lokasi: props.lokasi,
    latitude: liveGeoMeta.value.latitude ?? props.latitude,
    longitude: liveGeoMeta.value.longitude ?? props.longitude,
    logoUrl: props.logoUrl || "/images/logo/BGN_LOGO_MAIN.png",
}));

function openCameraModal() {
    requestDeviceOrientationPermissionIfNeeded().catch(() => {});
    isCameraOpen.value = true;
    resolveTimemarkLocationMeta({
        latitude: props.latitude,
        longitude: props.longitude,
        reverseGeocodeUrl: resolveReverseGeocodeEndpoint(),
        fallbackLokasi: props.lokasi,
        fallbackAddress: props.sppgAddress,
    })
        .then((geo) => {
            if (geo) {
                liveGeoMeta.value = {
                    address: geo.address || "",
                    latitude: geo.latitude ?? null,
                    longitude: geo.longitude ?? null,
                };
            }
        })
        .catch(() => {});
}

function revokeLocalPreview() {
    if (localPreviewUrl.value && localPreviewUrl.value.startsWith("blob:")) {
        URL.revokeObjectURL(localPreviewUrl.value);
    }
    localPreviewUrl.value = "";
}

watch(
    () => props.modelValue,
    (file) => {
        if (!file) {
            revokeLocalPreview();
            localError.value = "";
        } else if (file instanceof File || file instanceof Blob) {
            revokeLocalPreview();
            localPreviewUrl.value = URL.createObjectURL(file);
        }
    },
    { immediate: true },
);

const activePreviewUrl = computed(() => localPreviewUrl.value || props.existingUrl || "");

const sizeLabel = computed(() => {
    const f = props.modelValue;
    if (!f || !f.size) return "";
    return formatBytesReadable(f.size);
});

function resolveReverseGeocodeEndpoint() {
    try {
        if (typeof route === "function") {
            if (props.publicToken) {
                return route("keamanan.public-reverse-geocode", { token: props.publicToken });
            }
            return route("keamanan.reverse-geocode");
        }
    } catch {
        // fallback URL manual
    }
    return props.publicToken
        ? `/lapor-keamanan/${encodeURIComponent(props.publicToken)}/reverse-geocode`
        : "/keamanan/reverse-geocode";
}

async function handleCameraCaptured(rawFile) {
    if (!rawFile) return;
    localError.value = "";
    isProcessing.value = true;

    try {
        const geoMeta = await resolveTimemarkLocationMeta({
            latitude: props.latitude,
            longitude: props.longitude,
            reverseGeocodeUrl: resolveReverseGeocodeEndpoint(),
            fallbackLokasi: props.lokasi,
            fallbackAddress: props.sppgAddress,
        });

        const { file: stampedFile, stampText } = await stampKeamananPhotoTimestamp(rawFile, {
            categoryLabel: props.stampCategory || props.label,
            sppgName: props.sppgName,
            address: geoMeta.address,
            lokasi: props.lokasi,
            latitude: geoMeta.latitude,
            longitude: geoMeta.longitude,
            logoUrl: props.logoUrl || "/images/logo/BGN_LOGO_MAIN.png",
            capturedAt: new Date(),
        });

        const res = await compressImageToMaxBytes(stampedFile, ASSET_MAX_IMAGE_BYTES);
        let finalFile = res?.file instanceof File
            ? res.file
            : new File([res?.file || res], `keamanan_${Date.now()}.jpg`, {
                  type: "image/jpeg",
              });

        if (finalFile.size > ASSET_MAX_IMAGE_BYTES) {
            localError.value =
                "Ukuran foto hasil kompresi masih melebihi batas maksimal 100 KB. Silakan ambil foto ulang.";
            return;
        }

        lastStampText.value = stampText;
        emit("update:modelValue", finalFile);
    } catch (e) {
        localError.value =
            e?.message || "Gagal memproses foto dari kamera. Silakan foto ulang.";
    } finally {
        isProcessing.value = false;
    }
}

onBeforeUnmount(() => {
    revokeLocalPreview();
});
</script>

<template>
    <div
        :class="[
            'p-3.5 rounded-2xl border transition-colors space-y-2.5',
            error || localError
                ? 'bg-rose-50/70 border-rose-300'
                : 'bg-slate-50 border-slate-200',
        ]"
    >
        <div class="flex items-center justify-between gap-2 flex-wrap">
            <label class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                <Camera class="h-4 w-4 text-emerald-600 shrink-0" />
                <span>{{ label }}</span>
                <span v-if="required" class="text-rose-600">*</span>
            </label>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                Wajib Kamera Langsung • Maks. 100 KB
            </span>
        </div>

        <p class="text-[11px] text-slate-500 leading-relaxed">
            Foto hanya dapat diambil langsung menggunakan kamera saat pelaporan (tidak dapat mengambil dari galeri). Otomatis diberi timestamp &amp; dikompres ke ≤ 100 KB.
        </p>

        <!-- Pratinjau Foto -->
        <div
            v-if="activePreviewUrl"
            class="relative rounded-xl overflow-hidden border border-slate-200 bg-slate-900/5"
        >
            <img
                :src="activePreviewUrl"
                alt="Dokumentasi Foto Keamanan"
                class="w-full max-h-56 object-contain bg-slate-950/90"
            />
            <div class="flex items-center justify-between gap-2 px-3 py-2 bg-white border-t border-slate-200 text-[11px] flex-wrap">
                <span class="inline-flex items-center gap-1 font-bold text-emerald-700">
                    <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                    <span v-if="modelValue">
                        Foto + Timestamp ({{ sizeLabel }}){{ lastStampText ? ` • ${lastStampText}` : "" }}
                    </span>
                    <span v-else>Foto Tersimpan Sebelumnya</span>
                </span>
                <button
                    type="button"
                    @click="openCameraModal"
                    :disabled="isProcessing"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[10.5px] cursor-pointer disabled:opacity-50"
                >
                    <RefreshCw class="h-3 w-3" />
                    <span>Foto Ulang</span>
                </button>
            </div>
        </div>

        <!-- Tombol Buka Kamera Jika Belum Ada Foto -->
        <button
            v-else
            type="button"
            @click="openCameraModal"
            :disabled="isProcessing"
            class="w-full py-3 px-4 rounded-xl border-2 border-dashed border-emerald-400 bg-emerald-50/70 hover:bg-emerald-100/70 text-emerald-900 font-extrabold text-xs flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
        >
            <Loader2 v-if="isProcessing" class="h-4 w-4 animate-spin text-emerald-700" />
            <Camera v-else class="h-4 w-4 text-emerald-700" />
            <span>{{ isProcessing ? "Mengambil Alamat GPS & Timestamp (≤ 100 KB)..." : "Ambil Foto Langsung dari Kamera" }}</span>
        </button>

        <p v-if="localError || error" class="text-[11px] font-bold text-rose-600 flex items-center gap-1">
            <AlertCircle class="h-3.5 w-3.5 shrink-0" />
            <span>{{ localError || error }}</span>
        </p>

        <CameraCaptureModal
            :show="isCameraOpen"
            :title="label"
            :z-index-class="zIndexClass"
            :allow-gallery-fallback="false"
            default-facing-mode="user"
            :show-timemark-overlay="true"
            :timemark-meta="timemarkMeta"
            @close="isCameraOpen = false"
            @capture="handleCameraCaptured"
        />
    </div>
</template>
