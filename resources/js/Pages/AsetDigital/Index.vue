<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { Deferred, Head, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import AsetDigitalSkeleton from "@/Components/AsetDigitalSkeleton.vue";
import { getPlaceholderLogoSvgDataUrl } from "@/Services/unitLogoResolver";
import {
    Layers,
    Image as ImageIcon,
    Map as MapIcon,
    Network,
    Signpost,
    FileImage,
    FileText,
    Download,
    Eye,
    Search,
    CheckCircle2,
    AlertTriangle,
    X,
    LayoutGrid,
    List,
    Maximize2,
    UploadCloud,
    Trash2,
    Pencil,
    Plus,
    Loader2,
    Building2,
    Globe,
    Lock,
    Link2,
    Check,
    Stamp,
    RotateCcw,
    Tag,
    FolderOpen,
    HardDrive,
    Minimize2,
    Cloud,
} from "lucide-vue-next";
import {
    ASSET_MAX_IMAGE_BYTES,
    ASSET_MAX_PDF_BYTES,
    compressAssetFileToMaxBytes,
    compressImageToMaxBytes,
    formatBytesReadable,
} from "@/Services/fileCompressionHelper";

const MAX_IMAGE_BYTES = ASSET_MAX_IMAGE_BYTES; // 100 KB
const MAX_PDF_BYTES = ASSET_MAX_PDF_BYTES; // 5 MB
const MAX_BATCH_FILES = 20;
const IMAGE_EXTS = ["png", "jpg", "jpeg", "webp", "svg"];
const ALLOWED_EXTS = [...IMAGE_EXTS, "pdf"];

const props = defineProps({
    activeTab: {
        type: String,
        default: "logo",
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    logos: {
        type: Array,
        default: () => [],
    },
    denahs: {
        type: Array,
        default: () => [],
    },
    strukturs: {
        type: Array,
        default: () => [],
    },
    plangs: {
        type: Array,
        default: () => [],
    },
    posters: {
        type: Array,
        default: () => [],
    },
    lainnyas: {
        type: Array,
        default: () => [],
    },
    logoSlotsMeta: {
        type: Array,
        default: () => [],
    },
    asetData: {
        type: Object,
        default: null,
    },
    resolvedLogos: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({
            total_logo: 0,
            total_denah: 0,
            total_struktur: 0,
            total_plang: 0,
            total_poster: 0,
            total_lainnya: 0,
            total_all: 0,
            total_public: 0,
            total_private: 0,
        }),
    },
    quota: {
        type: Object,
        default: () => ({
            used_files: 0,
            max_files: null,
            remaining_files: null,
            files_percent: 0,
            used_bytes: 0,
            max_bytes: 104857600,
            remaining_bytes: 104857600,
            used_mb: 0,
            max_mb: 100,
            remaining_mb: 100,
            size_percent: 0,
            is_file_limit_reached: false,
            is_size_limit_reached: false,
            is_limit_reached: false,
            limit_reason: null,
            is_cloud_active: true,
            storage_driver: "cloud",
            storage_provider: "Cloudflare R2",
            storage_bucket: null,
        }),
    },
});

const page = usePage();

const isRefreshingAset = ref(false);
const logosData = computed(() => props.asetData?.logos ?? props.logos ?? []);
const denahsData = computed(() => props.asetData?.denahs ?? props.denahs ?? []);
const struktursData = computed(() => props.asetData?.strukturs ?? props.strukturs ?? []);
const plangsData = computed(() => props.asetData?.plangs ?? props.plangs ?? []);
const postersData = computed(() => props.asetData?.posters ?? props.posters ?? []);
const lainnyasData = computed(() => props.asetData?.lainnyas ?? props.lainnyas ?? []);
const resolvedLogosData = computed(() => props.asetData?.resolvedLogos ?? props.resolvedLogos ?? {});
const statsData = computed(() => props.asetData?.stats ?? props.stats ?? {});
const quotaData = computed(() => props.asetData?.quota ?? props.quota ?? {});

// Pelacakan loading gambar R2/Cloud per URL untuk menampilkan skeleton per-item
const loadedImageUrls = ref({});
const erroredImageUrls = ref({});
const isPreviewPdfLoading = ref(false);

function markImageLoaded(url) {
    if (!url || loadedImageUrls.value[url]) return;
    loadedImageUrls.value = { ...loadedImageUrls.value, [url]: true };
}

function markImageError(url) {
    if (!url || erroredImageUrls.value[url]) return;
    erroredImageUrls.value = { ...erroredImageUrls.value, [url]: true };
}

function syncCachedImageEl(el, url) {
    if (!el || !url) return;
    if (el.complete && el.naturalWidth > 0) {
        markImageLoaded(url);
    }
}

function isImagePending(url) {
    if (!url) return false;
    return !loadedImageUrls.value[url] && !erroredImageUrls.value[url];
}

const currentTab = ref(props.activeTab || "logo");
watch(
    () => props.activeTab,
    (val) => {
        if (val) currentTab.value = val;
    },
);

const searchQuery = ref("");
const visibilityFilter = ref("all"); // 'all' | 'public' | 'private'
const viewMode = ref("grid"); // 'grid' | 'list'
const toastFeedback = ref(null);
let toastTimer = null;

function showToast(type, message) {
    toastFeedback.value = { type, message };
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastFeedback.value = null;
    }, 4500);
}

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) showToast("success", msg);
    },
    { immediate: true },
);

watch(
    () => page.props.flash?.error,
    (msg) => {
        if (msg) showToast("error", msg);
    },
    { immediate: true },
);

const slotComplianceSummary = computed(() => {
    const metas = props.logoSlotsMeta || [];
    const filledCount = metas.filter((m) => Boolean(resolvedLogosData.value?.[m.key]?.is_filled)).length;
    const missingRequired = metas.filter(
        (m) => m.required_for_export !== false && !resolvedLogosData.value?.[m.key]?.is_filled,
    );
    return {
        total: metas.length,
        filled: filledCount,
        missingRequired,
        allRequiredReady: missingRequired.length === 0,
    };
});

const typeTabs = computed(() => [
    {
        id: "logo",
        label: "Logo",
        count: statsData.value?.total_logo ?? logosData.value.length,
        icon: ImageIcon,
        description: "Logo resmi SPPG, BGN, yayasan, & mitra",
    },
    {
        id: "denah",
        label: "Denah",
        count: statsData.value?.total_denah ?? denahsData.value.length,
        icon: MapIcon,
        description: "Denah ruangan & alur operasional dapur SPPG",
    },
    {
        id: "struktur",
        label: "Struktur",
        count: statsData.value?.total_struktur ?? struktursData.value.length,
        icon: Network,
        description: "Bagan & struktur organisasi internal SPPG",
    },
    {
        id: "plang-ruangan",
        label: "Plang Ruangan",
        count: statsData.value?.total_plang ?? plangsData.value.length,
        icon: Signpost,
        description: "Signage, penanda zona, & plang tiap ruangan",
    },
    {
        id: "poster",
        label: "Poster",
        count: statsData.value?.total_poster ?? postersData.value.length,
        icon: FileImage,
        description: "Poster SOP, higiene sanitasi, & K3 SPPG",
    },
    {
        id: "lainnya",
        label: "Lainnya",
        count: statsData.value?.total_lainnya ?? lainnyasData.value.length,
        icon: FolderOpen,
        description: "Berkas visual & dokumen pendukung lain milik SPPG",
    },
]);

function categoryLabel(catId) {
    return typeTabs.value.find((t) => t.id === catId)?.label || catId;
}

function switchTab(tabKey) {
    currentTab.value = tabKey;
    searchQuery.value = "";
    try {
        window.history.replaceState({}, "", route("aset-digital." + tabKey));
    } catch {
        // Fallback aman bila route helper tidak tersedia
    }
}

function filterList(list) {
    let result = list;
    if (visibilityFilter.value === "public") {
        result = result.filter((item) => item.visibility === "public");
    } else if (visibilityFilter.value === "private") {
        result = result.filter((item) => item.visibility !== "public");
    } else if (visibilityFilter.value === "oversized") {
        result = result.filter((item) => item.is_tenant_owned && item.is_oversized);
    }
    if (!searchQuery.value.trim()) return result;
    const q = searchQuery.value.toLowerCase();
    return result.filter(
        (item) =>
            item.title?.toLowerCase().includes(q) ||
            item.filename?.toLowerCase().includes(q) ||
            item.description?.toLowerCase().includes(q) ||
            item.source_label?.toLowerCase().includes(q),
    );
}

const allTenantAssets = computed(() =>
    [
        ...(logosData.value || []),
        ...(denahsData.value || []),
        ...(struktursData.value || []),
        ...(plangsData.value || []),
        ...(postersData.value || []),
        ...(lainnyasData.value || []),
    ].filter((item) => Boolean(item?.is_tenant_owned)),
);

const oversizedTenantAssets = computed(() =>
    allTenantAssets.value.filter((item) => item.is_oversized && item.can_compress),
);

const activeTabInfo = computed(
    () => typeTabs.value.find((t) => t.id === currentTab.value) || typeTabs.value[0],
);

const currentTabRawItems = computed(() => {
    switch (currentTab.value) {
        case "logo":
            return logosData.value;
        case "denah":
            return denahsData.value;
        case "struktur":
            return struktursData.value;
        case "plang-ruangan":
            return plangsData.value;
        case "poster":
            return postersData.value;
        case "lainnya":
            return lainnyasData.value;
        default:
            return [];
    }
});

const tabVisibilityCounts = computed(() => {
    const items = currentTabRawItems.value;
    const pub = items.filter((item) => item.visibility === "public").length;
    const oversized = items.filter((item) => item.is_tenant_owned && item.is_oversized).length;
    return {
        all: items.length,
        public: pub,
        private: items.length - pub,
        oversized,
    };
});

const currentItems = computed(() => filterList(currentTabRawItems.value));

// ─── FLAG VISIBILITAS CEPAT (PUBLIK <-> PRIBADI) & SALIN LINK ───────────────
const togglingVisibilityId = ref(null);
const copiedUuid = ref(null);
let copyResetTimer = null;

function toggleItemVisibility(item) {
    if (!item?.uuid || item.is_readonly || !item.is_tenant_owned || togglingVisibilityId.value) return;
    const targetVisibility = item.visibility === "public" ? "private" : "public";
    togglingVisibilityId.value = item.uuid;

    router.patch(
        route("aset-digital.toggle-visibility", { uuid: item.uuid }),
        { visibility: targetVisibility },
        {
            preserveScroll: true,
            onSuccess: () => {
                togglingVisibilityId.value = null;
                if (selectedPreviewItem.value?.uuid === item.uuid) {
                    const refreshed = currentTabRawItems.value.find((x) => x.uuid === item.uuid);
                    if (refreshed) selectedPreviewItem.value = refreshed;
                }
            },
            onError: (errors) => {
                togglingVisibilityId.value = null;
                const firstErr = Object.values(errors || {})[0];
                showToast("error", Array.isArray(firstErr) ? firstErr[0] : (firstErr || "Gagal memperbarui visibilitas berkas."));
            },
            onFinish: () => {
                togglingVisibilityId.value = null;
            },
        },
    );
}

async function copyPublicUrl(item) {
    const targetUrl = item?.public_url;
    if (!targetUrl) return;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(targetUrl);
        } else {
            const ta = document.createElement("textarea");
            ta.value = targetUrl;
            ta.style.position = "fixed";
            ta.style.opacity = "0";
            document.body.appendChild(ta);
            ta.select();
            document.execCommand("copy");
            document.body.removeChild(ta);
        }
        copiedUuid.value = item.id;
        showToast("success", "Tautan publik berhasil disalin ke clipboard.");
        if (copyResetTimer) clearTimeout(copyResetTimer);
        copyResetTimer = setTimeout(() => {
            copiedUuid.value = null;
        }, 2200);
    } catch {
        showToast("error", "Gagal menyalin tautan publik secara otomatis.");
    }
}

// ─── MODAL 1: UNGGAH ASET DIGITAL (MULTI FILE + VALIDASI) ─────────────────
const isUploadModalOpen = ref(false);
const uploadFileInputRef = ref(null);
const uploadCategory = ref("logo");
const uploadVisibility = ref("private");
const uploadUsageSlots = ref([]);
const uploadDescription = ref("");
const uploadQueue = ref([]); // [{ id, file, title, sizeText, isImage, previewUrl, compressedFromText }]
const pendingCompressQueue = ref([]); // [{ id, file, isImage, extension, sizeText, maxBytes, maxLabel, error, isCompressing }]
const isCompressingUploadQueue = ref(false);
const uploadError = ref("");
const isDraggingOver = ref(false);
const isUploadingAsset = ref(false);
const uploadProgressPct = ref(0);

// ─── KOMPRESI ULANG ASET TERLANJUR MELEBIHI BATAS ────────────────────────────
const compressingExistingUuids = ref({});
const bulkCompressProgress = ref({
    active: false,
    total: 0,
    done: 0,
    succeeded: 0,
    failed: 0,
    currentTitle: "",
});

async function compressAndReplaceExistingItem(item, { reloadAfter = true } = {}) {
    if (!item?.uuid || !item.can_compress || compressingExistingUuids.value[item.uuid]) {
        return { ok: false, error: "Berkas tidak dapat dikompres." };
    }
    compressingExistingUuids.value = { ...compressingExistingUuids.value, [item.uuid]: true };
    try {
        const fetchUrl = item.download_url || item.url;
        const response = await fetch(fetchUrl, { credentials: "same-origin" });
        if (!response.ok) {
            throw new Error(`Gagal mengunduh berkas asli (${response.status}).`);
        }
        const blob = await response.blob();
        const mimeType =
            blob.type ||
            (item.is_pdf ? "application/pdf" : `image/${(item.extension || "jpeg").toLowerCase()}`);
        const originalFile = new File([blob], item.filename || `asset.${(item.extension || "bin").toLowerCase()}`, {
            type: mimeType,
        });

        const compressedRes = await compressAssetFileToMaxBytes(originalFile);
        const targetMax = compressedRes.maxBytes;
        if (compressedRes.file.size > targetMax) {
            throw new Error(
                `Hasil kompresi (${formatBytesReadable(compressedRes.file.size)}) masih melebihi batas ${formatBytesReadable(targetMax)}.`,
            );
        }

        const fd = new FormData();
        fd.append("file", compressedRes.file, compressedRes.file.name);

        const axiosRes = await window.axios.post(
            route("aset-digital.replace-compressed", { uuid: item.uuid }),
            fd,
            { headers: { "Content-Type": "multipart/form-data" } },
        );

        if (reloadAfter) {
            showToast(
                "success",
                `"${item.title}" dikompres dari ${formatBytesReadable(compressedRes.originalBytes)} menjadi ${formatBytesReadable(compressedRes.compressedBytes)}.`,
            );
            isRefreshingAset.value = true;
            router.reload({
                only: ["asetData"],
                preserveScroll: true,
                onSuccess: () => {
                    if (selectedPreviewItem.value?.uuid === item.uuid && axiosRes?.data?.file) {
                        selectedPreviewItem.value = axiosRes.data.file;
                    }
                },
                onFinish: () => {
                    isRefreshingAset.value = false;
                },
            });
        }
        return { ok: true, data: axiosRes?.data, compressedRes };
    } catch (err) {
        const msg =
            err?.response?.data?.message ||
            err?.message ||
            `Gagal mengompres "${item.title}".`;
        if (reloadAfter) showToast("error", msg);
        return { ok: false, error: msg };
    } finally {
        const nextMap = { ...compressingExistingUuids.value };
        delete nextMap[item.uuid];
        compressingExistingUuids.value = nextMap;
    }
}

async function compressAllExistingOversizedAssets() {
    const targets = [...oversizedTenantAssets.value];
    if (!targets.length || bulkCompressProgress.value.active) return;

    bulkCompressProgress.value = {
        active: true,
        total: targets.length,
        done: 0,
        succeeded: 0,
        failed: 0,
        currentTitle: targets[0]?.title || "",
    };

    for (const item of targets) {
        bulkCompressProgress.value.currentTitle = item.title || item.filename;
        const res = await compressAndReplaceExistingItem(item, { reloadAfter: false });
        if (res.ok) {
            bulkCompressProgress.value.succeeded += 1;
        } else {
            bulkCompressProgress.value.failed += 1;
        }
        bulkCompressProgress.value.done += 1;
    }

    const { succeeded, failed } = bulkCompressProgress.value;
    bulkCompressProgress.value.active = false;

    if (failed === 0) {
        showToast("success", `Semua ${succeeded} berkas berhasil dikompres sesuai batas ukuran.`);
    } else if (succeeded > 0) {
        showToast("success", `${succeeded} berkas dikompres, ${failed} berkas masih perlu peninjauan manual.`);
    } else {
        showToast("error", "Belum ada berkas yang berhasil dikompres otomatis.");
    }

    isRefreshingAset.value = true;
    router.reload({
        only: ["asetData"],
        preserveScroll: true,
        onFinish: () => {
            isRefreshingAset.value = false;
        },
    });
}

function focusOversizedFilter() {
    if (tabVisibilityCounts.value.oversized > 0) {
        visibilityFilter.value = "oversized";
        return;
    }
    const tabWithOversized = typeTabs.value.find((tab) => {
        if (tab.id === "logo") return logosData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        if (tab.id === "denah") return denahsData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        if (tab.id === "struktur") return struktursData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        if (tab.id === "plang-ruangan") return plangsData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        if (tab.id === "poster") return postersData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        if (tab.id === "lainnya") return lainnyasData.value.some((i) => i.is_tenant_owned && i.is_oversized);
        return false;
    });
    if (tabWithOversized) {
        switchTab(tabWithOversized.id);
        visibilityFilter.value = "oversized";
    }
}

function formatBytesClient(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + " MB";
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + " KB";
    return bytes + " B";
}

function stripExtension(name) {
    const idx = name.lastIndexOf(".");
    return idx > 0 ? name.slice(0, idx) : name;
}

const queuedBytesTotal = computed(() =>
    uploadQueue.value.reduce((acc, q) => acc + (Number(q.file?.size) || 0), 0),
);
const remainingQuotaBytes = computed(() =>
    Math.max(0, Number(quotaData.value?.remaining_bytes ?? 104857600)),
);

function openUploadModal() {
    if (!props.unitSppg?.id) {
        showToast("error", "Akun belum terhubung ke Unit SPPG.");
        return;
    }
    if (quotaData.value?.is_limit_reached) {
        showToast(
            "error",
            `Kapasitas penyimpanan SPPG penuh: telah mencapai batas maksimal ${quotaData.value.max_mb} MB per SPPG. Hapus atau kompres aset lama terlebih dahulu.`,
        );
        return;
    }
    uploadCategory.value = currentTab.value || "logo";
    uploadVisibility.value = "private";
    uploadUsageSlots.value = [];
    uploadDescription.value = "";
    clearUploadQueue();
    uploadError.value = "";
    uploadProgressPct.value = 0;
    isUploadModalOpen.value = true;
}

function closeUploadModal() {
    if (isUploadingAsset.value) return;
    isUploadModalOpen.value = false;
    isDraggingOver.value = false;
    clearUploadQueue();
    uploadError.value = "";
}

function clearUploadQueue() {
    for (const q of uploadQueue.value) {
        if (q.previewUrl) URL.revokeObjectURL(q.previewUrl);
    }
    uploadQueue.value = [];
    pendingCompressQueue.value = [];
    if (uploadFileInputRef.value) uploadFileInputRef.value.value = "";
}

function appendReadyFileToQueue(file, ext, compressedFromText = "") {
    const isImage = IMAGE_EXTS.includes(ext);
    uploadQueue.value.push({
        id: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        file,
        title: stripExtension(file.name),
        extension: ext.toUpperCase(),
        sizeText: formatBytesClient(file.size),
        compressedFromText,
        isImage,
        previewUrl: isImage ? URL.createObjectURL(file) : null,
    });
}

function validateAndAppendFiles(fileList) {
    uploadError.value = "";
    const incoming = Array.from(fileList || []);
    if (!incoming.length) return;

    const rejected = [];
    let runningQueueBytes = queuedBytesTotal.value;

    for (const file of incoming) {
        const totalSelectedCount = uploadQueue.value.length + pendingCompressQueue.value.length;
        if (totalSelectedCount >= MAX_BATCH_FILES) {
            rejected.push(`${file.name} (maksimal ${MAX_BATCH_FILES} berkas per unggahan)`);
            continue;
        }
        const ext = (file.name.split(".").pop() || "").toLowerCase();
        if (!ALLOWED_EXTS.includes(ext)) {
            rejected.push(`${file.name} (format .${ext} tidak didukung)`);
            continue;
        }
        if (file.size <= 0) {
            rejected.push(`${file.name} (berkas kosong / rusak)`);
            continue;
        }

        const isImage = IMAGE_EXTS.includes(ext);
        const maxBytes = isImage ? MAX_IMAGE_BYTES : MAX_PDF_BYTES;
        const maxLabel = isImage ? "100 KB" : "5 MB";

        if (file.size > maxBytes) {
            const dupPending = pendingCompressQueue.value.some(
                (p) => p.file.name === file.name && p.file.size === file.size,
            );
            if (!dupPending) {
                pendingCompressQueue.value.push({
                    id: `cmp_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
                    file,
                    isImage,
                    extension: ext.toUpperCase(),
                    sizeText: formatBytesClient(file.size),
                    maxBytes,
                    maxLabel,
                    error: "",
                    isCompressing: false,
                });
            }
            continue;
        }

        if (runningQueueBytes + file.size > remainingQuotaBytes.value) {
            rejected.push(`${file.name} (melebihi sisa kapasitas 100 MB per SPPG)`);
            continue;
        }

        const isDuplicate = uploadQueue.value.some(
            (q) => q.file.name === file.name && q.file.size === file.size,
        );
        if (isDuplicate) continue;

        runningQueueBytes += file.size;
        appendReadyFileToQueue(file, ext);
    }

    if (rejected.length > 0) {
        uploadError.value =
            "Sebagian berkas ditolak validasi: " + rejected.slice(0, 4).join("; ") + (rejected.length > 4 ? ` (+${rejected.length - 4} lainnya)` : "");
    }
}

async function compressPendingQueueItem(pendingItem) {
    if (!pendingItem || pendingItem.isCompressing) return;
    pendingItem.isCompressing = true;
    pendingItem.error = "";
    uploadError.value = "";
    try {
        const res = await compressAssetFileToMaxBytes(pendingItem.file);
        if (res.file.size > pendingItem.maxBytes) {
            pendingItem.error = `Ukuran hasil (${formatBytesClient(res.file.size)}) masih melebihi batas ${pendingItem.maxLabel}.`;
            return;
        }
        if (queuedBytesTotal.value + res.file.size > remainingQuotaBytes.value) {
            pendingItem.error = "Ukuran hasil melebihi sisa kapasitas 100 MB per SPPG.";
            return;
        }
        const outExt = (res.file.name.split(".").pop() || pendingItem.extension).toLowerCase();
        appendReadyFileToQueue(res.file, outExt, pendingItem.sizeText);
        pendingCompressQueue.value = pendingCompressQueue.value.filter((p) => p.id !== pendingItem.id);
    } catch (err) {
        pendingItem.error = err?.message || "Gagal mengompres berkas secara otomatis.";
    } finally {
        pendingItem.isCompressing = false;
    }
}

async function compressAllPendingQueue() {
    if (isCompressingUploadQueue.value || !pendingCompressQueue.value.length) return;
    isCompressingUploadQueue.value = true;
    try {
        const snapshot = [...pendingCompressQueue.value];
        for (const item of snapshot) {
            await compressPendingQueueItem(item);
        }
    } finally {
        isCompressingUploadQueue.value = false;
    }
}

function dismissPendingCompressItem(id) {
    pendingCompressQueue.value = pendingCompressQueue.value.filter((p) => p.id !== id);
}

function onUploadFileSelect(event) {
    validateAndAppendFiles(event.target.files);
    if (uploadFileInputRef.value) uploadFileInputRef.value.value = "";
}

function onUploadDrop(event) {
    isDraggingOver.value = false;
    validateAndAppendFiles(event.dataTransfer?.files);
}

function removeFromQueue(idx) {
    const removed = uploadQueue.value.splice(idx, 1)[0];
    if (removed?.previewUrl) URL.revokeObjectURL(removed.previewUrl);
}

const hasInvalidQueueTitle = computed(() =>
    uploadQueue.value.some((q) => !String(q.title || "").trim()),
);

function submitUploadModal() {
    uploadError.value = "";
    if (!uploadCategory.value) {
        uploadError.value = "Kategori aset wajib dipilih.";
        return;
    }
    if (uploadQueue.value.length === 0) {
        uploadError.value = "Pilih minimal satu berkas aset untuk diunggah.";
        return;
    }
    if (hasInvalidQueueTitle.value) {
        uploadError.value = "Judul tampilan tiap berkas tidak boleh kosong.";
        return;
    }

    isUploadingAsset.value = true;
    uploadProgressPct.value = 0;

    const fd = new FormData();
    fd.append("category", uploadCategory.value);
    fd.append("visibility", uploadVisibility.value || "private");
    if (uploadCategory.value === "logo") {
        uploadUsageSlots.value.forEach((slotKey, idx) => {
            fd.append(`usage_slots[${idx}]`, slotKey);
        });
    }
    if (uploadDescription.value.trim()) {
        fd.append("description", uploadDescription.value.trim());
    }
    uploadQueue.value.forEach((item, idx) => {
        fd.append(`files[${idx}]`, item.file);
        fd.append(`titles[${idx}]`, item.title.trim());
    });

    router.post(route("aset-digital.upload"), fd, {
        forceFormData: true,
        preserveScroll: true,
        onProgress: (progress) => {
            if (progress?.percentage !== undefined) {
                uploadProgressPct.value = progress.percentage;
            }
        },
        onSuccess: () => {
            const targetCat = uploadCategory.value;
            isUploadingAsset.value = false;
            closeUploadModal();
            if (targetCat && targetCat !== currentTab.value) {
                switchTab(targetCat);
            }
        },
        onError: (errors) => {
            isUploadingAsset.value = false;
            const firstErr = Object.values(errors || {})[0];
            uploadError.value = Array.isArray(firstErr) ? firstErr[0] : (firstErr || "Gagal mengunggah aset. Periksa validasi berkas.");
        },
        onFinish: () => {
            isUploadingAsset.value = false;
        },
    });
}

// ─── MODAL 2: EDIT METADATA & PINDAH KATEGORI ───────────────────────────────
const isEditModalOpen = ref(false);
const editingItem = ref(null);
const editForm = ref({
    title: "",
    category: "logo",
    visibility: "private",
    description: "",
    usage_slots: [],
});
const editError = ref("");
const isSavingEdit = ref(false);

function openEditModal(item) {
    if (!item?.uuid || item.is_readonly || !item.is_tenant_owned) return;
    editingItem.value = item;
    editForm.value = {
        title: item.title || "",
        category: item.category || currentTab.value || "logo",
        visibility: item.visibility === "public" ? "public" : "private",
        description: item.description || "",
        usage_slots: Array.isArray(item.usage_slots) ? [...item.usage_slots] : [],
    };
    editError.value = "";
    isEditModalOpen.value = true;
}

function closeEditModal() {
    if (isSavingEdit.value) return;
    isEditModalOpen.value = false;
    editingItem.value = null;
    editError.value = "";
}

function submitEditModal() {
    if (!editingItem.value?.uuid) return;
    editError.value = "";

    const trimmedTitle = String(editForm.value.title || "").trim();
    if (!trimmedTitle) {
        editError.value = "Judul aset wajib diisi.";
        return;
    }
    if (trimmedTitle.length > 160) {
        editError.value = "Judul aset maksimal 160 karakter.";
        return;
    }
    if (String(editForm.value.description || "").length > 500) {
        editError.value = "Keterangan maksimal 500 karakter.";
        return;
    }

    isSavingEdit.value = true;
    const targetCategory = editForm.value.category;

    router.patch(
        route("aset-digital.update-item", { uuid: editingItem.value.uuid }),
        {
            title: trimmedTitle,
            category: targetCategory,
            visibility: editForm.value.visibility === "public" ? "public" : "private",
            description: String(editForm.value.description || "").trim(),
            usage_slots: targetCategory === "logo" ? editForm.value.usage_slots : [],
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isSavingEdit.value = false;
                closeEditModal();
                if (selectedPreviewItem.value?.uuid === editingItem.value?.uuid) {
                    selectedPreviewItem.value = null;
                }
                if (targetCategory && targetCategory !== currentTab.value) {
                    switchTab(targetCategory);
                }
            },
            onError: (errors) => {
                isSavingEdit.value = false;
                const firstErr = Object.values(errors || {})[0];
                editError.value = Array.isArray(firstErr) ? firstErr[0] : (firstErr || "Gagal memperbarui aset.");
            },
        },
    );
}

// ─── MODAL 3: PRATINJAU LIGHTBOX ──────────────────────────────────────────
const selectedPreviewItem = ref(null);

function openPreview(item) {
    selectedPreviewItem.value = item;
    isPreviewPdfLoading.value = Boolean(item?.is_pdf);
}

function closePreview() {
    selectedPreviewItem.value = null;
    isPreviewPdfLoading.value = false;
}

function openEditFromPreview() {
    const item = selectedPreviewItem.value;
    closePreview();
    if (item) openEditModal(item);
}

function openDeleteFromPreview() {
    const item = selectedPreviewItem.value;
    closePreview();
    if (item) openDeleteModal(item);
}

// ─── MODAL 4: KONFIRMASI HAPUS ASET ────────────────────────────────────────
const isDeleteModalOpen = ref(false);
const itemToDelete = ref(null);
const isDeletingAsset = ref(false);

function openDeleteModal(item) {
    if (!item?.uuid || item.is_readonly || !item.is_tenant_owned) return;
    itemToDelete.value = item;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal() {
    if (isDeletingAsset.value) return;
    isDeleteModalOpen.value = false;
    itemToDelete.value = null;
}

function confirmDeleteAsset() {
    if (!itemToDelete.value?.uuid || isDeletingAsset.value) return;
    isDeletingAsset.value = true;
    router.delete(route("aset-digital.destroy-item", { uuid: itemToDelete.value.uuid }), {
        preserveScroll: true,
        onSuccess: () => {
            isDeletingAsset.value = false;
            closeDeleteModal();
        },
        onError: () => {
            isDeletingAsset.value = false;
            showToast("error", "Gagal menghapus aset unit.");
        },
    });
}

// ─── MODAL 5: SLOT PENUGASAN LOGO EKSPOR DOKUMEN & LABEL ───────────────────
const isSlotModalOpen = ref(false);
const activeSlotMeta = ref(null);
const slotModalMode = ref("pick"); // 'pick' | 'upload'
const slotSelectedChoice = ref(null); // { type: 'tenant'|'global', value: uuid|filename }
const slotUploadFile = ref(null);
const slotUploadPreviewUrl = ref(null);
const slotUploadTitle = ref("");
const slotUploadVisibility = ref("private");
const slotModalError = ref("");
const isSavingSlot = ref(false);
const slotUploadInputRef = ref(null);

function slotShortLabel(slotKey) {
    return props.logoSlotsMeta.find((s) => s.key === slotKey)?.short_label || slotKey;
}

function toggleUsageSlot(listRef, slotKey) {
    const idx = listRef.indexOf(slotKey);
    if (idx >= 0) {
        listRef.splice(idx, 1);
    } else {
        listRef.push(slotKey);
    }
}

const selectableLogoChoices = computed(() => {
    const imgs = (logosData.value || []).filter((item) => item.is_image);
    const privs = imgs.filter((i) => i.is_tenant_owned && !i.is_public);
    const pubUnit = imgs.filter((i) => i.is_tenant_owned && i.is_public);
    const pubGlobal = imgs.filter((i) => !i.is_tenant_owned || i.is_global);
    return { privs, pubUnit, pubGlobal };
});

function openSlotModal(slotMeta, initialMode = "pick") {
    if (!props.unitSppg?.id) {
        showToast("error", "Akun belum terhubung ke Unit SPPG.");
        return;
    }
    activeSlotMeta.value = slotMeta;
    slotModalMode.value = initialMode;
    slotModalError.value = "";
    const cur = resolvedLogosData.value?.[slotMeta.key];
    if (cur?.file_uuid) {
        slotSelectedChoice.value = { type: "tenant", value: cur.file_uuid };
    } else if (cur?.global_filename) {
        slotSelectedChoice.value = { type: "global", value: cur.global_filename };
    } else {
        slotSelectedChoice.value = null;
    }
    clearSlotUploadFile();
    slotUploadTitle.value = "";
    slotUploadVisibility.value = "private";
    isSlotModalOpen.value = true;
}

function closeSlotModal() {
    if (isSavingSlot.value) return;
    isSlotModalOpen.value = false;
    activeSlotMeta.value = null;
    slotModalError.value = "";
    clearSlotUploadFile();
}

const pendingSlotOversized = ref(null);
const isCompressingSlotFile = ref(false);

function clearSlotUploadFile() {
    if (slotUploadPreviewUrl.value) {
        URL.revokeObjectURL(slotUploadPreviewUrl.value);
    }
    slotUploadFile.value = null;
    slotUploadPreviewUrl.value = null;
    pendingSlotOversized.value = null;
    if (slotUploadInputRef.value) slotUploadInputRef.value.value = "";
}

function onSlotUploadFileChange(e) {
    slotModalError.value = "";
    const file = e.target?.files?.[0];
    if (!file) return;
    const ext = (file.name.split(".").pop() || "").toLowerCase();
    if (!IMAGE_EXTS.includes(ext)) {
        slotModalError.value = "Logo slot harus berupa gambar (PNG, JPG, JPEG, WEBP, atau SVG).";
        return;
    }
    if (file.size > MAX_IMAGE_BYTES) {
        clearSlotUploadFile();
        pendingSlotOversized.value = {
            file,
            name: file.name,
            sizeText: formatBytesClient(file.size),
            error: "",
        };
        if (slotUploadInputRef.value) slotUploadInputRef.value.value = "";
        return;
    }
    if (file.size > remainingQuotaBytes.value) {
        slotModalError.value = `Ukuran berkas melebihi sisa kapasitas Aset Digital (${quotaData.value?.remaining_mb} MB tersisa dari batas 100 MB).`;
        return;
    }
    clearSlotUploadFile();
    slotUploadFile.value = file;
    slotUploadPreviewUrl.value = URL.createObjectURL(file);
    if (!slotUploadTitle.value.trim()) {
        slotUploadTitle.value = `${activeSlotMeta.value?.short_label || "Logo"} - ${stripExtension(file.name)}`;
    }
}

async function compressPendingSlotFile() {
    if (!pendingSlotOversized.value?.file || isCompressingSlotFile.value) return;
    isCompressingSlotFile.value = true;
    pendingSlotOversized.value.error = "";
    slotModalError.value = "";
    try {
        const res = await compressImageToMaxBytes(pendingSlotOversized.value.file, MAX_IMAGE_BYTES);
        if (res.file.size > MAX_IMAGE_BYTES) {
            pendingSlotOversized.value.error = `Hasil kompresi (${formatBytesClient(res.file.size)}) masih melebihi batas 100 KB.`;
            return;
        }
        if (res.file.size > remainingQuotaBytes.value) {
            pendingSlotOversized.value.error = `Ukuran hasil melebihi sisa kapasitas Aset Digital (${quotaData.value?.remaining_mb} MB tersisa dari 100 MB).`;
            return;
        }
        const compressedFile = res.file;
        pendingSlotOversized.value = null;
        slotUploadFile.value = compressedFile;
        slotUploadPreviewUrl.value = URL.createObjectURL(compressedFile);
        if (!slotUploadTitle.value.trim()) {
            slotUploadTitle.value = `${activeSlotMeta.value?.short_label || "Logo"} - ${stripExtension(compressedFile.name)}`;
        }
    } catch (err) {
        pendingSlotOversized.value.error = err?.message || "Gagal mengompres gambar logo secara otomatis.";
    } finally {
        isCompressingSlotFile.value = false;
    }
}

function submitSlotModal() {
    if (!activeSlotMeta.value?.key || isSavingSlot.value) return;
    slotModalError.value = "";

    const fd = new FormData();
    fd.append("slot", activeSlotMeta.value.key);

    if (slotModalMode.value === "upload") {
        if (!slotUploadFile.value) {
            slotModalError.value = "Pilih berkas gambar logo terlebih dahulu.";
            return;
        }
        fd.append("mode", "upload");
        fd.append("file", slotUploadFile.value);
        fd.append("visibility", slotUploadVisibility.value || "private");
        if (slotUploadTitle.value.trim()) {
            fd.append("title", slotUploadTitle.value.trim());
        }
    } else {
        if (!slotSelectedChoice.value) {
            slotModalError.value = "Pilih salah satu logo dari koleksi terlebih dahulu.";
            return;
        }
        fd.append("mode", slotSelectedChoice.value.type);
        if (slotSelectedChoice.value.type === "tenant") {
            fd.append("file_uuid", slotSelectedChoice.value.value);
        } else {
            fd.append("global_filename", slotSelectedChoice.value.value);
        }
    }

    isSavingSlot.value = true;
    router.post(route("aset-digital.save-logo-slot"), fd, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            isSavingSlot.value = false;
            closeSlotModal();
        },
        onError: (errors) => {
            isSavingSlot.value = false;
            const firstErr = Object.values(errors || {})[0];
            slotModalError.value = Array.isArray(firstErr) ? firstErr[0] : (firstErr || "Gagal menyimpan slot logo.");
        },
        onFinish: () => {
            isSavingSlot.value = false;
        },
    });
}

function resetLogoSlotToDefault(slotKey) {
    if (!slotKey || isSavingSlot.value) return;
    isSavingSlot.value = true;
    router.delete(route("aset-digital.reset-logo-slot", { slot: slotKey }), {
        preserveScroll: true,
        onSuccess: () => {
            isSavingSlot.value = false;
        },
        onError: () => {
            isSavingSlot.value = false;
            showToast("error", "Gagal mereset slot logo ke default.");
        },
        onFinish: () => {
            isSavingSlot.value = false;
        },
    });
}

// ─── KEYBOARD & SCROLL LOCK ────────────────────────────────────────────────
const anyModalOpen = computed(
    () =>
        Boolean(selectedPreviewItem.value) ||
        isUploadModalOpen.value ||
        isEditModalOpen.value ||
        isDeleteModalOpen.value ||
        isSlotModalOpen.value,
);

watch(anyModalOpen, (open) => {
    document.body.style.overflow = open ? "hidden" : "";
});

function handleKeydown(e) {
    if (e.key !== "Escape") return;
    if (isSlotModalOpen.value) closeSlotModal();
    else if (isDeleteModalOpen.value) closeDeleteModal();
    else if (isEditModalOpen.value) closeEditModal();
    else if (isUploadModalOpen.value) closeUploadModal();
    else if (selectedPreviewItem.value) closePreview();
}

onMounted(() => {
    window.addEventListener("keydown", handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener("keydown", handleKeydown);
    document.body.style.overflow = "";
    clearUploadQueue();
    clearSlotUploadFile();
    if (toastTimer) clearTimeout(toastTimer);
    if (copyResetTimer) clearTimeout(copyResetTimer);
});

const pageTitle = computed(() => {
    const lbl = categoryLabel(currentTab.value);
    return lbl ? `${lbl} - Aset Digital - SIPEGE` : "Aset Digital - SIPEGE";
});
</script>

<template>
    <AppLayout
        title="Aset Digital SPPG"
        subtitle="Repositori aset visual khusus milik SPPG: Logo, Denah, Struktur, Plang Ruangan, Poster, dan Lainnya"
        :user="$page.props.auth?.user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <div class="space-y-5">
            <!-- Toast Feedback -->
            <div
                v-if="toastFeedback"
                :class="[
                    'p-3.5 rounded-xl border text-xs font-semibold flex items-center justify-between gap-3 shadow-xs',
                    toastFeedback.type === 'error'
                        ? 'bg-rose-50 border-rose-200 text-rose-800'
                        : 'bg-emerald-50 border-emerald-200 text-emerald-800',
                ]"
            >
                <div class="flex items-center gap-2">
                    <AlertTriangle v-if="toastFeedback.type === 'error'" class="h-4 w-4 text-rose-600 shrink-0" />
                    <CheckCircle2 v-else class="h-4 w-4 text-emerald-600 shrink-0" />
                    <span>{{ toastFeedback.message }}</span>
                </div>
                <button type="button" @click="toastFeedback = null" aria-label="Tutup notifikasi" class="opacity-70 hover:opacity-100 cursor-pointer">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <Deferred data="asetData">
                <template #fallback>
                    <AsetDigitalSkeleton
                        :view-mode="viewMode"
                        :is-logo-tab="currentTab === 'logo'"
                        :slot-count="logoSlotsMeta.length || 5"
                    />
                </template>

                <AsetDigitalSkeleton
                    v-if="isRefreshingAset"
                    :view-mode="viewMode"
                    :is-logo-tab="currentTab === 'logo'"
                    :slot-count="logoSlotsMeta.length || 5"
                />

                <div v-else class="space-y-5">
            <!-- ─── 1. HERO HEADER BANNER ────────────────────────────────────────── -->
            <div
                class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4 relative overflow-hidden"
            >
                <div class="space-y-2 max-w-2xl">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-primary/10 text-primary text-[11px] font-bold border border-primary/20">
                            <Layers class="w-3.5 h-3.5" />
                            <span>Aset Digital Terisolasi Per SPPG</span>
                        </span>
                        <span
                            v-if="unitSppg?.id"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200"
                        >
                            <Building2 class="w-3.5 h-3.5 text-indigo-600" />
                            <span>{{ unitSppg.nama }}</span>
                            <span v-if="unitSppg.id_sppg" class="font-mono text-indigo-700">({{ unitSppg.id_sppg }})</span>
                        </span>
                    </div>
                    <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
                        <h1 class="text-xl sm:text-2xl font-black tracking-tight text-slate-900">
                            Aset Digital SPPG
                        </h1>
                        <span class="text-xs px-2.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">
                            {{ statsData.total_all || 0 }} Berkas Milik SPPG
                        </span>
                        <span class="inline-flex items-center gap-1 text-[11px] px-2.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">
                            <Globe class="w-3 h-3" />
                            <span>{{ statsData.total_public || 0 }} Publik</span>
                        </span>
                        <span class="inline-flex items-center gap-1 text-[11px] px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-700 font-bold border border-amber-200">
                            <Lock class="w-3 h-3" />
                            <span>{{ statsData.total_private || 0 }} Pribadi</span>
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                        Setiap SPPG memiliki koleksi aset digital tersendiri (Logo, Denah, Struktur, Plang Ruangan, Poster, dan Lainnya) yang tersimpan otomatis sebagai berkas <strong>Pribadi</strong> SPPG, terpisah dari SPPG lain, sementara Logo bawaan sistem tersedia sebagai aset <strong>Publik</strong>.
                    </p>
                </div>

                <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
                    <button
                        type="button"
                        @click="openUploadModal"
                        :disabled="!unitSppg?.id || quotaData.is_limit_reached"
                        :title="quotaData.is_limit_reached ? 'Kapasitas Aset Digital penuh (100 MB). Hapus atau kompres berkas lama terlebih dahulu.' : 'Unggah aset digital baru'"
                        class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <UploadCloud class="w-4 h-4" />
                        <span>{{ quotaData.is_limit_reached ? 'Kapasitas Penuh' : 'Unggah Aset' }}</span>
                    </button>

                    <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80">
                        <button
                            type="button"
                            @click="viewMode = 'grid'"
                            :class="[
                                'p-2 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer',
                                viewMode === 'grid'
                                    ? 'bg-white text-primary shadow-xs font-bold'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                            title="Tampilan Grid Galeri"
                        >
                            <LayoutGrid class="w-4 h-4" />
                            <span class="hidden sm:inline">Grid</span>
                        </button>

                        <button
                            type="button"
                            @click="viewMode = 'list'"
                            :class="[
                                'p-2 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer',
                                viewMode === 'list'
                                    ? 'bg-white text-primary shadow-xs font-bold'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                            title="Tampilan Daftar Tabel"
                        >
                            <List class="w-4 h-4" />
                            <span class="hidden sm:inline">List</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ─── 1B. PANEL INDIKATOR KUOTA PENYIMPANAN ASET SPPG (UNLIMITED FILE / 100 MB) ─ -->
            <div
                :class="[
                    'p-4 rounded-2xl border shadow-2xs space-y-3',
                    quotaData.is_limit_reached
                        ? 'bg-rose-50/90 border-rose-200'
                        : 'bg-white border-slate-200/80',
                ]"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2 flex-wrap text-xs font-extrabold text-slate-800">
                        <HardDrive class="w-4 h-4 text-primary shrink-0" />
                        <span>Kuota Penyimpanan SPPG</span>
                        <span class="px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                            File Unlimited | Maks. {{ quotaData.max_mb }} MB per SPPG
                        </span>
                        <span class="px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            Gambar <= 100 KB | PDF <= 5 MB
                        </span>
                        <span
                            :class="[
                                'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border',
                                quotaData.is_cloud_active
                                    ? 'bg-sky-50 text-sky-700 border-sky-200'
                                    : 'bg-slate-100 text-slate-600 border-slate-200',
                            ]"
                            :title="quotaData.storage_bucket ? `Bucket: ${quotaData.storage_bucket}` : 'Penyimpanan Aktif'"
                        >
                            <Cloud class="w-3 h-3 shrink-0" />
                            <span>{{ quotaData.storage_provider || 'Cloudflare R2' }}</span>
                        </span>
                    </div>
                    <span
                        v-if="quotaData.is_limit_reached"
                        class="inline-flex items-center gap-1 text-[11px] font-extrabold text-rose-700"
                    >
                        <AlertTriangle class="w-3.5 h-3.5 shrink-0" />
                        <span>
                            Kapasitas tercapai ({{ quotaData.max_mb }} MB Penuh) - hapus atau kompres berkas lama untuk mengunggah baru
                        </span>
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                    <!-- Ringkasan Jumlah File (Unlimited) -->
                    <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1.5 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">Jumlah Berkas Pribadi</span>
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-black text-slate-900">
                                    {{ quotaData.used_files }} File
                                </span>
                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold">
                                    Unlimited
                                </span>
                            </div>
                        </div>
                        <p class="text-[10.5px] text-slate-600">
                            Mencakup berkas Aset Digital dan unggahan dari fitur lainnya. Jumlah file tidak dibatasi, hanya mengikuti batas kapasitas penyimpanan.
                        </p>
                    </div>

                    <!-- Limit Ukuran Penyimpanan -->
                    <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">Kapasitas Penyimpanan</span>
                            <span class="font-mono font-black" :class="quotaData.is_size_limit_reached ? 'text-rose-600' : 'text-slate-900'">
                                {{ quotaData.used_mb }} MB / {{ quotaData.max_mb }} MB
                            </span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                :class="quotaData.is_size_limit_reached ? 'bg-rose-500' : (quotaData.size_percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500')"
                                :style="{ width: `${quotaData.size_percent}%` }"
                            ></div>
                        </div>
                        <p class="text-[10.5px] text-slate-600">
                            Tersisa <strong>{{ quotaData.remaining_mb }} MB</strong> lagi
                        </p>
                    </div>
                </div>
            </div>

            <!-- ─── 1C. BANNER KOMPRESI BERKAS TERLANJUR MELEBIHI BATAS ────────── -->
            <div
                v-if="oversizedTenantAssets.length > 0 || bulkCompressProgress.active"
                class="p-4 rounded-2xl bg-amber-50/90 border border-amber-200 shadow-2xs space-y-3"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-2.5 text-xs text-amber-950">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700 border border-amber-200 shrink-0">
                            <Minimize2 class="w-4 h-4" />
                        </div>
                        <div class="space-y-0.5">
                            <p class="font-extrabold">
                                {{ oversizedTenantAssets.length }} Berkas Aset SPPG Melebihi Batas Ukuran Baru
                            </p>
                            <p class="text-[11px] text-amber-800">
                                Ketentuan baru membatasi <strong>Gambar maks. 100 KB</strong> dan <strong>PDF maks. 5 MB</strong>.
                                Anda dapat langsung mengompres berkas lama tanpa kehilangan riwayat atau menimpa ulang secara manual.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <button
                            type="button"
                            :disabled="bulkCompressProgress.active"
                            @click="focusOversizedFilter"
                            class="px-3 py-2 rounded-xl border border-amber-300 bg-white hover:bg-amber-100/60 text-amber-900 font-bold text-xs cursor-pointer transition disabled:opacity-50"
                        >
                            Lihat Berkas ({{ oversizedTenantAssets.length }})
                        </button>
                        <button
                            type="button"
                            :disabled="bulkCompressProgress.active"
                            @click="compressAllExistingOversizedAssets"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shadow-2xs cursor-pointer transition disabled:opacity-60"
                        >
                            <Loader2 v-if="bulkCompressProgress.active" class="w-3.5 h-3.5 animate-spin" />
                            <Minimize2 v-else class="w-3.5 h-3.5" />
                            <span>
                                {{
                                    bulkCompressProgress.active
                                        ? `Mengompres (${bulkCompressProgress.done}/${bulkCompressProgress.total})...`
                                        : `Kompres Semua (${oversizedTenantAssets.length})`
                                }}
                            </span>
                        </button>
                    </div>
                </div>

                <div v-if="bulkCompressProgress.active" class="space-y-1.5 pt-1">
                    <div class="flex items-center justify-between text-[11px] font-semibold text-amber-900">
                        <span class="truncate max-w-md">Memproses: {{ bulkCompressProgress.currentTitle }}</span>
                        <span class="font-mono">{{ bulkCompressProgress.done }} / {{ bulkCompressProgress.total }}</span>
                    </div>
                    <div class="w-full h-2 rounded-full bg-amber-200/70 overflow-hidden">
                        <div
                            class="h-full bg-amber-600 rounded-full transition-all duration-200"
                            :style="{
                                width: `${bulkCompressProgress.total > 0 ? Math.round((bulkCompressProgress.done / bulkCompressProgress.total) * 100) : 0}%`,
                            }"
                        ></div>
                    </div>
                </div>
            </div>

            <!-- ─── 2. SUB-MENU TABS ─────────────────────────────────────────────── -->
            <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none">
                <button
                    v-for="tab in typeTabs"
                    :key="tab.id"
                    type="button"
                    @click="switchTab(tab.id)"
                    :class="[
                        'px-4 py-2.5 rounded-xl font-bold text-xs sm:text-sm whitespace-nowrap transition-all duration-150 flex items-center gap-2 cursor-pointer border shadow-2xs',
                        currentTab === tab.id
                            ? 'bg-primary text-white border-primary shadow-sm shadow-primary/25'
                            : 'bg-white text-slate-600 border-slate-200/80 hover:bg-slate-50 hover:text-slate-900',
                    ]"
                >
                    <component :is="tab.icon" class="w-4 h-4 shrink-0" />
                    <span>{{ tab.label }}</span>
                    <span
                        :class="[
                            'px-2 py-0.5 text-[11px] font-extrabold rounded-md',
                            currentTab === tab.id
                                ? 'bg-white/20 text-white'
                                : 'bg-slate-100 text-slate-600 border border-slate-200',
                        ]"
                    >
                        {{ tab.count }}
                    </span>
                    <span
                        v-if="tab.id === 'logo' && !slotComplianceSummary.allRequiredReady"
                        class="inline-flex items-center gap-1 px-2 py-0.5 text-[10.5px] font-extrabold rounded-md bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                        :title="`${slotComplianceSummary.missingRequired.length} slot logo wajib ekspor belum diisi`"
                    >
                        <AlertTriangle class="w-3 h-3 text-rose-600" />
                        <span>{{ slotComplianceSummary.missingRequired.length }} Belum Diisi</span>
                    </span>
                </button>
            </div>

            <!-- ─── 3. METRIC CARDS ───────────────────────────────────────────────── -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4">
                <button
                    type="button"
                    @click="switchTab('logo')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'logo'
                            ? 'bg-blue-50/70 border-blue-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Logo</span>
                        <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100">
                            <ImageIcon class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_logo || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Logo milik SPPG</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchTab('denah')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'denah'
                            ? 'bg-emerald-50/70 border-emerald-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Denah</span>
                        <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-100">
                            <MapIcon class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_denah || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Layout dapur</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchTab('struktur')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'struktur'
                            ? 'bg-indigo-50/70 border-indigo-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Struktur</span>
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center border border-indigo-100">
                            <Network class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_struktur || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Bagan organisasi</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchTab('plang-ruangan')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'plang-ruangan'
                            ? 'bg-amber-50/70 border-amber-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Plang Ruangan</span>
                        <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100">
                            <Signpost class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_plang || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Signage ruangan</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchTab('poster')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'poster'
                            ? 'bg-purple-50/70 border-purple-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Poster</span>
                        <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center border border-purple-100">
                            <FileImage class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_poster || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Poster &amp; SOP</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchTab('lainnya')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        currentTab === 'lainnya'
                            ? 'bg-teal-50/70 border-teal-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Lainnya</span>
                        <div class="w-8 h-8 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center border border-teal-100">
                            <FolderOpen class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl sm:text-2xl font-black text-slate-900">{{ statsData.total_lainnya || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Berkas lainnya</p>
                    </div>
                </button>
            </div>

            <!-- ─── 3B. SLOT KHUSUS LOGO EKSPOR DOKUMEN, KOP, LABEL & TAMPILAN WEB (TAB LOGO) ───── -->
            <div
                v-if="currentTab === 'logo' && logoSlotsMeta.length > 0"
                :class="[
                    'bg-white rounded-2xl border shadow-2xs p-4 sm:p-5 space-y-4',
                    slotComplianceSummary.allRequiredReady
                        ? 'border-indigo-200/80'
                        : 'border-rose-300 ring-1 ring-rose-200/70',
                ]"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600 border border-indigo-100">
                                <Stamp class="w-4 h-4" />
                            </span>
                            <h2 class="text-sm sm:text-base font-extrabold text-slate-900">
                                Penempatan Logo untuk Ekspor Dokumen, Kop, Kuitansi, Tampilan Web &amp; Label
                            </h2>
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-bold border',
                                    slotComplianceSummary.allRequiredReady
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : 'bg-rose-50 text-rose-700 border-rose-200',
                                ]"
                            >
                                {{ slotComplianceSummary.filled }} / {{ slotComplianceSummary.total }} Slot Terisi
                            </span>
                        </div>
                        <p class="text-[11px] sm:text-xs text-slate-600">
                            Pilih logo dari koleksi (<strong class="text-emerald-700">Publik</strong> / <strong class="text-amber-700">Pribadi</strong>) atau unggah logo baru (otomatis menjadi aset <strong class="text-amber-700">Pribadi</strong> SPPG). Bila slot ekspor belum diisi, akan tampil konfirmasi sebelum unduhan dan hasil dokumen tetap bersih/clear tanpa logo.
                        </p>
                    </div>
                </div>

                <!-- Peringatan apabila ada slot logo ekspor yang belum diisi -->
                <div
                    v-if="!slotComplianceSummary.allRequiredReady"
                    class="rounded-xl bg-amber-50 border border-amber-200 p-3 flex items-start gap-2.5 text-amber-900"
                >
                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <div class="text-[11px] sm:text-xs leading-relaxed">
                        <span class="font-bold">Logo Ekspor Belum Lengkap:</span>
                        Masih terdapat <strong>{{ slotComplianceSummary.missingRequired.length }} slot</strong> yang belum diisi ({{ slotComplianceSummary.missingRequired.map((m) => m.short_label).join(', ') }}). Saat unduh/ekspor, sistem akan menampilkan konfirmasi pilihan untuk mengisi logo dulu atau tetap unduh tanpa logo (kosong/clear).
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3.5">
                    <div
                        v-for="slotMeta in logoSlotsMeta"
                        :key="slotMeta.key"
                        :class="[
                            'rounded-xl border p-3.5 flex flex-col justify-between gap-3 transition',
                            resolvedLogosData?.[slotMeta.key]?.is_filled
                                ? 'border-slate-200 bg-slate-50/60'
                                : slotMeta.required_for_export !== false
                                    ? 'border-rose-300 bg-rose-50/40'
                                    : 'border-amber-200 bg-amber-50/30',
                        ]"
                    >
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-1.5">
                                <span class="text-[11px] font-extrabold text-slate-800 leading-tight">
                                    {{ slotMeta.label }}
                                </span>
                                <span
                                    v-if="resolvedLogosData?.[slotMeta.key]?.is_filled"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-bold border shrink-0',
                                        resolvedLogosData[slotMeta.key].source === 'private_tenant'
                                            ? 'bg-amber-50 text-amber-800 border-amber-200'
                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    ]"
                                >
                                    <Lock v-if="resolvedLogosData[slotMeta.key].source === 'private_tenant'" class="w-2.5 h-2.5" />
                                    <Globe v-else class="w-2.5 h-2.5" />
                                    <span>{{ resolvedLogosData[slotMeta.key].source === 'private_tenant' ? 'Terisi - Pribadi' : 'Terisi - Publik' }}</span>
                                </span>
                                <span
                                    v-else
                                    :class="[
                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-bold border shrink-0',
                                        slotMeta.required_for_export !== false
                                            ? 'bg-rose-100 text-rose-800 border-rose-300'
                                            : 'bg-amber-100 text-amber-800 border-amber-300',
                                    ]"
                                >
                                    <AlertTriangle class="w-2.5 h-2.5" />
                                    <span>{{ slotMeta.required_for_export !== false ? 'Wajib Diisi' : 'Opsional Web' }}</span>
                                </span>
                            </div>

                            <div class="flex items-center gap-2.5 p-2 rounded-lg bg-white border border-slate-200/80">
                                <div
                                    :class="[
                                        'w-11 h-11 rounded-lg flex items-center justify-center overflow-hidden shrink-0 relative',
                                        resolvedLogosData?.[slotMeta.key]?.is_filled
                                            ? 'bg-slate-50 border border-slate-200'
                                            : 'bg-rose-50/70 border border-dashed border-rose-300',
                                    ]"
                                >
                                    <div
                                        v-if="resolvedLogosData?.[slotMeta.key]?.is_filled && resolvedLogosData?.[slotMeta.key]?.url && isImagePending(resolvedLogosData[slotMeta.key].url)"
                                        class="absolute inset-0 bg-slate-200/80"
                                    ></div>
                                    <img
                                        v-if="resolvedLogosData?.[slotMeta.key]?.is_filled && resolvedLogosData?.[slotMeta.key]?.url"
                                        :ref="(el) => syncCachedImageEl(el, resolvedLogosData[slotMeta.key].url)"
                                        :src="resolvedLogosData[slotMeta.key].url"
                                        :alt="slotMeta.short_label"
                                        width="44"
                                        height="44"
                                        :class="[
                                            'max-h-full max-w-full object-contain transition-opacity duration-200',
                                            isImagePending(resolvedLogosData[slotMeta.key].url) ? 'opacity-0' : 'opacity-100',
                                        ]"
                                        @load="markImageLoaded(resolvedLogosData[slotMeta.key].url)"
                                        @error="(e) => { markImageError(resolvedLogosData[slotMeta.key].url); e.target.src = getPlaceholderLogoSvgDataUrl(slotMeta.key); }"
                                    />
                                    <AlertTriangle
                                        v-else-if="slotMeta.required_for_export !== false"
                                        class="w-5 h-5 text-rose-500"
                                    />
                                    <ImageIcon v-else class="w-5 h-5 text-amber-500" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div
                                        :class="[
                                            'text-xs font-bold truncate',
                                            resolvedLogosData?.[slotMeta.key]?.is_filled ? 'text-slate-900' : 'text-rose-700',
                                        ]"
                                        :title="resolvedLogosData?.[slotMeta.key]?.is_filled ? resolvedLogosData?.[slotMeta.key]?.title : 'Belum diisi'"
                                    >
                                        {{ resolvedLogosData?.[slotMeta.key]?.is_filled ? (resolvedLogosData?.[slotMeta.key]?.title || '-') : 'Belum Diisi' }}
                                    </div>
                                    <div class="text-[10px] font-mono text-slate-600 truncate" :title="resolvedLogosData?.[slotMeta.key]?.filename">
                                        {{ resolvedLogosData?.[slotMeta.key]?.is_filled ? (resolvedLogosData?.[slotMeta.key]?.filename || '-') : 'Pilih atau unggah logo' }}
                                    </div>
                                </div>
                            </div>

                            <p class="text-[10.5px] text-slate-600 leading-snug">
                                {{ slotMeta.description }}
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5 pt-2 border-t border-slate-200/70">
                            <button
                                type="button"
                                @click="openSlotModal(slotMeta, 'pick')"
                                class="flex-1 inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-[11px] font-bold transition cursor-pointer"
                            >
                                <CheckCircle2 class="w-3 h-3 text-indigo-600" />
                                <span>Pilih Logo</span>
                            </button>
                            <button
                                type="button"
                                @click="openSlotModal(slotMeta, 'upload')"
                                class="flex-1 inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold transition cursor-pointer"
                            >
                                <UploadCloud class="w-3 h-3" />
                                <span>Unggah</span>
                            </button>
                            <button
                                v-if="resolvedLogosData?.[slotMeta.key]?.is_custom || (slotMeta.key !== 'web_logo' && resolvedLogosData?.[slotMeta.key]?.is_filled)"
                                type="button"
                                :disabled="isSavingSlot"
                                @click="resetLogoSlotToDefault(slotMeta.key)"
                                aria-label="Reset logo slot ke bawaan"
                                class="p-1.5 rounded-lg bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-600 border border-slate-200 transition cursor-pointer disabled:opacity-50"
                                :title="slotMeta.key === 'web_logo' ? 'Kembalikan ke BGN_LOGO_MAIN.png' : 'Kosongkan slot ini'"
                            >
                                <RotateCcw class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─── 4. SEARCH & FILTER TOOLBAR ─────────────────────────────────────── -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full lg:w-auto">
                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500" />
                        <input
                            type="text"
                            v-model="searchQuery"
                            aria-label="Cari berkas aset digital"
                            :placeholder="`Cari berkas ${activeTabInfo.label.toLowerCase()}...`"
                            class="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Bersihkan pencarian"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700 cursor-pointer"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- Filter Flag Visibilitas -->
                    <div class="inline-flex items-center gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80 self-start sm:self-auto">
                        <button
                            type="button"
                            @click="visibilityFilter = 'all'"
                            :class="[
                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center gap-1.5',
                                visibilityFilter === 'all'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <span>Semua</span>
                            <span class="text-[10px] opacity-75">({{ tabVisibilityCounts.all }})</span>
                        </button>
                        <button
                            type="button"
                            @click="visibilityFilter = 'public'"
                            :class="[
                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center gap-1',
                                visibilityFilter === 'public'
                                    ? 'bg-emerald-600 text-white shadow-xs'
                                    : 'text-slate-600 hover:text-emerald-700',
                            ]"
                        >
                            <Globe class="w-3 h-3" />
                            <span>Publik</span>
                            <span class="text-[10px] opacity-80">({{ tabVisibilityCounts.public }})</span>
                        </button>
                        <button
                            type="button"
                            @click="visibilityFilter = 'private'"
                            :class="[
                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center gap-1',
                                visibilityFilter === 'private'
                                    ? 'bg-amber-600 text-white shadow-xs'
                                    : 'text-slate-600 hover:text-amber-700',
                            ]"
                        >
                            <Lock class="w-3 h-3" />
                            <span>Pribadi</span>
                            <span class="text-[10px] opacity-80">({{ tabVisibilityCounts.private }})</span>
                        </button>
                        <button
                            v-if="tabVisibilityCounts.oversized > 0 || visibilityFilter === 'oversized'"
                            type="button"
                            @click="visibilityFilter = 'oversized'"
                            :class="[
                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center gap-1',
                                visibilityFilter === 'oversized'
                                    ? 'bg-rose-600 text-white shadow-xs'
                                    : 'text-rose-700 hover:bg-rose-50',
                            ]"
                        >
                            <Minimize2 class="w-3 h-3" />
                            <span>Melebihi Batas</span>
                            <span class="text-[10px] opacity-80">({{ tabVisibilityCounts.oversized }})</span>
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-3 text-xs text-slate-500 w-full lg:w-auto justify-between lg:justify-end">
                    <span class="font-medium">
                        Menampilkan <strong>{{ currentItems.length }}</strong> dari <strong>{{ activeTabInfo.count }}</strong> berkas
                    </span>
                </div>
            </div>

            <!-- ─── 5. ASSET ITEMS GALLERY ─────────────────────────────────────────── -->
            <div>
                <!-- GRID VIEW -->
                <div
                    v-if="viewMode === 'grid' && currentItems.length > 0"
                    class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-5"
                >
                    <div
                        v-for="item in currentItems"
                        :key="item.id"
                        class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition-all duration-200 flex flex-col justify-between overflow-hidden group"
                    >
                        <!-- Visual Preview Area -->
                        <button
                            type="button"
                            aria-label="Pratinjau aset"
                            class="h-44 sm:h-48 w-full bg-slate-50 border-b border-slate-100 flex items-center justify-center p-3 relative overflow-hidden select-none cursor-pointer text-left"
                            @click="openPreview(item)"
                        >
                            <div
                                v-if="item.is_image"
                                class="absolute inset-0 opacity-[0.03] bg-[radial-gradient(#000_1px,transparent_1px)] [background-size:12px_12px]"
                            ></div>

                            <!-- Skeleton placeholder while image streams from R2 / cloud -->
                            <div
                                v-if="item.is_image && isImagePending(item.url)"
                                class="absolute inset-3 rounded-xl bg-slate-200/80 flex items-center justify-center"
                            >
                                <ImageIcon class="w-8 h-8 text-slate-400" />
                            </div>

                            <img
                                v-if="item.is_image"
                                :ref="(el) => syncCachedImageEl(el, item.url)"
                                :src="item.url"
                                :alt="item.title"
                                width="180"
                                height="180"
                                :class="[
                                    'max-h-full max-w-full object-contain mx-auto transition-all duration-300 group-hover:scale-105',
                                    isImagePending(item.url) ? 'opacity-0' : 'opacity-100',
                                ]"
                                loading="lazy"
                                @load="markImageLoaded(item.url)"
                                @error="markImageError(item.url)"
                            />

                            <div v-else-if="item.is_pdf" class="flex flex-col items-center justify-center text-rose-500 space-y-2">
                                <div class="w-14 h-14 rounded-2xl bg-rose-50 flex items-center justify-center border border-rose-100 shadow-2xs">
                                    <FileText class="w-8 h-8 text-rose-600" />
                                </div>
                                <span class="text-xs font-bold text-slate-700">Berkas Dokumen PDF</span>
                            </div>

                            <div v-else class="flex flex-col items-center justify-center text-slate-400 space-y-2">
                                <FileText class="w-12 h-12" />
                                <span class="text-xs font-semibold">{{ item.extension }}</span>
                            </div>

                            <div class="absolute inset-0 bg-slate-900/20 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                <span class="px-3 py-1.5 rounded-lg bg-white/95 text-slate-900 text-xs font-bold shadow-sm flex items-center gap-1">
                                    <Eye class="w-3.5 h-3.5" />
                                    <span>Pratinjau</span>
                                </span>
                            </div>

                            <!-- Flag Visibilitas (Global/Publik vs Pribadi Milik Unit) -->
                            <span
                                v-if="item.visibility === 'public' || !item.is_tenant_owned"
                                class="absolute top-2.5 left-2.5 z-10 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold border shadow-2xs bg-emerald-50 text-emerald-700 border-emerald-200"
                                :title="!item.is_tenant_owned ? 'Aset Publik Global (hanya dapat dilihat dan diunduh)' : 'Aset Publik SPPG'"
                            >
                                <Globe class="w-3 h-3" />
                                <span>Publik</span>
                            </span>
                            <span
                                v-else
                                class="absolute top-2.5 left-2.5 z-10 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold border shadow-2xs bg-amber-50 text-amber-800 border-amber-200"
                                title="Aset Pribadi SPPG"
                            >
                                <Lock class="w-3 h-3" />
                                <span>Pribadi</span>
                            </span>

                            <span class="absolute top-2.5 right-2.5 px-2 py-0.5 rounded-md bg-white text-slate-700 text-[10px] font-extrabold border border-slate-200/80 shadow-2xs">
                                {{ item.extension }}
                            </span>
                        </button>

                        <!-- Card Info & Actions -->
                        <div class="p-4 space-y-3 flex-1 flex flex-col justify-between">
                            <div class="space-y-1">
                                <div v-if="item.is_external_source || item.is_oversized" class="flex flex-wrap gap-1 mb-1">
                                    <span
                                        v-if="item.is_external_source && item.source_label"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[9.5px] font-extrabold"
                                        :title="item.description || item.source_label"
                                    >
                                        <Layers class="w-2.5 h-2.5 shrink-0" />
                                        <span>{{ item.source_label }}</span>
                                    </span>
                                    <span
                                        v-if="item.is_oversized"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9.5px] font-extrabold"
                                        :title="`Melebihi batas maksimal ${item.max_allowed_label}`"
                                    >
                                        <AlertTriangle class="w-2.5 h-2.5 shrink-0" />
                                        <span>Melebihi {{ item.max_allowed_label }}</span>
                                    </span>
                                </div>
                                <h3
                                    class="text-xs sm:text-sm font-bold text-slate-900 line-clamp-2 leading-snug group-hover:text-primary transition-colors cursor-pointer"
                                    :title="item.title"
                                    @click="openPreview(item)"
                                >
                                    {{ item.title }}
                                </h3>
                                <p v-if="item.description" class="text-[11px] text-slate-600 line-clamp-2">
                                    {{ item.description }}
                                </p>
                                <div v-if="item.category === 'logo' && item.usage_slots?.length" class="flex flex-wrap gap-1 pt-0.5">
                                    <span
                                        v-for="sk in item.usage_slots"
                                        :key="sk"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9.5px] font-bold"
                                    >
                                        <Tag class="w-2.5 h-2.5" />
                                        <span>{{ slotShortLabel(sk) }}</span>
                                    </span>
                                </div>
                                <p class="text-[10.5px] text-slate-400 truncate font-mono" :title="item.filename">
                                    {{ item.filename }}
                                </p>
                            </div>

                            <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                <span
                                    :class="[
                                        'text-[11px] font-bold font-mono',
                                        item.is_oversized ? 'text-rose-600' : 'text-slate-500',
                                    ]"
                                >
                                    {{ item.size }}
                                </span>

                                <div class="flex items-center gap-1 flex-wrap justify-end">
                                    <button
                                        v-if="item.can_compress && item.is_oversized"
                                        type="button"
                                        :disabled="Boolean(compressingExistingUuids[item.uuid]) || bulkCompressProgress.active"
                                        @click="compressAndReplaceExistingItem(item)"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[10.5px] font-extrabold text-amber-800 bg-amber-100 hover:bg-amber-200 border border-amber-300 transition cursor-pointer disabled:opacity-50"
                                        :title="`Kompres ke ≤ ${item.max_allowed_label}`"
                                    >
                                        <Loader2 v-if="compressingExistingUuids[item.uuid]" class="w-3 h-3 animate-spin" />
                                        <Minimize2 v-else class="w-3 h-3" />
                                        <span>{{ compressingExistingUuids[item.uuid] ? "..." : "Kompres" }}</span>
                                    </button>
                                    <button
                                        v-if="item.is_public && item.public_url"
                                        type="button"
                                        @click="copyPublicUrl(item)"
                                        :class="[
                                            'p-1.5 rounded-lg transition cursor-pointer',
                                            copiedUuid === item.id
                                                ? 'text-emerald-700 bg-emerald-50'
                                                : 'text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50',
                                        ]"
                                        title="Salin Tautan Publik"
                                        aria-label="Salin tautan publik"
                                    >
                                        <Check v-if="copiedUuid === item.id" class="w-3.5 h-3.5" />
                                        <Link2 v-else class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        v-if="item.is_tenant_owned && !item.is_readonly"
                                        type="button"
                                        @click="openEditModal(item)"
                                        aria-label="Edit judul, kategori, atau visibilitas aset"
                                        class="p-1.5 rounded-lg text-slate-600 hover:text-indigo-700 hover:bg-indigo-50 transition cursor-pointer"
                                        title="Edit Judul, Kategori, / Visibilitas"
                                    >
                                        <Pencil class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        v-if="item.is_tenant_owned && !item.is_readonly"
                                        type="button"
                                        @click="openDeleteModal(item)"
                                        aria-label="Hapus aset"
                                        class="p-1.5 rounded-lg text-slate-600 hover:text-rose-700 hover:bg-rose-50 transition cursor-pointer"
                                        title="Hapus Aset"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="openPreview(item)"
                                        aria-label="Pratinjau detail aset"
                                        class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition cursor-pointer"
                                        title="Pratinjau Detail"
                                    >
                                        <Maximize2 class="w-3.5 h-3.5" />
                                    </button>
                                    <a
                                        :href="item.download_url"
                                        :download="item.filename"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold text-white bg-primary hover:bg-primary/90 transition shadow-2xs cursor-pointer"
                                        title="Unduh berkas asli"
                                    >
                                        <Download class="w-3.5 h-3.5" />
                                        <span>Unduh</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- LIST VIEW -->
                <div
                    v-else-if="viewMode === 'list' && currentItems.length > 0"
                    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden"
                >
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold uppercase tracking-wider text-[11px]">
                                    <th class="py-3 px-4 w-14 text-center">Preview</th>
                                    <th class="py-3 px-4">Judul &amp; Nama Berkas</th>
                                    <th class="py-3 px-4 w-24">Format</th>
                                    <th class="py-3 px-4 w-32">Visibilitas</th>
                                    <th class="py-3 px-4 w-24">Ukuran</th>
                                    <th class="py-3 px-4 w-44">Diunggah (WITA)</th>
                                    <th class="py-3 px-4 w-52 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="item in currentItems"
                                    :key="item.id"
                                    class="hover:bg-slate-50/70 transition"
                                >
                                    <td class="py-2.5 px-4 text-center">
                                        <button type="button" aria-label="Pratinjau gambar aset" class="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center overflow-hidden mx-auto relative cursor-pointer" @click="openPreview(item)">
                                            <div
                                                v-if="item.is_image && isImagePending(item.url)"
                                                class="absolute inset-0 bg-slate-200/80"
                                            ></div>
                                            <img
                                                v-if="item.is_image"
                                                :ref="(el) => syncCachedImageEl(el, item.url)"
                                                :src="item.url"
                                                :alt="item.title"
                                                width="40"
                                                height="40"
                                                :class="[
                                                    'max-h-full max-w-full object-contain transition-opacity duration-200',
                                                    isImagePending(item.url) ? 'opacity-0' : 'opacity-100',
                                                ]"
                                                loading="lazy"
                                                @load="markImageLoaded(item.url)"
                                                @error="markImageError(item.url)"
                                            />
                                            <FileText v-else class="w-5 h-5 text-slate-500" />
                                        </button>
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <div class="flex flex-wrap items-center gap-1 mb-0.5">
                                            <button
                                                type="button"
                                                class="font-bold text-slate-900 hover:text-primary cursor-pointer transition text-left"
                                                @click="openPreview(item)"
                                            >
                                                {{ item.title }}
                                            </button>
                                            <span
                                                v-if="item.is_external_source && item.source_label"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[9.5px] font-extrabold"
                                            >
                                                <Layers class="w-2.5 h-2.5 shrink-0" />
                                                <span>{{ item.source_label }}</span>
                                            </span>
                                            <span
                                                v-if="item.is_oversized"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9.5px] font-extrabold"
                                            >
                                                <AlertTriangle class="w-2.5 h-2.5 shrink-0" />
                                                <span>Melebihi {{ item.max_allowed_label }}</span>
                                            </span>
                                        </div>
                                        <p v-if="item.description" class="text-[11px] text-slate-500 line-clamp-1">
                                            {{ item.description }}
                                        </p>
                                        <div v-if="item.category === 'logo' && item.usage_slots?.length" class="flex flex-wrap gap-1 mt-0.5">
                                            <span
                                                v-for="sk in item.usage_slots"
                                                :key="sk"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9.5px] font-bold"
                                            >
                                                <Tag class="w-2.5 h-2.5" />
                                                <span>{{ slotShortLabel(sk) }}</span>
                                            </span>
                                        </div>
                                        <div class="text-[10.5px] font-mono text-slate-400">{{ item.filename }}</div>
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px] border border-slate-200">
                                            {{ item.extension }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <span
                                            v-if="item.visibility === 'public' || !item.is_tenant_owned"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10.5px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200"
                                            :title="!item.is_tenant_owned ? 'Aset Publik Global (hanya dapat dilihat dan diunduh)' : 'Aset Publik SPPG'"
                                        >
                                            <Globe class="w-3 h-3" />
                                            <span>Publik</span>
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10.5px] font-bold border bg-amber-50 text-amber-800 border-amber-200"
                                            title="Aset Pribadi SPPG"
                                        >
                                            <Lock class="w-3 h-3" />
                                            <span>Pribadi</span>
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-4 font-mono font-semibold" :class="item.is_oversized ? 'text-rose-600' : 'text-slate-600'">
                                        {{ item.size }}
                                    </td>
                                    <td class="py-2.5 px-4 font-mono text-[11px] text-slate-500">
                                        {{ item.uploaded_at || '-' }}
                                    </td>
                                    <td class="py-2.5 px-4 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button
                                                v-if="item.can_compress && item.is_oversized"
                                                type="button"
                                                :disabled="Boolean(compressingExistingUuids[item.uuid]) || bulkCompressProgress.active"
                                                @click="compressAndReplaceExistingItem(item)"
                                                class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-[11px] font-extrabold text-amber-800 bg-amber-100 hover:bg-amber-200 border border-amber-300 cursor-pointer disabled:opacity-50"
                                                :title="`Kompres otomatis ke ≤ ${item.max_allowed_label}`"
                                            >
                                                <Loader2 v-if="compressingExistingUuids[item.uuid]" class="w-3 h-3 animate-spin" />
                                                <Minimize2 v-else class="w-3 h-3" />
                                                <span>{{ compressingExistingUuids[item.uuid] ? "..." : "Kompres" }}</span>
                                            </button>
                                            <button
                                                v-if="item.is_public && item.public_url"
                                                type="button"
                                                @click="copyPublicUrl(item)"
                                                :class="[
                                                    'p-1.5 rounded-lg border cursor-pointer transition',
                                                    copiedUuid === item.id
                                                        ? 'text-emerald-700 bg-emerald-50 border-emerald-300'
                                                        : 'text-emerald-600 hover:bg-emerald-50 border-emerald-200',
                                                ]"
                                                title="Salin Tautan Publik"
                                                aria-label="Salin tautan publik"
                                            >
                                                <Check v-if="copiedUuid === item.id" class="w-3.5 h-3.5" />
                                                <Link2 v-else class="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                @click="openPreview(item)"
                                                aria-label="Pratinjau aset"
                                                class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 cursor-pointer"
                                                title="Pratinjau"
                                            >
                                                <Eye class="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                v-if="item.is_tenant_owned && !item.is_readonly"
                                                type="button"
                                                @click="openEditModal(item)"
                                                aria-label="Edit aset"
                                                class="p-1.5 rounded-lg text-indigo-600 hover:bg-indigo-50 border border-indigo-200 cursor-pointer"
                                                title="Edit"
                                            >
                                                <Pencil class="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                v-if="item.is_tenant_owned && !item.is_readonly"
                                                type="button"
                                                @click="openDeleteModal(item)"
                                                aria-label="Hapus aset"
                                                class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 border border-rose-200 cursor-pointer"
                                                title="Hapus"
                                            >
                                                <Trash2 class="w-3.5 h-3.5" />
                                            </button>
                                            <a
                                                :href="item.download_url"
                                                :download="item.filename"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold text-white bg-primary hover:bg-primary/90 transition shadow-2xs cursor-pointer"
                                            >
                                                <Download class="w-3 h-3" />
                                                <span>Unduh</span>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- EMPTY STATE -->
                <div
                    v-else
                    class="py-16 px-8 text-center rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col items-center justify-center space-y-4"
                >
                    <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center border border-slate-200/80">
                        <component :is="activeTabInfo.icon" class="w-8 h-8" />
                    </div>
                    <div class="space-y-1 max-w-md mx-auto">
                        <h3 class="text-base sm:text-lg font-bold text-slate-900">
                            {{ (searchQuery || visibilityFilter !== 'all') ? 'Berkas Tidak Ditemukan' : `Belum Ada Aset ${activeTabInfo.label}` }}
                        </h3>
                        <p class="text-xs text-slate-500">
                            {{ searchQuery
                                ? `Tidak ada berkas yang cocok dengan kata kunci "${searchQuery}".`
                                    : visibilityFilter !== 'all'
                                    ? (visibilityFilter === 'oversized'
                                        ? `Tidak ada berkas ${activeTabInfo.label.toLowerCase()} yang melebihi batas ukuran.`
                                        : `Belum ada berkas ${activeTabInfo.label.toLowerCase()} dengan status ${visibilityFilter === 'public' ? 'Publik' : 'Pribadi'}.`)
                                    : `${activeTabInfo.description}. Silakan unggah berkas khusus untuk SPPG Anda.` }}
                        </p>
                    </div>
                    <button
                        v-if="!searchQuery && visibilityFilter === 'all' && unitSppg?.id"
                        type="button"
                        @click="openUploadModal"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Unggah {{ activeTabInfo.label }} Pertama</span>
                    </button>
                </div>
            </div>
                </div>
            </Deferred>
        </div>

        <!-- ════════════════════════════════════════════════════════════════════ -->
        <!-- MODAL 1: UNGGAH ASET DIGITAL MILIK SPPG -->
        <!-- ════════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="isUploadModalOpen"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeUploadModal"
                class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
            >
                <button type="button" aria-label="Tutup modal unggah" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeUploadModal"></button>
                <div class="relative z-10 bg-white rounded-2xl max-w-2xl w-full border border-slate-200 shadow-lg overflow-hidden my-auto flex flex-col max-h-[92vh]">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 shrink-0">
                                <UploadCloud class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-slate-900">Unggah Aset Digital SPPG</h3>
                                <p class="text-xs text-slate-600">
                                    Tersimpan otomatis sebagai aset <strong>Pribadi</strong> untuk <strong>{{ unitSppg?.nama }}</strong> ({{ unitSppg?.id_sppg }}).
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            :disabled="isUploadingAsset"
                            @click="closeUploadModal"
                            aria-label="Tutup modal unggah aset"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-40"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
                        <!-- Kategori -->
                        <div class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Kategori Aset <span class="text-rose-500">*</span></label>
                            <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                                <button
                                    v-for="tab in typeTabs"
                                    :key="tab.id"
                                    type="button"
                                    :disabled="isUploadingAsset"
                                    @click="uploadCategory = tab.id"
                                    :class="[
                                        'px-2.5 py-2 rounded-xl border text-center font-bold text-[11px] flex flex-col items-center gap-1 transition cursor-pointer',
                                        uploadCategory === tab.id
                                            ? 'bg-primary/10 border-primary text-primary'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                    ]"
                                >
                                    <component :is="tab.icon" class="w-4 h-4" />
                                    <span class="truncate max-w-full">{{ tab.label }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Dropzone -->
                        <input
                            ref="uploadFileInputRef"
                            type="file"
                            multiple
                            accept=".png,.jpg,.jpeg,.webp,.svg,.pdf"
                            class="hidden"
                            @change="onUploadFileSelect"
                        />
                        <button
                            type="button"
                            class="w-full border-2 border-dashed rounded-2xl p-6 text-center transition-all cursor-pointer"
                            :class="isDraggingOver ? 'border-primary bg-primary/5' : 'border-slate-300 hover:border-primary bg-slate-50/50'"
                            @click="!isUploadingAsset && uploadFileInputRef?.click()"
                            @dragover.prevent="isDraggingOver = true"
                            @dragleave.prevent="isDraggingOver = false"
                            @drop.prevent="onUploadDrop"
                        >
                            <div class="space-y-2">
                                <div class="h-10 w-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center mx-auto">
                                    <UploadCloud class="h-5 w-5" />
                                </div>
                                <p class="font-bold text-slate-800">
                                    Tarik &amp; lepas berkas ke sini, atau klik untuk memilih
                                </p>
                                <p class="text-[11px] text-slate-600">
                                    Format: PNG, JPG, JPEG, WEBP, SVG, PDF | Gambar maks. <strong>100 KB</strong> | PDF maks. <strong>5 MB</strong> | Sisa kapasitas: {{ Math.max(0, (remainingQuotaBytes - queuedBytesTotal) / (1024 * 1024)).toFixed(2) }} MB
                                </p>
                            </div>
                        </button>

                        <!-- Error Validation -->
                        <div v-if="uploadError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 flex items-start gap-2">
                            <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                            <p class="text-[11px] font-semibold">{{ uploadError }}</p>
                        </div>

                        <!-- Offer Kompresi untuk Berkas Melebihi Batas (100 KB Gambar / 5 MB PDF) -->
                        <div
                            v-if="pendingCompressQueue.length > 0"
                            class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 space-y-2.5"
                        >
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="flex items-start gap-2 text-amber-950">
                                    <AlertTriangle class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                                    <div>
                                        <p class="font-extrabold text-xs">
                                            {{ pendingCompressQueue.length }} Berkas Melebihi Batas Ukuran
                                        </p>
                                        <p class="text-[10.5px] text-amber-800">
                                            Gambar dibatasi <strong>100 KB</strong> dan PDF dibatasi <strong>5 MB</strong>. Klik kompres langsung di bawah agar siap diunggah.
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    :disabled="isCompressingUploadQueue || isUploadingAsset"
                                    @click="compressAllPendingQueue"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] shadow-2xs cursor-pointer shrink-0 disabled:opacity-60"
                                >
                                    <Loader2 v-if="isCompressingUploadQueue" class="w-3.5 h-3.5 animate-spin" />
                                    <Minimize2 v-else class="w-3.5 h-3.5" />
                                    <span>{{ isCompressingUploadQueue ? "Mengompres..." : "Kompres Semua" }}</span>
                                </button>
                            </div>

                            <div class="max-h-44 overflow-y-auto space-y-1.5 pr-1">
                                <div
                                    v-for="p in pendingCompressQueue"
                                    :key="p.id"
                                    class="p-2 rounded-lg bg-white border border-amber-200 flex items-center justify-between gap-2.5"
                                >
                                    <div class="min-w-0 flex-1">
                                        <p class="font-bold text-slate-900 truncate text-[11px]">{{ p.file.name }}</p>
                                        <p class="text-[10px] font-mono text-rose-600">
                                            {{ p.sizeText }} (melebihi {{ p.maxLabel }}) • {{ p.extension }}
                                        </p>
                                        <p v-if="p.error" class="text-[10px] font-semibold text-rose-700 mt-0.5">{{ p.error }}</p>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            :disabled="p.isCompressing || isCompressingUploadQueue || isUploadingAsset"
                                            @click="compressPendingQueueItem(p)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[10.5px] cursor-pointer disabled:opacity-50"
                                        >
                                            <Loader2 v-if="p.isCompressing" class="w-3 h-3 animate-spin" />
                                            <Minimize2 v-else class="w-3 h-3" />
                                            <span>{{ p.isCompressing ? "..." : "Kompres" }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="p.isCompressing || isUploadingAsset"
                                            @click="dismissPendingCompressItem(p.id)"
                                            class="px-2 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-[10.5px] cursor-pointer"
                                        >
                                            Lewati
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Queue List -->
                        <div v-if="uploadQueue.length" class="space-y-2">
                            <div class="flex items-center justify-between">
                                <p class="font-bold text-slate-800">Daftar Berkas Siap Unggah ({{ uploadQueue.length }})</p>
                                <button
                                    type="button"
                                    :disabled="isUploadingAsset"
                                    @click="clearUploadQueue"
                                    class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer disabled:opacity-40"
                                >
                                    Kosongkan Semua
                                </button>
                            </div>
                            <div class="max-h-56 overflow-y-auto space-y-2 pr-1">
                                <div
                                    v-for="(q, idx) in uploadQueue"
                                    :key="q.id"
                                    class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 flex items-center gap-3"
                                >
                                    <div class="w-11 h-11 rounded-lg bg-white border border-slate-200 flex items-center justify-center overflow-hidden shrink-0">
                                        <img v-if="q.isImage && q.previewUrl" :src="q.previewUrl" :alt="q.title || q.file.name" width="44" height="44" class="max-h-full max-w-full object-contain" />
                                        <FileText v-else class="w-5 h-5 text-rose-600" />
                                    </div>
                                    <div class="flex-1 min-w-0 space-y-1">
                                        <input
                                            type="text"
                                            v-model="q.title"
                                            :disabled="isUploadingAsset"
                                            maxlength="160"
                                            aria-label="Judul tampilan aset"
                                            placeholder="Judul tampilan aset (wajib)..."
                                            class="w-full px-2.5 py-1 rounded-lg border text-xs font-semibold bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20"
                                            :class="!String(q.title || '').trim() ? 'border-rose-400' : 'border-slate-300'"
                                        />
                                        <p class="text-[10.5px] text-slate-600 font-mono truncate">
                                            {{ q.file.name }} | {{ q.sizeText }} | {{ q.extension }}
                                            <span v-if="q.compressedFromText" class="text-emerald-700 font-sans font-bold">
                                                | Dikompres dari {{ q.compressedFromText }}
                                            </span>
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="isUploadingAsset"
                                        @click="removeFromQueue(idx)"
                                        aria-label="Hapus berkas dari daftar unggah"
                                        class="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50 cursor-pointer disabled:opacity-40"
                                        title="Hapus dari daftar"
                                    >
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Penandaan Pemakaian Logo (khusus kategori Logo) -->
                        <div v-if="uploadCategory === 'logo' && logoSlotsMeta.length" class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Tandai Peran / Pemakaian Logo (Opsional)</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button
                                    v-for="sm in logoSlotsMeta"
                                    :key="sm.key"
                                    type="button"
                                    :disabled="isUploadingAsset"
                                    @click="toggleUsageSlot(uploadUsageSlots, sm.key)"
                                    :class="[
                                        'p-2 rounded-xl border text-left text-[11px] font-bold transition cursor-pointer flex items-center gap-2',
                                        uploadUsageSlots.includes(sm.key)
                                            ? 'bg-indigo-50 border-indigo-400 text-indigo-900'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                    ]"
                                >
                                    <CheckCircle2 v-if="uploadUsageSlots.includes(sm.key)" class="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                                    <Tag v-else class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                    <span class="truncate">{{ sm.label }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Optional Description -->
                        <div class="space-y-1">
                            <label class="block font-bold text-slate-800">Keterangan / Catatan (Opsional)</label>
                            <textarea
                                v-model="uploadDescription"
                                :disabled="isUploadingAsset"
                                rows="2"
                                maxlength="500"
                                placeholder="Catatan penggunaan, ukuran cetak, atau lokasi pemasangan..."
                                class="w-full text-xs rounded-xl border border-slate-300 p-2.5 focus:ring-2 focus:ring-primary/20 focus:border-primary"
                            ></textarea>
                        </div>

                        <!-- Progress -->
                        <div v-if="isUploadingAsset" class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 space-y-1.5">
                            <div class="flex items-center justify-between font-bold text-indigo-900">
                                <span>Mengunggah ke penyimpanan SPPG...</span>
                                <span>{{ uploadProgressPct }}%</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-indigo-200 overflow-hidden">
                                <div class="h-full bg-indigo-600 transition-all duration-200" :style="{ width: `${uploadProgressPct}%` }"></div>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2.5 shrink-0 text-xs">
                        <button
                            type="button"
                            :disabled="isUploadingAsset"
                            @click="closeUploadModal"
                            class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isUploadingAsset || uploadQueue.length === 0 || hasInvalidQueueTitle"
                            @click="submitUploadModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white font-bold shadow-2xs transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <Loader2 v-if="isUploadingAsset" class="h-4 w-4 animate-spin" />
                            <UploadCloud v-else class="h-4 w-4" />
                            <span>{{ isUploadingAsset ? 'Mengunggah...' : `Unggah ${uploadQueue.length || ''} Berkas` }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ════════════════════════════════════════════════════════════════════ -->
        <!-- MODAL 2: EDIT INFORMASI & KATEGORI ASET -->
        <!-- ════════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="isEditModalOpen && editingItem"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeEditModal"
                class="fixed inset-0 z-[99998] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
            >
                <button type="button" aria-label="Tutup modal edit" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeEditModal"></button>
                <div class="relative z-10 bg-white rounded-2xl max-w-lg w-full border border-slate-200 shadow-lg overflow-hidden my-auto text-xs">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 shrink-0">
                                <Pencil class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-slate-900">Edit Informasi Aset</h3>
                                <p class="text-[11px] font-mono text-slate-600 truncate max-w-[280px]">{{ editingItem.filename }}</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            :disabled="isSavingEdit"
                            @click="closeEditModal"
                            aria-label="Tutup modal edit"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="p-5 space-y-4">
                        <div v-if="editError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 flex items-start gap-2">
                            <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                            <p class="text-[11px] font-semibold">{{ editError }}</p>
                        </div>

                        <div class="space-y-1">
                            <label class="block font-bold text-slate-800">Judul Tampilan Aset <span class="text-rose-500">*</span></label>
                            <input
                                type="text"
                                v-model="editForm.title"
                                maxlength="160"
                                placeholder="Masukkan judul aset..."
                                class="w-full rounded-xl border border-slate-300 p-2.5 text-xs font-semibold focus:ring-2 focus:ring-primary/20 focus:border-primary"
                            />
                        </div>

                        <div class="space-y-1">
                            <label class="block font-bold text-slate-800">Kategori Aset <span class="text-rose-500">*</span></label>
                            <select
                                v-model="editForm.category"
                                class="w-full rounded-xl border border-slate-300 p-2.5 text-xs font-semibold focus:ring-2 focus:ring-primary/20 focus:border-primary"
                            >
                                <option v-for="t in typeTabs" :key="t.id" :value="t.id">{{ t.label }}</option>
                            </select>
                        </div>

                        <!-- Penandaan Pemakaian Logo (khusus kategori Logo & berkas gambar) -->
                        <div v-if="editForm.category === 'logo' && !editingItem.is_pdf && logoSlotsMeta.length" class="space-y-1.5">
                            <label class="block font-bold text-slate-800">Tandai Peran / Pemakaian Logo</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button
                                    v-for="sm in logoSlotsMeta"
                                    :key="sm.key"
                                    type="button"
                                    :disabled="isSavingEdit"
                                    @click="toggleUsageSlot(editForm.usage_slots, sm.key)"
                                    :class="[
                                        'p-2 rounded-xl border text-left text-[11px] font-bold transition cursor-pointer flex items-center gap-2',
                                        editForm.usage_slots.includes(sm.key)
                                            ? 'bg-indigo-50 border-indigo-400 text-indigo-900'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                    ]"
                                >
                                    <CheckCircle2 v-if="editForm.usage_slots.includes(sm.key)" class="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                                    <Tag v-else class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                    <span class="truncate">{{ sm.short_label }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="block font-bold text-slate-800">Keterangan / Catatan</label>
                            <textarea
                                v-model="editForm.description"
                                rows="3"
                                maxlength="500"
                                placeholder="Tambahkan catatan (opsional)..."
                                class="w-full rounded-xl border border-slate-300 p-2.5 text-xs focus:ring-2 focus:ring-primary/20 focus:border-primary"
                            ></textarea>
                        </div>
                    </div>

                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            :disabled="isSavingEdit"
                            @click="closeEditModal"
                            class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isSavingEdit || !String(editForm.title || '').trim()"
                            @click="submitEditModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white font-bold shadow-2xs transition cursor-pointer disabled:opacity-40"
                        >
                            <Loader2 v-if="isSavingEdit" class="h-4 w-4 animate-spin" />
                            <CheckCircle2 v-else class="h-4 w-4" />
                            <span>Simpan Perubahan</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ════════════════════════════════════════════════════════════════════ -->
        <!-- MODAL 3: PRATINJAU LIGHTBOX -->
        <!-- ════════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="selectedPreviewItem"
                    role="dialog"
                    aria-modal="true"
                    tabindex="-1"
                    @keydown.esc="closePreview"
                    class="fixed inset-0 z-[999999] bg-slate-950/80 flex items-center justify-center p-4 sm:p-6"
                >
                    <button type="button" aria-label="Tutup modal pratinjau" tabindex="-1" class="fixed inset-0 cursor-default" @click="closePreview"></button>
                    <div class="relative z-10 bg-white rounded-3xl max-w-4xl w-full max-h-[90vh] flex flex-col shadow-lg border border-slate-200 overflow-hidden">
                        <div class="p-4 sm:px-6 sm:py-4 border-b border-slate-100 flex items-center justify-between gap-4 bg-slate-50/70">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold">
                                        {{ categoryLabel(selectedPreviewItem.category) }}
                                    </span>
                                    <span
                                        v-if="selectedPreviewItem.visibility === 'public' || !selectedPreviewItem.is_tenant_owned"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200"
                                        :title="!selectedPreviewItem.is_tenant_owned ? 'Aset Publik Global (hanya dapat dilihat dan diunduh)' : 'Aset Publik SPPG'"
                                    >
                                        <Globe class="w-3 h-3" />
                                        <span>Publik</span>
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold border bg-amber-50 text-amber-800 border-amber-200"
                                        title="Aset Pribadi SPPG"
                                    >
                                        <Lock class="w-3 h-3" />
                                        <span>Pribadi</span>
                                    </span>
                                    <span
                                        v-if="selectedPreviewItem.is_external_source && selectedPreviewItem.source_label"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200 shrink-0"
                                    >
                                        <Layers class="w-3 h-3" />
                                        <span>{{ selectedPreviewItem.source_label }}</span>
                                    </span>
                                    <span
                                        v-if="selectedPreviewItem.is_oversized"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 shrink-0"
                                    >
                                        <AlertTriangle class="w-3 h-3" />
                                        <span>Melebihi {{ selectedPreviewItem.max_allowed_label }}</span>
                                    </span>
                                    <h3 class="font-bold text-sm sm:text-base text-slate-900 truncate">
                                        {{ selectedPreviewItem.title }}
                                    </h3>
                                </div>
                                <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                    {{ selectedPreviewItem.filename }} • {{ selectedPreviewItem.size }} • {{ selectedPreviewItem.extension }} • {{ selectedPreviewItem.uploaded_at }}
                                </p>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                                <button
                                    v-if="selectedPreviewItem.can_compress && selectedPreviewItem.is_oversized"
                                    type="button"
                                    :disabled="Boolean(compressingExistingUuids[selectedPreviewItem.uuid]) || bulkCompressProgress.active"
                                    @click="compressAndReplaceExistingItem(selectedPreviewItem)"
                                    class="px-3 py-1.5 rounded-xl bg-amber-100 border border-amber-300 hover:bg-amber-200 text-amber-900 text-xs font-extrabold flex items-center gap-1 cursor-pointer disabled:opacity-50"
                                >
                                    <Loader2 v-if="compressingExistingUuids[selectedPreviewItem.uuid]" class="w-3.5 h-3.5 animate-spin" />
                                    <Minimize2 v-else class="w-3.5 h-3.5" />
                                    <span>{{ compressingExistingUuids[selectedPreviewItem.uuid] ? "Mengompres..." : "Kompres Sekarang" }}</span>
                                </button>
                                <button
                                    v-if="selectedPreviewItem.is_public && selectedPreviewItem.public_url"
                                    type="button"
                                    @click="copyPublicUrl(selectedPreviewItem)"
                                    class="px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-700 text-xs font-bold flex items-center gap-1 cursor-pointer"
                                >
                                    <Check v-if="copiedUuid === selectedPreviewItem.id" class="w-3.5 h-3.5" />
                                    <Link2 v-else class="w-3.5 h-3.5" />
                                    <span class="hidden sm:inline">{{ copiedUuid === selectedPreviewItem.id ? 'Tersalin' : 'Salin Link' }}</span>
                                </button>
                                <button
                                    v-if="selectedPreviewItem.is_tenant_owned && !selectedPreviewItem.is_readonly"
                                    type="button"
                                    @click="openEditFromPreview"
                                    class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold flex items-center gap-1 cursor-pointer"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                    <span class="hidden sm:inline">Edit</span>
                                </button>
                                <button
                                    v-if="selectedPreviewItem.is_tenant_owned && !selectedPreviewItem.is_readonly"
                                    type="button"
                                    @click="openDeleteFromPreview"
                                    class="px-3 py-1.5 rounded-xl bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 text-xs font-bold flex items-center gap-1 cursor-pointer"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    <span class="hidden sm:inline">Hapus</span>
                                </button>
                                <a
                                    :href="selectedPreviewItem.download_url"
                                    :download="selectedPreviewItem.filename"
                                    class="px-3.5 py-1.5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-bold flex items-center gap-1.5 shadow-2xs transition cursor-pointer"
                                >
                                    <Download class="w-3.5 h-3.5" />
                                    <span>Unduh</span>
                                </a>
                                <button
                                    type="button"
                                    @click="closePreview"
                                    aria-label="Tutup modal pratinjau aset"
                                    class="p-1.5 rounded-xl text-slate-500 hover:text-slate-700 hover:bg-slate-200/60 transition cursor-pointer"
                                >
                                    <X class="w-5 h-5" />
                                </button>
                            </div>
                        </div>

                        <div class="p-4 sm:p-6 overflow-y-auto flex-1 flex flex-col items-center justify-center bg-slate-900/5 min-h-[300px] gap-4">
                            <div
                                v-if="selectedPreviewItem.is_image"
                                class="relative flex items-center justify-center w-full min-h-[260px]"
                            >
                                <div
                                    v-if="isImagePending(selectedPreviewItem.url)"
                                    class="w-full max-w-lg h-72 rounded-xl bg-slate-200/80 animate-pulse flex flex-col items-center justify-center gap-2 text-slate-400"
                                >
                                    <ImageIcon class="w-10 h-10 text-slate-300" />
                                    <span class="text-xs font-semibold">Memuat pratinjau gambar...</span>
                                </div>
                                <img
                                    :ref="(el) => syncCachedImageEl(el, selectedPreviewItem.url)"
                                    :src="selectedPreviewItem.url"
                                    :alt="selectedPreviewItem.title"
                                    :class="[
                                        'max-h-[62vh] max-w-full object-contain rounded-xl shadow-sm transition-opacity duration-200',
                                        isImagePending(selectedPreviewItem.url) ? 'opacity-0 absolute' : 'opacity-100',
                                    ]"
                                    @load="markImageLoaded(selectedPreviewItem.url)"
                                    @error="markImageError(selectedPreviewItem.url)"
                                />
                            </div>

                            <div
                                v-else-if="selectedPreviewItem.is_pdf"
                                class="relative w-full h-[62vh] rounded-xl overflow-hidden border border-slate-200 bg-white"
                            >
                                <div
                                    v-if="isPreviewPdfLoading"
                                    class="absolute inset-0 bg-slate-100 animate-pulse flex flex-col items-center justify-center gap-2.5 text-slate-400 z-10"
                                >
                                    <FileText class="w-10 h-10 text-slate-300" />
                                    <span class="text-xs font-semibold">Memuat dokumen PDF...</span>
                                </div>
                                <iframe
                                    :src="selectedPreviewItem.url"
                                    class="w-full h-full border-none"
                                    @load="isPreviewPdfLoading = false"
                                ></iframe>
                            </div>

                            <div v-else class="text-center p-8 text-slate-500">
                                <FileText class="w-16 h-16 mx-auto mb-3 text-slate-400" />
                                <p class="font-bold text-sm text-slate-800">{{ selectedPreviewItem.filename }}</p>
                                <p class="text-xs text-slate-500 mt-1">Pratinjau langsung tidak didukung untuk format ini.</p>
                            </div>

                            <div
                                v-if="selectedPreviewItem.description"
                                class="w-full max-w-2xl p-3 rounded-xl bg-white border border-slate-200 text-xs text-slate-700"
                            >
                                <span class="font-bold text-slate-900">Keterangan:</span> {{ selectedPreviewItem.description }}
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- ════════════════════════════════════════════════════════════════════ -->
        <!-- MODAL 4: KONFIRMASI HAPUS ASET -->
        <!-- ════════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="isDeleteModalOpen && itemToDelete"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeDeleteModal"
                class="fixed inset-0 z-[999999] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
            >
                <button type="button" aria-label="Tutup modal hapus" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeDeleteModal"></button>
                <div class="relative z-10 bg-white rounded-2xl max-w-md w-full border border-slate-200 shadow-lg p-5 space-y-4 my-auto text-xs">
                    <div class="flex items-start justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2.5 text-rose-600">
                            <div class="p-2 rounded-xl bg-rose-100 shrink-0">
                                <Trash2 class="h-5 w-5 text-rose-600" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-slate-900">Hapus Aset Digital?</h3>
                                <p class="text-[11px] text-slate-600">Berkas akan dihapus permanen dari penyimpanan SPPG.</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            :disabled="isDeletingAsset"
                            @click="closeDeleteModal"
                            aria-label="Tutup modal konfirmasi hapus"
                            class="p-1 text-slate-500 hover:text-slate-700 rounded-lg cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 flex items-center gap-3">
                        <div class="w-12 h-12 rounded-lg bg-white border border-rose-200 flex items-center justify-center overflow-hidden shrink-0 relative">
                            <div
                                v-if="itemToDelete.is_image && isImagePending(itemToDelete.url)"
                                class="absolute inset-0 bg-rose-100"
                            ></div>
                            <img
                                v-if="itemToDelete.is_image"
                                :ref="(el) => syncCachedImageEl(el, itemToDelete.url)"
                                :src="itemToDelete.url"
                                :alt="itemToDelete.title"
                                width="48"
                                height="48"
                                :class="[
                                    'max-h-full max-w-full object-contain transition-opacity duration-200',
                                    isImagePending(itemToDelete.url) ? 'opacity-0' : 'opacity-100',
                                ]"
                                @load="markImageLoaded(itemToDelete.url)"
                                @error="markImageError(itemToDelete.url)"
                            />
                            <FileText v-else class="w-6 h-6 text-rose-600" />
                        </div>
                        <div class="min-w-0">
                            <p class="font-bold text-rose-950 truncate">{{ itemToDelete.title }}</p>
                            <p class="font-mono text-[10.5px] text-rose-800 truncate">{{ itemToDelete.filename }}</p>
                            <p class="text-[10.5px] text-rose-700">{{ categoryLabel(itemToDelete.category) }} • {{ itemToDelete.size }}</p>
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            :disabled="isDeletingAsset"
                            @click="closeDeleteModal"
                            class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isDeletingAsset"
                            @click="confirmDeleteAsset"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold shadow-2xs transition cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isDeletingAsset" class="h-3.5 w-3.5 animate-spin" />
                            <Trash2 v-else class="h-3.5 w-3.5" />
                            <span>Ya, Hapus Permanen</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ════════════════════════════════════════════════════════════════════ -->
        <!-- MODAL 5: PILIH / UNGGAH LOGO UNTUK SLOT EKSPOR DOKUMEN & LABEL -->
        <!-- ════════════════════════════════════════════════════════════════════ -->
        <Teleport to="body">
            <div
                v-if="isSlotModalOpen && activeSlotMeta"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closeSlotModal"
                class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
                style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
            >
                <button type="button" aria-label="Tutup modal slot logo" tabindex="-1" class="fixed inset-0 cursor-default" @click="closeSlotModal"></button>
                <div class="relative z-10 bg-white rounded-2xl max-w-2xl w-full border border-slate-200 shadow-lg overflow-hidden my-auto flex flex-col max-h-[92vh] text-xs">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 shrink-0">
                                <Stamp class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-slate-900">Atur {{ activeSlotMeta.label }}</h3>
                                <p class="text-[11px] text-slate-600">{{ activeSlotMeta.description }}</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            :disabled="isSavingSlot"
                            @click="closeSlotModal"
                            aria-label="Tutup modal pengaturan slot logo"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="px-5 pt-3 flex items-center gap-2 border-b border-slate-100 bg-slate-50/60 shrink-0">
                        <button
                            type="button"
                            @click="slotModalMode = 'pick'"
                            :class="[
                                'px-3.5 py-2 rounded-t-xl font-bold text-xs border-b-2 transition cursor-pointer',
                                slotModalMode === 'pick'
                                    ? 'border-indigo-600 text-indigo-700 bg-white'
                                    : 'border-transparent text-slate-500 hover:text-slate-800',
                            ]"
                        >
                            Pilih dari Koleksi (Pribadi / Publik)
                        </button>
                        <button
                            type="button"
                            @click="slotModalMode = 'upload'"
                            :class="[
                                'px-3.5 py-2 rounded-t-xl font-bold text-xs border-b-2 transition cursor-pointer',
                                slotModalMode === 'upload'
                                    ? 'border-indigo-600 text-indigo-700 bg-white'
                                    : 'border-transparent text-slate-500 hover:text-slate-800',
                            ]"
                        >
                            Unggah Logo Baru ke Slot Ini
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-4 flex-1">
                        <div v-if="slotModalError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 flex items-start gap-2">
                            <AlertTriangle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
                            <p class="text-[11px] font-semibold">{{ slotModalError }}</p>
                        </div>

                        <!-- MODE 1: PILIH DARI KOLEKSI -->
                        <div v-if="slotModalMode === 'pick'" class="space-y-4">
                            <div class="p-2.5 rounded-xl bg-indigo-50/70 border border-indigo-200 text-[11px] text-indigo-900">
                                Urutan prioritas sistem: <strong>Berkas Pribadi SPPG</strong> dicek terlebih dahulu; bila tidak ada atau dihapus, otomatis kembali memakai berkas <strong>Publik</strong>.
                            </div>

                            <!-- Berkas Pribadi Unit -->
                            <div class="space-y-1.5">
                                <p class="font-bold text-amber-800 flex items-center gap-1.5">
                                    <Lock class="w-3.5 h-3.5" />
                                    <span>1. Berkas Pribadi SPPG ({{ selectableLogoChoices.privs.length }})</span>
                                </p>
                                <div v-if="selectableLogoChoices.privs.length" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="opt in selectableLogoChoices.privs"
                                        :key="opt.id"
                                        type="button"
                                        @click="slotSelectedChoice = { type: 'tenant', value: opt.uuid }"
                                        :class="[
                                            'p-2.5 rounded-xl border text-left flex items-center gap-2.5 transition cursor-pointer',
                                            slotSelectedChoice?.type === 'tenant' && slotSelectedChoice?.value === opt.uuid
                                                ? 'bg-amber-50 border-amber-500 ring-1 ring-amber-400'
                                                : 'bg-white border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <div class="w-10 h-10 rounded-lg bg-slate-50 border border-slate-200 shrink-0 p-1 relative overflow-hidden flex items-center justify-center">
                                            <div
                                                v-if="isImagePending(opt.url)"
                                                class="absolute inset-0 bg-slate-200/80"
                                            ></div>
                                            <img
                                                :ref="(el) => syncCachedImageEl(el, opt.url)"
                                                :src="opt.url"
                                                :alt="opt.title"
                                                width="40"
                                                height="40"
                                                :class="[
                                                    'max-w-full max-h-full object-contain transition-opacity duration-200',
                                                    isImagePending(opt.url) ? 'opacity-0' : 'opacity-100',
                                                ]"
                                                @load="markImageLoaded(opt.url)"
                                                @error="markImageError(opt.url)"
                                            />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-bold text-slate-900 truncate">{{ opt.title }}</div>
                                            <div class="text-[10px] font-mono text-slate-400 truncate">{{ opt.filename }}</div>
                                        </div>
                                    </button>
                                </div>
                                <p v-else class="text-[11px] text-slate-400 italic">
                                    Belum ada berkas logo berflag Pribadi. Gunakan tab "Unggah Logo Baru" jika SPPG memiliki logo khusus sendiri.
                                </p>
                            </div>

                            <!-- Berkas Publik Unit -->
                            <div v-if="selectableLogoChoices.pubUnit.length" class="space-y-1.5">
                                <p class="font-bold text-emerald-800 flex items-center gap-1.5">
                                    <Globe class="w-3.5 h-3.5" />
                                    <span>2. Berkas Publik SPPG ({{ selectableLogoChoices.pubUnit.length }})</span>
                                </p>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="opt in selectableLogoChoices.pubUnit"
                                        :key="opt.id"
                                        type="button"
                                        @click="slotSelectedChoice = { type: 'tenant', value: opt.uuid }"
                                        :class="[
                                            'p-2.5 rounded-xl border text-left flex items-center gap-2.5 transition cursor-pointer',
                                            slotSelectedChoice?.type === 'tenant' && slotSelectedChoice?.value === opt.uuid
                                                ? 'bg-emerald-50 border-emerald-500 ring-1 ring-emerald-400'
                                                : 'bg-white border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <div class="w-10 h-10 rounded-lg bg-slate-50 border border-slate-200 shrink-0 p-1 relative overflow-hidden flex items-center justify-center">
                                            <div
                                                v-if="isImagePending(opt.url)"
                                                class="absolute inset-0 bg-slate-200/80"
                                            ></div>
                                            <img
                                                :ref="(el) => syncCachedImageEl(el, opt.url)"
                                                :src="opt.url"
                                                :alt="opt.title"
                                                width="40"
                                                height="40"
                                                :class="[
                                                    'max-w-full max-h-full object-contain transition-opacity duration-200',
                                                    isImagePending(opt.url) ? 'opacity-0' : 'opacity-100',
                                                ]"
                                                @load="markImageLoaded(opt.url)"
                                                @error="markImageError(opt.url)"
                                            />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-bold text-slate-900 truncate">{{ opt.title }}</div>
                                            <div class="text-[10px] font-mono text-slate-400 truncate">{{ opt.filename }}</div>
                                        </div>
                                    </button>
                                </div>
                            </div>

                            <!-- Berkas Publik Global -->
                            <div class="space-y-1.5">
                                <p class="font-bold text-emerald-800 flex items-center gap-1.5">
                                    <Globe class="w-3.5 h-3.5" />
                                    <span>{{ selectableLogoChoices.pubUnit.length ? '3.' : '2.' }} Logo Publik Global Bawaan Sistem ({{ selectableLogoChoices.pubGlobal.length }})</span>
                                </p>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="opt in selectableLogoChoices.pubGlobal"
                                        :key="opt.id"
                                        type="button"
                                        @click="slotSelectedChoice = { type: 'global', value: opt.filename }"
                                        :class="[
                                            'p-2.5 rounded-xl border text-left flex items-center gap-2.5 transition cursor-pointer',
                                            slotSelectedChoice?.type === 'global' && slotSelectedChoice?.value === opt.filename
                                                ? 'bg-emerald-50 border-emerald-500 ring-1 ring-emerald-400'
                                                : 'bg-white border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <div class="w-10 h-10 rounded-lg bg-slate-50 border border-slate-200 shrink-0 p-1 relative overflow-hidden flex items-center justify-center">
                                            <div
                                                v-if="isImagePending(opt.url)"
                                                class="absolute inset-0 bg-slate-200/80"
                                            ></div>
                                            <img
                                                :ref="(el) => syncCachedImageEl(el, opt.url)"
                                                :src="opt.url"
                                                :alt="opt.title"
                                                width="40"
                                                height="40"
                                                :class="[
                                                    'max-w-full max-h-full object-contain transition-opacity duration-200',
                                                    isImagePending(opt.url) ? 'opacity-0' : 'opacity-100',
                                                ]"
                                                @load="markImageLoaded(opt.url)"
                                                @error="markImageError(opt.url)"
                                            />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-bold text-slate-900 truncate">{{ opt.title }}</div>
                                            <div class="text-[10px] font-mono text-slate-400 truncate">{{ opt.filename }}</div>
                                        </div>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- MODE 2: UNGGAH BARU LANGSUNG KE SLOT -->
                        <div v-else class="space-y-4">
                            <input
                                ref="slotUploadInputRef"
                                type="file"
                                accept=".png,.jpg,.jpeg,.webp,.svg"
                                class="hidden"
                                @change="onSlotUploadFileChange"
                            />
                            <button
                                type="button"
                                class="w-full border-2 border-dashed border-slate-300 hover:border-indigo-500 rounded-2xl p-5 text-center bg-slate-50/60 cursor-pointer transition"
                                @click="!isSavingSlot && slotUploadInputRef?.click()"
                            >
                                <div v-if="slotUploadPreviewUrl" class="flex flex-col items-center gap-2">
                                    <img :src="slotUploadPreviewUrl" :alt="slotUploadFile?.name || 'Pratinjau logo'" width="80" height="80" class="h-20 w-auto object-contain rounded-lg bg-white p-1.5 border border-slate-200 shadow-2xs" />
                                    <span class="font-bold text-slate-800">{{ slotUploadFile?.name }}</span>
                                    <span class="text-[10.5px] text-indigo-600 font-semibold">Klik untuk mengganti gambar</span>
                                </div>
                                <div v-else class="space-y-1.5">
                                    <UploadCloud class="w-8 h-8 text-indigo-500 mx-auto" />
                                    <p class="font-bold text-slate-800">Klik untuk memilih gambar logo baru</p>
                                    <p class="text-[10.5px] text-slate-600">PNG, JPG, JPEG, WEBP, atau SVG (Maks. 100 KB)</p>
                                </div>
                            </button>

                            <!-- Offer Kompresi Langsung Slot Logo jika > 100 KB -->
                            <div
                                v-if="pendingSlotOversized"
                                class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 space-y-2.5"
                            >
                                <div class="flex items-start gap-2 text-amber-950">
                                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                    <div class="text-[11px] space-y-0.5">
                                        <p class="font-extrabold">
                                            {{ pendingSlotOversized.name }} ({{ pendingSlotOversized.sizeText }}) melebihi batas 100 KB
                                        </p>
                                        <p class="text-amber-800">
                                            Klik <strong>Kompres Otomatis (≤ 100 KB)</strong> untuk mengecilkan gambar sebelum ditetapkan ke slot logo.
                                        </p>
                                        <p v-if="pendingSlotOversized.error" class="text-rose-700 font-bold">
                                            {{ pendingSlotOversized.error }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        :disabled="isCompressingSlotFile"
                                        @click="pendingSlotOversized = null"
                                        class="px-3 py-1.5 rounded-lg border border-amber-300 bg-white hover:bg-amber-100/60 text-amber-900 font-bold text-[11px] cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="isCompressingSlotFile"
                                        @click="compressPendingSlotFile"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] cursor-pointer disabled:opacity-60"
                                    >
                                        <Loader2 v-if="isCompressingSlotFile" class="w-3.5 h-3.5 animate-spin" />
                                        <Minimize2 v-else class="w-3.5 h-3.5" />
                                        <span>{{ isCompressingSlotFile ? "Mengompres..." : "Kompres Otomatis (<= 100 KB)" }}</span>
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <label class="block font-bold text-slate-800">Judul Tampilan Logo</label>
                                <input
                                    type="text"
                                    v-model="slotUploadTitle"
                                    maxlength="160"
                                    placeholder="Contoh: Logo Yayasan SPPG Tegallinggah"
                                    class="w-full rounded-xl border border-slate-300 p-2.5 text-xs font-semibold focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                />
                            </div>

                            <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-center gap-2 text-[11px]">
                                <Lock class="w-4 h-4 text-amber-700 shrink-0" />
                                <span>Logo yang diunggah akan otomatis tersimpan sebagai aset <strong>Pribadi</strong> milik <strong>{{ unitSppg?.nama }}</strong>.</span>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2 shrink-0">
                        <button
                            type="button"
                            :disabled="isSavingSlot"
                            @click="closeSlotModal"
                            class="px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isSavingSlot"
                            @click="submitSlotModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white font-bold shadow-2xs transition cursor-pointer disabled:opacity-40"
                        >
                            <Loader2 v-if="isSavingSlot" class="h-4 w-4 animate-spin" />
                            <CheckCircle2 v-else class="h-4 w-4" />
                            <span>{{ slotModalMode === 'upload' ? 'Unggah & Tetapkan Slot' : 'Terapkan ke Slot' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
