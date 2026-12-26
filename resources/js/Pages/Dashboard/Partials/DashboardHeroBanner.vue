<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { router } from "@inertiajs/vue3";
import axios from "axios";
import Badge from "@/Components/ui/Badge.vue";
import ImageCropModal4x3 from "@/Components/Common/ImageCropModal4x3.vue";
import { Building2, Camera, Trash2, Loader2, X, ZoomIn, Download, Utensils } from "lucide-vue-next";
import { formatTanggalWaktuIndo } from "@/lib/utils";
import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";
import { exportProfilSppgPdf } from "@/Services/exportDataMasterPdfHelper";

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
    pengawasGizi: {
        type: Object,
        default: null,
    },
    pengawasKeuangan: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    totalPenyaluranMbg: {
        type: Number,
        default: 0,
    },
});

const isDownloadingProfile = ref(false);
async function handleDownloadProfilPdf() {
    if (isDownloadingProfile.value || !props.unitSppg) return;
    isDownloadingProfile.value = true;
    try {
        await exportProfilSppgPdf({
            unitSppg: props.unitSppg,
            user: props.user,
            pengawasGizi: props.pengawasGizi,
            pengawasKeuangan: props.pengawasKeuangan,
            kelompokList: props.kelompokList,
        });
    } finally {
        isDownloadingProfile.value = false;
    }
}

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
    <div
        class="relative rounded-2xl bg-gradient-to-br from-sky-50/90 via-white to-blue-50/75 border border-sky-200/80 shadow-2xs p-5 sm:p-7 text-slate-900 flex flex-col lg:flex-row-reverse lg:items-center justify-between gap-6 mb-6"
    >
        <div
            v-if="unitSppg"
            class="absolute bottom-3.5 left-3.5 sm:bottom-auto sm:left-auto sm:top-4 sm:right-5 inline-flex items-center gap-2.5 px-3 py-2 rounded-xl bg-white/95 backdrop-blur-xs border border-emerald-200/80 shadow-xs z-10"
            title="Total Penyaluran MBG (Riwayat Sebelumnya + Distribusi Riil)"
        >
            <div class="w-7 h-7 rounded-lg bg-emerald-50 border border-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                <Utensils class="h-3.5 w-3.5" aria-hidden="true" />
            </div>
            <div class="flex flex-col leading-none">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Penyaluran MBG</span>
                <span class="text-sm font-extrabold text-emerald-700 tabular-nums mt-0.5">
                    {{ Number(totalPenyaluranMbg || 0).toLocaleString('id-ID') }}x
                </span>
            </div>
        </div>

        <button
            v-if="unitSppg"
            type="button"
            @click="handleDownloadProfilPdf"
            :disabled="isDownloadingProfile"
            title="Download Profil Lengkap SPPG (PDF A4)"
            aria-label="Download Profil Lengkap SPPG (PDF A4)"
            class="absolute bottom-3.5 right-3.5 sm:bottom-5 sm:right-5 w-9 h-9 rounded-xl bg-white/80 hover:bg-white text-slate-500 hover:text-blue-700 border border-sky-200/80 shadow-2xs flex items-center justify-center transition-colors cursor-pointer disabled:opacity-60 z-10"
        >
            <Loader2 v-if="isDownloadingProfile" class="h-4 w-4 animate-spin" aria-hidden="true" />
            <Download v-else class="h-4 w-4" aria-hidden="true" />
        </button>
        <div class="flex-1 min-w-0 space-y-4">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge
                        :variant="statusVariant"
                        className="text-xs font-semibold rounded-md"
                    >
                        {{ unitSppg?.status || "Belum Operasional" }}
                    </Badge>
                    <span
                        v-if="unitSppg?.id_sppg"
                        class="text-xs font-mono font-semibold text-slate-700 bg-white/90 border border-sky-200/80 px-2 py-0.5 rounded-md"
                    >
                        {{ unitSppg.id_sppg }}
                    </span>
                </div>
                <h1
                    class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900"
                >
                    {{ unitSppg?.nama || "Dashboard Unit SPPG" }}
                </h1>
            </div>

            <div
                class="flex flex-wrap items-start gap-x-6 gap-y-3 pt-3 border-t border-sky-200/60"
            >
                <div class="min-w-0">
                    <p class="text-xs text-slate-600 font-medium">
                        Role Akun
                    </p>
                    <p
                        class="text-sm font-bold text-slate-900 mt-0.5 capitalize"
                    >
                        {{ user.role || "-" }}
                    </p>
                </div>
                <div class="min-w-0">
                    <p class="text-xs text-slate-600 font-medium">
                        Terdaftar Pada
                    </p>
                    <p class="text-xs font-semibold text-slate-800 mt-0.5 sm:whitespace-nowrap break-words">
                        {{ formatTanggalWaktuIndo(user.created_at) }}
                    </p>
                </div>
                <div class="min-w-0">
                    <p class="text-xs text-slate-600 font-medium">
                        Diperbaharui Pada
                    </p>
                    <p class="text-xs font-semibold text-slate-800 mt-0.5 sm:whitespace-nowrap break-words">
                        {{ formatTanggalWaktuIndo(user.updated_at || user.created_at) }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Sisi Kiri (Desktop): Foto Unit SPPG Rasio 4:3 -->
        <div class="w-full lg:w-[280px] shrink-0 flex flex-col items-stretch lg:items-start gap-1.5">
            <input
                ref="fileInputRef"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="hidden"
                @change="onFileInputChange"
            />

            <div
                v-if="displayedPhotoUrl"
                @dragover.prevent="isDragOver = true"
                @dragleave.prevent="isDragOver = false"
                @drop.prevent="onDropFile"
                :class="[
                    'relative w-full lg:max-w-[290px] aspect-[4/3] rounded-xl overflow-hidden border bg-slate-50 group transition-colors',
                    isDragOver ? 'border-blue-500 ring-2 ring-blue-500/30' : 'border-slate-200',
                ]"
            >
                <button
                    type="button"
                    aria-label="Buka pratinjau foto Unit SPPG"
                    @click="openPhotoPreview"
                    class="block w-full h-full cursor-pointer relative"
                    title="Klik untuk melihat pratinjau foto"
                >
                    <div
                        v-if="isMediaPending(displayedPhotoUrl)"
                        class="absolute inset-0 bg-slate-100 flex items-center justify-center z-0"
                    >
                        <Building2 class="w-8 h-8 text-slate-500" aria-hidden="true" />
                    </div>
                    <img
                        :ref="(el) => syncCachedMediaEl(el, displayedPhotoUrl)"
                        :src="displayedPhotoUrl"
                        :alt="unitSppg?.nama || 'Foto Unit SPPG'"
                        width="290"
                        height="218"
                        :class="[
                            'w-full h-full object-cover transition-opacity duration-200',
                            isMediaPending(displayedPhotoUrl) ? 'opacity-0' : 'opacity-100',
                        ]"
                        @load="markMediaLoaded(displayedPhotoUrl)"
                        @error="markMediaError(displayedPhotoUrl)"
                    />
                </button>
                <div
                    :class="[
                        'pointer-events-none absolute inset-0 bg-slate-950/60 flex flex-col justify-between p-2.5 transition-opacity duration-200',
                        isUploading || isDeleting
                            ? 'opacity-100'
                            : 'opacity-0 group-hover:opacity-100 group-focus-within:opacity-100',
                    ]"
                >
                    <div class="flex items-center justify-between gap-1.5">
                        <button
                            type="button"
                            @click="openPhotoPreview"
                            class="pointer-events-auto inline-flex items-center gap-1 min-h-[44px] px-3 rounded-lg bg-slate-900 text-white text-xs font-semibold cursor-pointer hover:bg-slate-800"
                        >
                            <ZoomIn class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Pratinjau</span>
                        </button>
                        <div class="pointer-events-auto flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="triggerPickFile"
                                :disabled="isUploading || isDeleting"
                                class="inline-flex items-center gap-1.5 min-h-[44px] px-3 rounded-lg bg-white hover:bg-slate-100 text-slate-900 text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isUploading" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Camera v-else class="h-3.5 w-3.5 text-blue-700" aria-hidden="true" />
                                <span>Ubah Foto</span>
                            </button>
                            <button
                                type="button"
                                @click="removeUnitPhoto"
                                :disabled="isUploading || isDeleting"
                                title="Hapus Foto Unit SPPG"
                                aria-label="Hapus Foto Unit SPPG"
                                class="h-11 w-11 rounded-lg bg-rose-700 hover:bg-rose-800 text-white flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isDeleting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Trash2 v-else class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                    <span class="text-xs font-semibold text-white truncate">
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
                    'w-full lg:max-w-[290px] aspect-[4/3] rounded-xl bg-slate-50 hover:bg-slate-100 border border-dashed p-4 flex flex-col items-center justify-center text-center transition-colors cursor-pointer group disabled:opacity-60 disabled:cursor-not-allowed',
                    isDragOver ? 'border-blue-500 ring-2 ring-blue-500/30 bg-blue-50/50' : 'border-slate-300',
                ]"
            >
                <div
                    class="h-11 w-11 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center mb-2 border border-blue-200"
                >
                    <Loader2 v-if="isUploading" class="h-5 w-5 animate-spin text-blue-700" aria-hidden="true" />
                    <Building2 v-else class="h-5 w-5 text-blue-700" aria-hidden="true" />
                </div>
                <span class="text-base font-extrabold text-slate-900">
                    Unit SPPG
                </span>
                <span class="text-xs text-slate-600 mt-0.5 font-medium">
                    Foto Unit SPPG (Rasio 4:3)
                </span>
                <span
                    class="mt-2 inline-flex items-center gap-1.5 px-3 py-1 rounded-md bg-blue-600 group-hover:bg-blue-700 text-white text-xs font-bold transition-colors"
                >
                    <Camera class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Unggah Foto</span>
                </span>
            </button>

            <p v-if="uploadError" class="text-xs text-rose-700 font-medium text-right">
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

    <Teleport to="body">
        <div
            v-if="previewModalOpen && displayedPhotoUrl"
            role="dialog"
            aria-modal="true"
            aria-label="Pratinjau Foto Unit SPPG"
            class="fixed inset-0 z-50 flex flex-col bg-slate-950/90"
            @click.self="closePhotoPreview"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-900 border-b border-white/10 text-white"
            >
                <div class="min-w-0 flex items-center gap-3">
                    <span
                        class="px-2.5 py-1 rounded-md bg-blue-600 text-xs font-bold shrink-0"
                    >
                        {{ unitSppg?.id_sppg || "SPPG" }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs sm:text-sm font-bold truncate">
                            {{ unitSppg?.nama || "Foto Unit SPPG" }}
                        </p>
                        <p class="text-xs text-slate-300 truncate">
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
                        class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isUploading" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                        <Camera v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Ubah Foto</span>
                    </button>
                    <button
                        type="button"
                        @click="removeUnitPhoto"
                        :disabled="isUploading || isDeleting"
                        class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-rose-700 hover:bg-rose-800 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <Loader2 v-if="isDeleting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                        <Trash2 v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Hapus</span>
                    </button>
                    <button
                        type="button"
                        @click="closePhotoPreview"
                        aria-label="Tutup pratinjau foto"
                        class="h-9 w-9 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition-colors"
                        title="Tutup Pratinjau (Esc)"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div
                class="relative flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0"
                @click.self="closePhotoPreview"
            >
                <img
                    :src="displayedPhotoUrl"
                    :alt="unitSppg?.nama || 'Foto Unit SPPG'"
                    width="800"
                    height="600"
                    class="max-h-full max-w-full object-contain rounded-xl border border-white/10"
                />
            </div>
        </div>
    </Teleport>
</template>
