<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { Camera, CheckCircle2, AlertCircle, Loader2, RefreshCw, Eye, X, Check, Image as ImageIcon } from "lucide-vue-next";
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
    allowGallery: {
        type: Boolean,
        default: false,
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
const processingMessage = ref("Mengambil Alamat GPS & Timestamp (≤ 100 KB)...");
const localError = ref("");
const localPreviewUrl = ref("");
const lastStampText = ref("");
const photoSource = ref("camera"); // 'camera' | 'gallery'
const galleryInputRef = ref(null);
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
    processingMessage.value = "Mengambil Alamat GPS & Timestamp (≤ 100 KB)...";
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
        photoSource.value = "camera";
        emit("update:modelValue", finalFile);
    } catch (e) {
        localError.value =
            e?.message || "Gagal memproses foto dari kamera. Silakan foto ulang.";
    } finally {
        isProcessing.value = false;
    }
}

function openGalleryPicker() {
    if (isProcessing.value || !props.allowGallery) return;
    localError.value = "";
    galleryInputRef.value?.click();
}

async function normalizeImageToJpegIfNeeded(file) {
    const allowedTypes = ["image/jpeg", "image/jpg", "image/png", "image/webp"];
    if (allowedTypes.includes(String(file.type || "").toLowerCase()) && file.size <= ASSET_MAX_IMAGE_BYTES) {
        return file;
    }
    const res = await compressImageToMaxBytes(file, ASSET_MAX_IMAGE_BYTES);
    const out = res?.file instanceof File
        ? res.file
        : new File([res?.file || res], `klarifikasi_${Date.now()}.jpg`, {
              type: "image/jpeg",
              lastModified: Date.now(),
          });
    if (!allowedTypes.includes(String(out.type || "").toLowerCase())) {
        const bitmapUrl = URL.createObjectURL(out);
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = bitmapUrl;
            });
            const canvas = document.createElement("canvas");
            const maxDim = 1024;
            const scale = Math.min(1, maxDim / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
            canvas.width = Math.max(1, Math.round((img.naturalWidth || 800) * scale));
            canvas.height = Math.max(1, Math.round((img.naturalHeight || 600) * scale));
            canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((r) => canvas.toBlob(r, "image/jpeg", 0.85));
            const converted = new File([blob], `klarifikasi_${Date.now()}.jpg`, {
                type: "image/jpeg",
                lastModified: Date.now(),
            });
            const compressed = await compressImageToMaxBytes(converted, ASSET_MAX_IMAGE_BYTES);
            return compressed?.file instanceof File ? compressed.file : converted;
        } finally {
            URL.revokeObjectURL(bitmapUrl);
        }
    }
    return out;
}

async function handleGalleryFileChange(event) {
    const rawFile = event?.target?.files?.[0];
    if (event?.target) {
        event.target.value = "";
    }
    if (!rawFile) return;

    if (!String(rawFile.type || "").startsWith("image/") && !/\.(jpe?g|png|webp|heic|heif|bmp)$/i.test(rawFile.name || "")) {
        localError.value = "File yang dipilih harus berupa gambar (JPG, PNG, atau WEBP).";
        return;
    }

    localError.value = "";
    processingMessage.value = "Memproses foto dari galeri (≤ 100 KB, tanpa timemark)...";
    isProcessing.value = true;

    try {
        // Ambil foto dari galeri TANPA menempelkan timemark apa pun
        const finalFile = await normalizeImageToJpegIfNeeded(rawFile);

        if (finalFile.size > ASSET_MAX_IMAGE_BYTES) {
            localError.value =
                "Ukuran foto galeri masih melebihi batas maksimal 100 KB. Silakan pilih gambar lain.";
            return;
        }

        lastStampText.value = "";
        photoSource.value = "gallery";
        emit("update:modelValue", finalFile);
    } catch (e) {
        localError.value =
            e?.message || "Gagal memproses foto dari galeri. Silakan pilih file lain.";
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
                <template v-if="allowGallery">
                    <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-sky-100 text-sky-800 border border-sky-200">
                        Kamera / Galeri (Galeri Tanpa Timemark)
                    </span>
                </template>
                <template v-else>
                    <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-200">
                        Wajib Selfie Keadaan Sekitar
                    </span>
                    <button
                        type="button"
                        @click="isExampleOpen = true"
                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-xs font-semibold bg-sky-100 hover:bg-sky-200 text-sky-800 border border-sky-300 transition-colors cursor-pointer"
                    >
                        <Eye class="h-3 w-3 shrink-0" aria-hidden="true" />
                        <span>Contoh</span>
                    </button>
                </template>
            </div>
        </div>

        <input
            v-if="allowGallery"
            ref="galleryInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp,image/*"
            class="hidden"
            @change="handleGalleryFileChange"
        />

        <div
            v-if="activePreviewUrl"
            class="relative rounded-xl overflow-hidden border border-slate-200 bg-slate-100"
        >
            <img
                :src="activePreviewUrl"
                alt="Dokumentasi Foto Keamanan"
                width="480"
                height="224"
                class="w-full max-h-56 object-contain bg-slate-950"
            />
            <div class="flex items-center justify-between gap-2 px-3 py-2 bg-white border-t border-slate-200 text-[11px] flex-wrap">
                <span class="inline-flex items-center gap-1 font-bold text-emerald-700">
                    <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                    <span v-if="modelValue && photoSource === 'gallery'">
                        Foto Galeri Tanpa Timemark ({{ sizeLabel }})
                    </span>
                    <span v-else-if="modelValue">
                        Foto + Timestamp ({{ sizeLabel }}){{ lastStampText ? ` • ${lastStampText}` : "" }}
                    </span>
                    <span v-else>Foto Tersimpan Sebelumnya</span>
                </span>
                <div class="flex items-center gap-1.5 flex-wrap">
                    <button
                        v-if="allowGallery"
                        type="button"
                        @click="openGalleryPicker"
                        :disabled="isProcessing"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 text-white font-bold text-[10.5px] cursor-pointer disabled:opacity-50"
                    >
                        <ImageIcon class="h-3 w-3" />
                        <span>Ganti Galeri</span>
                    </button>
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
        </div>

        <!-- Tombol Ambil Foto / Galeri Jika Belum Ada Foto -->
        <div v-else-if="allowGallery" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <button
                type="button"
                @click="openCameraModal"
                :disabled="isProcessing"
                class="w-full py-3 px-4 rounded-xl border-2 border-dashed border-emerald-400 bg-emerald-50/70 hover:bg-emerald-100/70 text-emerald-900 font-extrabold text-xs flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
            >
                <Loader2 v-if="isProcessing" class="h-4 w-4 animate-spin text-emerald-700" />
                <Camera v-else class="h-4 w-4 text-emerald-700" />
                <span>{{ isProcessing ? processingMessage : "Ambil Foto (Kamera)" }}</span>
            </button>
            <button
                type="button"
                @click="openGalleryPicker"
                :disabled="isProcessing"
                class="w-full py-3 px-4 rounded-xl border-2 border-dashed border-sky-400 bg-sky-50/70 hover:bg-sky-100/70 text-sky-900 font-extrabold text-xs flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
            >
                <ImageIcon class="h-4 w-4 text-sky-700 shrink-0" />
                <span>Pilih dari Galeri</span>
            </button>
        </div>

        <button
            v-else
            type="button"
            @click="openCameraModal"
            :disabled="isProcessing"
            class="w-full py-3 px-4 rounded-xl border-2 border-dashed border-emerald-400 bg-emerald-50/70 hover:bg-emerald-100/70 text-emerald-900 font-extrabold text-xs flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
        >
            <Loader2 v-if="isProcessing" class="h-4 w-4 animate-spin text-emerald-700" />
            <Camera v-else class="h-4 w-4 text-emerald-700" />
            <span>{{ isProcessing ? processingMessage : "Ambil Foto" }}</span>
        </button>

        <p v-if="localError || error" class="text-[11px] font-bold text-rose-600 flex items-center gap-1">
            <AlertCircle class="h-3.5 w-3.5 shrink-0" />
            <span>{{ localError || error }}</span>
        </p>

        <CameraCaptureModal
            :show="isCameraOpen"
            :title="cameraTitle || 'Dokumentasi Kegiatan'"
            :z-index-class="zIndexClass"
            :allow-gallery-fallback="allowGallery"
            :allow-camera-switch="allowGallery"
            :default-facing-mode="allowGallery ? 'environment' : 'user'"
            :show-timemark-overlay="true"
            :timemark-meta="timemarkMeta"
            @close="isCameraOpen = false"
            @capture="handleCameraCaptured"
            @fallback-file="openGalleryPicker"
        />

        <Teleport to="body">
            <div
                v-if="isExampleOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="keamanan-photo-example-title"
                @keydown.esc="isExampleOpen = false"
                :class="[
                    'fixed inset-0 flex items-center justify-center p-4 bg-slate-950/60',
                    zIndexClass,
                ]"
                @click.self="isExampleOpen = false"
            >
                <div class="w-full max-w-md bg-white rounded-3xl shadow-lg border border-slate-200 overflow-hidden">
                    <div class="flex items-center justify-between gap-2 px-5 py-3.5 border-b border-slate-200 bg-slate-50">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="h-8 w-8 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0">
                                <Eye class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <div class="min-w-0">
                                <h3 id="keamanan-photo-example-title" class="text-sm font-bold text-slate-900 truncate">
                                    Contoh Foto Selfie Keadaan Sekitar
                                </h3>
                                <p class="text-xs text-slate-600 truncate">
                                    Panduan pengambilan dokumentasi yang benar
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            aria-label="Tutup contoh foto"
                            @click="isExampleOpen = false"
                            class="p-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-200 transition-colors cursor-pointer shrink-0"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 space-y-3.5">
                        <div class="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-100">
                            <img
                                src="/images/keamanan/contoh-selfie-keamanan.jpg"
                                alt="Contoh Foto Selfie Petugas Keamanan Memperlihatkan Kondisi Sekitar"
                                width="400"
                                height="300"
                                class="w-full aspect-[4/3] object-cover"
                            />
                            <span class="absolute top-2.5 left-2.5 inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-emerald-700 text-white text-xs font-semibold shadow-2xs">
                                <Check class="h-3 w-3" aria-hidden="true" />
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
