<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { router } from "@inertiajs/vue3";
import axios from "axios";
import Badge from "@/Components/ui/Badge.vue";
import ImageCropModal4x3 from "@/Components/Common/ImageCropModal4x3.vue";
import { Building2, Sparkles, Camera, Trash2, Loader2, X, ZoomIn } from "lucide-vue-next";
import { formatTanggalWaktuIndo } from "@/lib/utils";
import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";

const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    fullName: {
        type: String,
        required: true,
    },
    statusVariant: {
        type: String,
        default: "secondary",
    },
});

const fileInputRef = ref(null);
const cropModalOpen = ref(false);
const pendingImageSrc = ref("");
const pendingFileName = ref("foto-unit-sppg.jpg");
const isUploading = ref(false);
const isDeleting = ref(false);
const isDragOver = ref(false);
const previewModalOpen = ref(false);
const localPhotoOverride = ref(null);
const uploadError = ref("");

const displayedPhotoUrl = computed(() => {
    if (localPhotoOverride.value !== null) {
        return localPhotoOverride.value || null;
    }
    return props.unitSppg?.photo || null;
});

function openPhotoPreview() {
    if (!displayedPhotoUrl.value || isUploading.value || isDeleting.value) return;
    previewModalOpen.value = true;
}

function closePhotoPreview() {
    previewModalOpen.value = false;
}

function handleGlobalKeydown(e) {
    if (e.key === "Escape" && previewModalOpen.value) {
        closePhotoPreview();
    }
}

onMounted(() => {
    window.addEventListener("keydown", handleGlobalKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener("keydown", handleGlobalKeydown);
});

function triggerPickFile() {
    if (isUploading.value || isDeleting.value || !props.unitSppg) return;
    uploadError.value = "";
    previewModalOpen.value = false;
    fileInputRef.value?.click();
}

function handleSelectedFile(file) {
    if (!file) return;
    if (!file.type.startsWith("image/")) {
        uploadError.value = "Pilih berkas gambar (JPG, PNG, atau WebP).";
        return;
    }

    const reader = new FileReader();
    reader.onload = () => {
        pendingImageSrc.value = String(reader.result || "");
        pendingFileName.value = file.name || "foto-unit-sppg.jpg";
        cropModalOpen.value = true;
    };
    reader.readAsDataURL(file);
}

function onFileInputChange(e) {
    const file = e.target.files?.[0];
    if (file) {
        handleSelectedFile(file);
    }
    e.target.value = "";
}

function onDropFile(e) {
    isDragOver.value = false;
    if (isUploading.value || isDeleting.value || !props.unitSppg) return;
    const file = e.dataTransfer?.files?.[0];
    if (file) {
        handleSelectedFile(file);
    }
}

async function submitCroppedPhoto(croppedFile) {
    isUploading.value = true;
    uploadError.value = "";

    try {
        const formData = new FormData();
        formData.append("photo", croppedFile);

        const res = await axios.post(route("dashboard.unit.photo.upload"), formData, {
            headers: { "Content-Type": "multipart/form-data" },
        });

        if (res.data?.success && res.data?.photo_url) {
            localPhotoOverride.value = res.data.photo_url;
            cropModalOpen.value = false;
            pendingImageSrc.value = "";
            router.reload({ only: ["unitSppg"] });
        } else {
            uploadError.value = res.data?.message || "Gagal mengunggah foto Unit SPPG.";
        }
    } catch (err) {
        uploadError.value =
            err.response?.data?.message ||
            err.response?.data?.errors?.photo?.[0] ||
            "Gagal mengunggah foto Unit SPPG.";
    } finally {
        isUploading.value = false;
    }
}

async function removeUnitPhoto() {
    if (isUploading.value || isDeleting.value || !displayedPhotoUrl.value) return;
    isDeleting.value = true;
    uploadError.value = "";

    try {
        await axios.delete(route("dashboard.unit.photo.delete"));
        localPhotoOverride.value = "";
        previewModalOpen.value = false;
        router.reload({ only: ["unitSppg"] });
    } catch (err) {
        uploadError.value = err.response?.data?.message || "Gagal menghapus foto Unit SPPG.";
    } finally {
        isDeleting.value = false;
    }
}
</script>

<template>
    <!-- Welcome Hero Banner -->
    <div
        class="rounded-2xl bg-gradient-to-r from-blue-700 via-indigo-700 to-blue-800 p-6 sm:p-8 text-white shadow-lg shadow-blue-900/10 grid grid-cols-1 lg:grid-cols-12 gap-6 items-center mb-6"
    >
        <!-- Sisi Kiri: Info Pengguna & Hak Akses (col-span-7) -->
        <div class="lg:col-span-7 space-y-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge
                        variant="secondary"
                        className="bg-white/20 hover:bg-white/30 text-white border-none text-xs"
                    >
                        <Sparkles class="h-3 w-3 mr-1 text-amber-300" />
                        Terverifikasi
                    </Badge>
                    <Badge
                        :variant="statusVariant"
                        className="text-xs font-semibold"
                    >
                        {{ unitSppg?.status || "Belum Operasional" }}
                    </Badge>
                </div>
                <h1
                    class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white"
                >
                    Hai, {{ fullName }}
                </h1>
                <p class="text-blue-100 text-sm max-w-2xl leading-relaxed">
                    Kepala {{ unitSppg?.nama || "Unit SPPG" }}
                </p>
            </div>

            <!-- Info Hak Akses & Registrasi -->
            <div
                class="grid grid-cols-2 gap-4 pt-3 border-t border-white/15 max-w-md"
            >
                <div>
                    <p
                        class="text-[11px] text-blue-200 uppercase tracking-wider font-medium"
                    >
                        Hak Akses
                    </p>
                    <p
                        class="text-sm font-bold uppercase tracking-wider text-white mt-0.5"
                    >
                        {{ user.role || "-" }}
                    </p>
                </div>
                <div>
                    <p
                        class="text-[11px] text-blue-200 uppercase tracking-wider font-medium"
                    >
                        Terdaftar Pada
                    </p>
                    <p class="text-xs font-medium text-white mt-0.5">
                        {{ formatTanggalWaktuIndo(user.created_at) }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Foto Unit SPPG Rasio 4:3 (col-span-5) -->
        <div class="lg:col-span-5 w-full flex flex-col items-stretch lg:items-end gap-1.5">
            <input
                ref="fileInputRef"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="hidden"
                @change="onFileInputChange"
            />

            <div
                v-if="displayedPhotoUrl"
                @click="openPhotoPreview"
                @dragover.prevent="isDragOver = true"
                @dragleave.prevent="isDragOver = false"
                @drop.prevent="onDropFile"
                :class="[
                    'relative w-full lg:max-w-[290px] aspect-[4/3] rounded-xl overflow-hidden border shadow-md bg-white/10 group transition-all cursor-pointer select-none',
                    isDragOver ? 'border-amber-300 ring-2 ring-amber-300/60' : 'border-white/25',
                ]"
                title="Klik untuk melihat pratinjau foto"
            >
                <div
                    v-if="isMediaPending(displayedPhotoUrl)"
                    class="absolute inset-0 bg-slate-200/30 animate-pulse flex items-center justify-center z-0"
                >
                    <Building2 class="w-8 h-8 text-white/60" />
                </div>
                <img
                    :ref="(el) => syncCachedMediaEl(el, displayedPhotoUrl)"
                    :src="displayedPhotoUrl"
                    :alt="unitSppg?.nama || 'Foto Unit SPPG'"
                    :class="[
                        'w-full h-full object-cover transition-all duration-300 group-hover:scale-105',
                        isMediaPending(displayedPhotoUrl) ? 'opacity-0' : 'opacity-100',
                    ]"
                    @load="markMediaLoaded(displayedPhotoUrl)"
                    @error="markMediaError(displayedPhotoUrl)"
                />
                <div
                    :class="[
                        'absolute inset-0 bg-gradient-to-t from-slate-950/70 via-transparent to-slate-950/25 flex flex-col justify-between p-2.5 transition-opacity duration-200',
                        isUploading || isDeleting
                            ? 'opacity-100 pointer-events-auto'
                            : 'opacity-0 pointer-events-none group-hover:opacity-100 group-hover:pointer-events-auto group-focus-within:opacity-100 group-focus-within:pointer-events-auto',
                    ]"
                >
                    <div class="flex items-center justify-between gap-1.5">
                        <span
                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-900/75 text-white text-[10px] font-semibold backdrop-blur-xs"
                        >
                            <ZoomIn class="h-3 w-3" />
                            <span>Pratinjau</span>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click.stop="triggerPickFile"
                                :disabled="isUploading || isDeleting"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white/95 hover:bg-white text-slate-900 text-[11px] font-bold shadow-xs transition-all cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isUploading" class="h-3 w-3 animate-spin" />
                                <Camera v-else class="h-3 w-3 text-blue-600" />
                                <span>Ubah Foto</span>
                            </button>
                            <button
                                type="button"
                                @click.stop="removeUnitPhoto"
                                :disabled="isUploading || isDeleting"
                                title="Hapus Foto Unit SPPG"
                                class="p-1.5 rounded-lg bg-rose-600/95 hover:bg-rose-600 text-white shadow-xs transition-all cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isDeleting" class="h-3 w-3 animate-spin" />
                                <Trash2 v-else class="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                    <span class="text-xs font-semibold text-white truncate drop-shadow-xs">
                        {{ unitSppg?.nama || "Unit SPPG" }}
                    </span>
                </div>
            </div>

            <button
                v-else
                type="button"
                @click="triggerPickFile"
                @dragover.prevent="isDragOver = true"
                @dragleave.prevent="isDragOver = false"
                @drop.prevent="onDropFile"
                :disabled="!unitSppg || isUploading"
                :class="[
                    'w-full lg:max-w-[290px] aspect-[4/3] rounded-xl bg-white/10 hover:bg-white/15 backdrop-blur-xs border p-4 flex flex-col items-center justify-center text-center shadow-xs transition-all cursor-pointer group disabled:opacity-60 disabled:cursor-not-allowed',
                    isDragOver ? 'border-amber-300 ring-2 ring-amber-300/60 bg-white/20' : 'border-white/25',
                ]"
            >
                <div
                    class="h-11 w-11 rounded-2xl bg-white/20 text-white flex items-center justify-center mb-2 shadow-2xs border border-white/30 group-hover:scale-105 transition-transform"
                >
                    <Loader2 v-if="isUploading" class="h-5 w-5 animate-spin text-white" />
                    <Building2 v-else class="h-5 w-5 text-white" />
                </div>
                <span class="text-lg font-black tracking-widest text-white font-mono">
                    SPPG
                </span>
                <span class="text-[11px] text-blue-100/85 mt-0.5 font-medium">
                    Foto Unit SPPG
                </span>
                <span
                    class="mt-2 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/20 group-hover:bg-white/30 text-white text-[10px] font-bold border border-white/25 transition-colors"
                >
                    <Camera class="h-3 w-3" />
                    <span>Unggah / Ubah Foto</span>
                </span>
            </button>

            <p v-if="uploadError" class="text-[11px] text-rose-200 font-medium text-right">
                {{ uploadError }}
            </p>
        </div>
    </div>

    <ImageCropModal4x3
        :show="cropModalOpen"
        :image-src="pendingImageSrc"
        :file-name="pendingFileName"
        :is-saving="isUploading"
        @close="cropModalOpen = false"
        @confirm="submitCroppedPhoto"
    />

    <!-- Lightbox Pratinjau Foto Unit SPPG (Gaya Dokumentasi Laporan) -->
    <Teleport to="body">
        <div
            v-if="previewModalOpen && displayedPhotoUrl"
            class="fixed inset-0 z-50 flex flex-col bg-slate-950/90 backdrop-blur-sm animate-in fade-in duration-150"
            @click.self="closePhotoPreview"
        >
            <!-- Bar Atas -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-900/70 border-b border-white/10 text-white"
            >
                <div class="min-w-0 flex items-center gap-3">
                    <span
                        class="px-2.5 py-1 rounded-lg bg-blue-600 text-xs font-extrabold tracking-wide shrink-0"
                    >
                        {{ unitSppg?.id_sppg || "SPPG" }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs sm:text-sm font-bold truncate">
                            {{ unitSppg?.nama || "Foto Unit SPPG" }}
                        </p>
                        <p class="text-[11px] text-slate-300 truncate">
                            Foto Profil Unit SPPG
                            <template v-if="unitSppg?.kode_sppg">
                                &bull; {{ unitSppg.kode_sppg }}
                            </template>
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="triggerPickFile"
                        :disabled="isUploading || isDeleting"
                        class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isUploading" class="h-3.5 w-3.5 animate-spin" />
                        <Camera v-else class="h-3.5 w-3.5" />
                        <span>Ubah Foto</span>
                    </button>
                    <button
                        type="button"
                        @click="removeUnitPhoto"
                        :disabled="isUploading || isDeleting"
                        class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isDeleting" class="h-3.5 w-3.5 animate-spin" />
                        <Trash2 v-else class="h-3.5 w-3.5" />
                        <span>Hapus</span>
                    </button>
                    <button
                        type="button"
                        @click="closePhotoPreview"
                        class="h-8 w-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer transition-colors"
                        title="Tutup Pratinjau (Esc)"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Area Foto Mengambang -->
            <div
                class="relative flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0"
                @click.self="closePhotoPreview"
            >
                <img
                    :src="displayedPhotoUrl"
                    :alt="unitSppg?.nama || 'Foto Unit SPPG'"
                    class="max-h-full max-w-full object-contain rounded-xl shadow-2xl border border-white/10 select-none"
                />
            </div>
        </div>
    </Teleport>
</template>
