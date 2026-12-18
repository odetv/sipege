<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { Camera, CheckCircle2, AlertCircle, Loader2, RefreshCw, Eye, X, Check } from "lucide-vue-next";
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
    cameraTitle: {
        type: String,
        default: "Dokumentasi Kegiatan",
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
const isExampleOpen = ref(false);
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
            maxBytes: ASSET_MAX_IMAGE_BYTES,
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
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                    Wajib Selfie Keadaan Sekitar
                </span>
                <button
                    type="button"
                    @click="isExampleOpen = true"
                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 hover:bg-sky-200 text-sky-800 border border-sky-300 transition-colors cursor-pointer"
                >
                    <Eye class="h-3 w-3 shrink-0" />
                    <span>Contoh</span>
                </button>
            </div>
        </div>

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
            <span>{{ isProcessing ? "Mengambil Alamat GPS & Timestamp (≤ 100 KB)..." : "Ambil Foto" }}</span>
        </button>

        <p v-if="localError || error" class="text-[11px] font-bold text-rose-600 flex items-center gap-1">
            <AlertCircle class="h-3.5 w-3.5 shrink-0" />
            <span>{{ localError || error }}</span>
        </p>

        <CameraCaptureModal
            :show="isCameraOpen"
            :title="cameraTitle || 'Dokumentasi Kegiatan'"
            :z-index-class="zIndexClass"
            :allow-gallery-fallback="false"
            :allow-camera-switch="false"
            default-facing-mode="user"
            :show-timemark-overlay="true"
            :timemark-meta="timemarkMeta"
            @close="isCameraOpen = false"
            @capture="handleCameraCaptured"
        />

        <!-- Modal Contoh Foto Selfie Keadaan Sekitar -->
        <Teleport to="body">
            <div
                v-if="isExampleOpen"
                :class="[
                    'fixed inset-0 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs',
                    zIndexClass,
                ]"
                @click.self="isExampleOpen = false"
            >
                <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                    <div class="flex items-center justify-between gap-2 px-5 py-3.5 border-b border-slate-100 bg-slate-50/70">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="h-8 w-8 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0">
                                <Eye class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-black text-slate-900 truncate">
                                    Contoh Foto Selfie Keadaan Sekitar
                                </h3>
                                <p class="text-[11px] text-slate-500 truncate">
                                    Panduan pengambilan dokumentasi yang benar
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="isExampleOpen = false"
                            class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 space-y-3.5">
                        <div class="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-100">
                            <img
                                src="/images/keamanan/contoh-selfie-keamanan.jpg"
                                alt="Contoh Foto Selfie Petugas Keamanan Memperlihatkan Kondisi Sekitar"
                                class="w-full aspect-[4/3] object-cover"
                            />
                            <span class="absolute top-2.5 left-2.5 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-600/95 text-white text-[10px] font-bold shadow-md">
                                <Check class="h-3 w-3" />
                                <span>Contoh Benar</span>
                            </span>
                        </div>

                        <div class="rounded-2xl bg-sky-50/80 border border-sky-200/80 p-3.5 space-y-1.5 text-xs text-slate-700">
                            <p class="font-extrabold text-sky-950">Pastikan hal berikut saat memfoto:</p>
                            <ul class="list-disc pl-4 space-y-1 text-[11.5px] leading-relaxed">
                                <li>Gunakan kamera depan sehingga wajah petugas terlihat jelas.</li>
                                <li>Ambil dari jarak lengan agar <strong>keadaan sekitar</strong> (pos jaga, gerbang, atau area yang dicek) tetap terlihat luas di latar belakang.</li>
                                <li>Pastikan pencahayaan cukup agar foto dan timemark terbaca jernih.</li>
                            </ul>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-0.5">
                            <button
                                type="button"
                                @click="isExampleOpen = false"
                                class="w-full sm:w-auto px-5 py-2.5 rounded-2xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black shadow-sm transition-colors cursor-pointer"
                            >
                                Mengerti
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
