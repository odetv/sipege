<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from "vue";
import { useToast } from "@/Services/toast";
import {
    X,
    Camera,
    Image as ImageIcon,
    Crop,
    Trash2,
    Download,
    CheckCircle2,
    AlertTriangle,
    Loader2,
    Utensils,
    Save,
    LayoutGrid,
    Check,
    Scissors,
} from "lucide-vue-next";
import CameraCaptureModal from "@/Components/Common/CameraCaptureModal.vue";
import ImageCropModal4x3 from "@/Components/Common/ImageCropModal4x3.vue";
import {
    DEFAULT_CARD_THEMES,
    DEFAULT_NUTRITION_FIELDS,
    DEFAULT_POSTER_TEXTS,
    MENU_POSTER_TEMPLATES,
    drawMenuPosterToCanvas,
    ensurePosterFontsLoaded,
    exportMenuPosterJpgBlob,
    loadHtmlImage,
} from "@/Services/menuPosterCanvasRenderer";
import {
    ASSET_MAX_IMAGE_BYTES,
    compressImageToMaxBytes,
} from "@/Services/fileCompressionHelper";
import {
    confirmLogoWarningIfNeeded,
    resolveLogoForExport,
} from "@/Services/unitLogoResolver";

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    workOrder: {
        type: Object,
        default: null,
    },
    selectedDate: {
        type: String,
        default: "",
    },
    namaSppg: {
        type: String,
        default: "",
    },
    namaYayasan: {
        type: String,
        default: "",
    },
    menuNormalText: {
        type: String,
        default: "",
    },
    akgPB: {
        type: Object,
        default: () => ({
            energi: 0,
            lemak: 0,
            karbohidrat: 0,
            protein: 0,
            serat: 0,
        }),
    },
    akgPK: {
        type: Object,
        default: () => ({
            energi: 0,
            lemak: 0,
            karbohidrat: 0,
            protein: 0,
            serat: 0,
        }),
    },
    totalPenerimaNormal: {
        type: Number,
        default: 0,
    },
    menuItems: {
        type: Array,
        default: () => [],
    },
    recipientSummary: {
        type: Object,
        default: () => ({
            groupNames: [],
            tkPaud: 0,
            sdMi: 0,
            smpMts: 0,
            smaMa: 0,
            posyandu3B: 0,
        }),
    },
});

const emit = defineEmits(["close", "saved"]);

const previewCanvasRef = ref(null);
const galleryInputRefs = ref({});

const toast = useToast();
const mobileTab = ref("editor"); // 'editor' | 'preview' (khusus HP < lg)
const selectedTemplateId = ref("template_1");
const isDownloading = ref(false);
const isSaving = ref(false);
const missingPhotoAttempt = ref(false);

function emptyPhotoSlot(side) {
    return {
        rawUrl: "",
        previewUrl: "",
        croppedFile: null,
        dirty: false,
        cleared: false,
        fileName: `menu-porsi-${side === "pb" ? "besar" : "kecil"}.jpg`,
    };
}

const photoSlots = ref({
    pb: emptyPhotoSlot("pb"),
    pk: emptyPhotoSlot("pk"),
});

// Logo Tambahan opsional (misal SLHS)
const extraLogoState = ref({
    url: "",
    file: null,
    dirty: false,
    cleared: false,
    name: "",
});

// Modal Kamera & Cropper
const cameraTarget = ref(null); // 'pb' | 'pk' | null
const isCameraOpen = ref(false);
const cropState = ref({
    show: false,
    target: null,
    imageSrc: "",
    fileName: "foto-menu.jpg",
    tempObjectUrl: "",
    initialRemoveBg: false,
});

// Seluruh variabel teks poster bersifat dinamis dan dapat disesuaikan atau di-reset ke data WO
const formConfig = ref({
    poster_title: DEFAULT_POSTER_TEXTS.posterTitle,
    nama_sppg: "",
    nama_yayasan: "",
    tanggal_label: "",
    date_prefix: DEFAULT_POSTER_TEXTS.datePrefix,
    menu_section_label: DEFAULT_POSTER_TEXTS.menuSectionLabel,
    menu_text: "",
    pm_section_label: DEFAULT_POSTER_TEXTS.pmSectionLabel,
    total_penerima: 0,
    pm_unit_label: DEFAULT_POSTER_TEXTS.pmUnitLabel,
    pb_title: DEFAULT_POSTER_TEXTS.pbTitle,
    pb_subtitle: DEFAULT_POSTER_TEXTS.pbSubtitle,
    pk_title: DEFAULT_POSTER_TEXTS.pkTitle,
    pk_subtitle: DEFAULT_POSTER_TEXTS.pkSubtitle,
    left_tags_text: DEFAULT_POSTER_TEXTS.leftTags.join(", "),
    right_sign_text: DEFAULT_POSTER_TEXTS.rightSignLines.join(" "),
});

const savedConfigMeta = computed(() => props.workOrder?.desain_menu_config || null);
const hasSavedDesign = computed(() => Boolean(savedConfigMeta.value?.poster_file_uuid));

// Konfigurasi kartu porsi dinamis untuk UI input PB & PK
const activeAkgPB = computed(() => {
    const mv = getActiveMenuVariant();
    return (mv && mv.akg_pb) || props.akgPB || {};
});
const activeAkgPK = computed(() => {
    const mv = getActiveMenuVariant();
    return (mv && mv.akg_pk) || props.akgPK || {};
});

const portionCardsMeta = computed(() => [
    {
        key: "pb",
        title: formConfig.value.pb_title || "Porsi Besar (PB)",
        badgeText: `Foto Menu ${formConfig.value.pb_title || "Porsi Besar"} (PB)`,
        akg: activeAkgPB.value || {},
        accentDot: "bg-pink-500",
        headingText: "text-pink-800",
        cardBorder: "border-pink-200",
        boxBg: "bg-pink-50/50 border-pink-200",
        emptyIcon: "text-pink-300",
        emptyTitle: "text-pink-700",
        primaryBtn: "bg-pink-600 hover:bg-pink-700 text-white",
        secondaryBtn: "border-pink-300 bg-pink-50 hover:bg-pink-100 text-pink-800",
    },
    {
        key: "pk",
        title: formConfig.value.pk_title || "Porsi Kecil (PK)",
        badgeText: `Foto Menu ${formConfig.value.pk_title || "Porsi Kecil"} (PK)`,
        akg: activeAkgPK.value || {},
        accentDot: "bg-sky-500",
        headingText: "text-sky-800",
        cardBorder: "border-sky-200",
        boxBg: "bg-sky-50/50 border-sky-200",
        emptyIcon: "text-sky-300",
        emptyTitle: "text-sky-700",
        primaryBtn: "bg-sky-600 hover:bg-sky-700 text-white",
        secondaryBtn: "border-sky-300 bg-sky-50 hover:bg-sky-100 text-sky-800",
    },
]);

function formatTanggalDenganHari(dateStr) {
    if (!dateStr) return "-";
    const parts = String(dateStr).split("-");
    if (parts.length !== 3) return dateStr;
    const days = [
        "Minggu",
        "Senin",
        "Selasa",
        "Rabu",
        "Kamis",
        "Jumat",
        "Sabtu",
    ];
    const months = [
        "Januari",
        "Februari",
        "Maret",
        "April",
        "Mei",
        "Juni",
        "Juli",
        "Agustus",
        "September",
        "Oktober",
        "November",
        "Desember",
    ];
    const year = parseInt(parts[0], 10);
    const monthIdx = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    const dateObj = new Date(year, monthIdx, day);
    const dayName = days[dateObj.getDay()] || "";
    return dayName
        ? `${dayName}, ${day} ${months[monthIdx] || ""} ${year}`
        : `${day} ${months[monthIdx] || ""} ${year}`;
}

function revokeUrl(url) {
    if (url && typeof url === "string" && url.startsWith("blob:")) {
        URL.revokeObjectURL(url);
    }
}

function resetPhotoHoldersOnly() {
    for (const key of ["pb", "pk"]) {
        revokeUrl(photoSlots.value[key].rawUrl);
        revokeUrl(photoSlots.value[key].previewUrl);
        photoSlots.value[key] = emptyPhotoSlot(key);
    }
    revokeUrl(extraLogoState.value.url);
    extraLogoState.value = {
        url: "",
        file: null,
        dirty: false,
        cleared: false,
        name: "",
    };
}

const activeMenuKey = ref("menu_1");
const woMenusList = computed(() => {
    const wo = props.workOrder || {};
    if (Array.isArray(wo.menus) && wo.menus.length > 0) return wo.menus;
    if (wo.catatan && typeof wo.catatan === "object" && Array.isArray(wo.catatan.menus)) {
        return wo.catatan.menus;
    }
    return [];
});

function getActiveMenuVariant() {
    if (woMenusList.value.length === 0) return null;
    return woMenusList.value.find((m) => (m.menu_key || "menu_1") === activeMenuKey.value) || woMenusList.value[0];
}

function getActiveMenuText() {
    const mv = getActiveMenuVariant();
    if (mv) {
        const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
        return subs.length > 0 ? subs.join(", ") : (mv.nama_menu || props.workOrder?.nama_menu || "-");
    }
    return props.menuNormalText || props.workOrder?.nama_menu || "-";
}

function switchPosterMenu(menuKey) {
    activeMenuKey.value = menuKey || "menu_1";
    hydrateFromSavedOrWo();
}

function syncFromWo({ keepPhotos = true } = {}) {
    const mv = getActiveMenuVariant();
    formConfig.value = {
        poster_title: DEFAULT_POSTER_TEXTS.posterTitle,
        nama_sppg: props.namaSppg || "SPPG",
        nama_yayasan: props.namaYayasan || "",
        tanggal_label: formatTanggalDenganHari(props.selectedDate),
        date_prefix: DEFAULT_POSTER_TEXTS.datePrefix,
        menu_section_label: DEFAULT_POSTER_TEXTS.menuSectionLabel,
        menu_text: getActiveMenuText(),
        pm_section_label: DEFAULT_POSTER_TEXTS.pmSectionLabel,
        total_penerima: Number((mv && woMenusList.value.length > 1 ? mv.total_pm : null) ?? (props.totalPenerimaNormal || props.workOrder?.total_pm || 0)),
        pm_unit_label: DEFAULT_POSTER_TEXTS.pmUnitLabel,
        pb_title: DEFAULT_POSTER_TEXTS.pbTitle,
        pb_subtitle: DEFAULT_POSTER_TEXTS.pbSubtitle,
        pk_title: DEFAULT_POSTER_TEXTS.pkTitle,
        pk_subtitle: DEFAULT_POSTER_TEXTS.pkSubtitle,
        left_tags_text: DEFAULT_POSTER_TEXTS.leftTags.join(", "),
        right_sign_text: DEFAULT_POSTER_TEXTS.rightSignLines.join(" "),
    };
    if (!keepPhotos) {
        resetPhotoHoldersOnly();
    }
}

function hydrateFromSavedOrWo() {
    resetPhotoHoldersOnly();
    syncFromWo({ keepPhotos: true });

    const rawSaved = props.workOrder?.desain_menu_config;
    const saved =
        rawSaved && typeof rawSaved === "object"
            ? rawSaved.by_menu && typeof rawSaved.by_menu === "object"
                ? rawSaved.by_menu[activeMenuKey.value] || (activeMenuKey.value === "menu_1" ? rawSaved : null)
                : activeMenuKey.value === "menu_1" || !rawSaved.menu_key || rawSaved.menu_key === activeMenuKey.value
                  ? rawSaved
                  : null
            : null;
    if (!saved || typeof saved !== "object") {
        selectedTemplateId.value = "template_1";
        return;
    }

    const validTemplateIds = MENU_POSTER_TEMPLATES.map((t) => t.id);
    selectedTemplateId.value =
        saved.template_id && validTemplateIds.includes(saved.template_id)
            ? saved.template_id
            : "template_1";

    const oldRightText = Array.isArray(saved.right_sign_lines)
        ? saved.right_sign_lines.join(" ").trim()
        : "";
    const isOldRightDefault =
        oldRightText === "Makan Bergizi Bersama MBG ♥" ||
        oldRightText === "Makan Bergizi Bersama MBG";

    formConfig.value = {
        poster_title: saved.poster_title || formConfig.value.poster_title,
        nama_sppg: saved.nama_sppg ?? formConfig.value.nama_sppg,
        nama_yayasan: saved.nama_yayasan ?? formConfig.value.nama_yayasan,
        tanggal_label:
            saved.tanggal_label && saved.tanggal_label.includes(",")
                ? saved.tanggal_label
                : formConfig.value.tanggal_label,
        date_prefix:
            saved.date_prefix && saved.date_prefix !== "Tanggal :"
                ? saved.date_prefix
                : formConfig.value.date_prefix,
        menu_section_label:
            saved.menu_section_label && saved.menu_section_label !== "Nama Menu :"
                ? saved.menu_section_label
                : formConfig.value.menu_section_label,
        menu_text: saved.menu_text || formConfig.value.menu_text,
        pm_section_label: saved.pm_section_label || formConfig.value.pm_section_label,
        total_penerima:
            saved.total_penerima !== undefined && saved.total_penerima !== null
                ? Number(saved.total_penerima)
                : formConfig.value.total_penerima,
        pm_unit_label:
            saved.pm_unit_label && saved.pm_unit_label !== "Orang"
                ? saved.pm_unit_label
                : formConfig.value.pm_unit_label,
        pb_title: saved.pb_title || formConfig.value.pb_title,
        pb_subtitle: saved.pb_subtitle || formConfig.value.pb_subtitle,
        pk_title: saved.pk_title || formConfig.value.pk_title,
        pk_subtitle: saved.pk_subtitle || formConfig.value.pk_subtitle,
        left_tags_text: Array.isArray(saved.left_tags)
            ? saved.left_tags.join(", ")
            : formConfig.value.left_tags_text,
        right_sign_text:
            oldRightText && !isOldRightDefault
                ? oldRightText
                : formConfig.value.right_sign_text,
    };

    if (saved.pb_photo_url) {
        photoSlots.value.pb = {
            rawUrl: saved.pb_photo_url,
            previewUrl: saved.pb_photo_url,
            croppedFile: null,
            dirty: false,
            cleared: false,
            fileName: "menu-porsi-besar.jpg",
        };
    }
    if (saved.pk_photo_url) {
        photoSlots.value.pk = {
            rawUrl: saved.pk_photo_url,
            previewUrl: saved.pk_photo_url,
            croppedFile: null,
            dirty: false,
            cleared: false,
            fileName: "menu-porsi-kecil.jpg",
        };
    }
    if (saved.extra_logo_url) {
        extraLogoState.value = {
            url: saved.extra_logo_url,
            file: null,
            dirty: false,
            cleared: false,
            name: "Logo Tambahan Tersimpan",
        };
    }
}

watch(
    () => [props.show, props.workOrder?.id, props.selectedDate],
    ([open]) => {
        if (open) {
            missingPhotoAttempt.value = false;
            mobileTab.value = "editor";
            hydrateFromSavedOrWo();
            nextTick(renderPreviewCanvas);
        }
    },
    { immediate: true },
);

const posterPayload = computed(() => {
    const leftTags = String(formConfig.value.left_tags_text || "")
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean);
    const rightWords = String(formConfig.value.right_sign_text || "")
        .split(/\r?\n|\s+/)
        .map((s) => s.trim())
        .filter(Boolean);

    return {
        templateId: selectedTemplateId.value || "template_1",
        posterTitle: formConfig.value.poster_title || DEFAULT_POSTER_TEXTS.posterTitle,
        namaSppg: formConfig.value.nama_sppg,
        namaYayasan: formConfig.value.nama_yayasan,
        tanggalLabel: formConfig.value.tanggal_label,
        datePrefix: formConfig.value.date_prefix,
        menuSectionLabel: formConfig.value.menu_section_label,
        menuText: formConfig.value.menu_text,
        menuItems: Array.isArray(props.menuItems) ? props.menuItems : [],
        recipientSummary: props.recipientSummary || {
            groupNames: [],
            tkPaud: 0,
            sdMi: 0,
            smpMts: 0,
            smaMa: 0,
            posyandu3B: 0,
        },
        pmSectionLabel: formConfig.value.pm_section_label,
        pmUnitLabel: formConfig.value.pm_unit_label,
        totalPenerima: Number(formConfig.value.total_penerima || 0),
        pbTitle: formConfig.value.pb_title,
        pbSubtitle: formConfig.value.pb_subtitle,
        pkTitle: formConfig.value.pk_title,
        pkSubtitle: formConfig.value.pk_subtitle,
        leftTags: leftTags.length ? leftTags : DEFAULT_POSTER_TEXTS.leftTags,
        rightSignLines: rightWords.length ? rightWords : DEFAULT_POSTER_TEXTS.rightSignLines,
        nutritionFields: DEFAULT_NUTRITION_FIELDS,
        cardThemes: DEFAULT_CARD_THEMES,
        akgPB: activeAkgPB.value || {},
        akgPK: activeAkgPK.value || {},
    };
});

async function resolvePosterImages() {
    const [kopKiri, kopKanan] = await Promise.all([
        resolveLogoForExport("kop_kiri", { enforceRequired: false }),
        resolveLogoForExport("kop_kanan", { enforceRequired: false }),
    ]);

    const [
        logoLeftImg,
        logoRightImg,
        logoExtraImg,
        photoPBImg,
        photoPKImg,
    ] = await Promise.all([
        !kopKiri?.isBlank ? loadHtmlImage(kopKiri.dataUrl) : Promise.resolve(null),
        !kopKanan?.isBlank ? loadHtmlImage(kopKanan.dataUrl) : Promise.resolve(null),
        extraLogoState.value.url ? loadHtmlImage(extraLogoState.value.url) : Promise.resolve(null),
        photoSlots.value.pb.previewUrl ? loadHtmlImage(photoSlots.value.pb.previewUrl) : Promise.resolve(null),
        photoSlots.value.pk.previewUrl ? loadHtmlImage(photoSlots.value.pk.previewUrl) : Promise.resolve(null),
    ]);

    return {
        logoLeftImg,
        logoRightImg,
        logoExtraImg,
        photoPBImg,
        photoPKImg,
    };
}

let renderSequence = 0;
async function renderPreviewCanvas() {
    const canvas = previewCanvasRef.value;
    if (!canvas || !props.show) return;
    const seq = ++renderSequence;
    const [, imgs] = await Promise.all([
        ensurePosterFontsLoaded(),
        resolvePosterImages(),
    ]);
    if (seq !== renderSequence) return;
    drawMenuPosterToCanvas(canvas, posterPayload.value, imgs, {
        showEmptyPrompt: true,
    });
}

watch(
    [
        posterPayload,
        () => photoSlots.value.pb.previewUrl,
        () => photoSlots.value.pk.previewUrl,
        () => extraLogoState.value.url,
    ],
    () => {
        if (props.show) {
            nextTick(renderPreviewCanvas);
        }
    },
    { deep: true },
);

// ─── Alur Foto (Galeri / Kamera Langsung -> Cropper 4:3 Landscape) ────────────
function openGalleryPicker(target) {
    missingPhotoAttempt.value = false;
    const input = galleryInputRefs.value?.[target];
    input?.click?.();
}

function openCameraModal(target) {
    missingPhotoAttempt.value = false;
    cameraTarget.value = target;
    isCameraOpen.value = true;
}

function onCameraFallbackFile() {
    const t = cameraTarget.value;
    isCameraOpen.value = false;
    if (t) openGalleryPicker(t);
}

function startCropFromFile(file, target) {
    if (!file) return;
    if (!String(file.type || "").startsWith("image/") && !/\.(jpg|jpeg|png|webp|bmp)$/i.test(file.name || "")) {
        toast.error("Berkas foto menu harus berupa gambar (JPG, PNG, WEBP).");
        return;
    }

    const objUrl = URL.createObjectURL(file);
    if (cropState.value.tempObjectUrl) {
        revokeUrl(cropState.value.tempObjectUrl);
    }
    cropState.value = {
        show: true,
        target,
        imageSrc: objUrl,
        fileName: file.name || `foto-menu-${target}.jpg`,
        tempObjectUrl: objUrl,
        initialRemoveBg: false,
    };
}

function onGalleryFileChange(event, target) {
    const file = event?.target?.files?.[0];
    if (event?.target) event.target.value = "";
    if (!file) return;
    startCropFromFile(file, target);
}

function onCameraCaptured(file) {
    const target = cameraTarget.value || "pb";
    isCameraOpen.value = false;
    startCropFromFile(file, target);
}

function recropExistingPhoto(target, initialRemoveBg = false) {
    const slot = photoSlots.value[target];
    if (!slot?.rawUrl) return;
    cropState.value = {
        show: true,
        target,
        imageSrc: slot.rawUrl,
        fileName: slot.fileName || `foto-menu-${target}.jpg`,
        tempObjectUrl: "",
        initialRemoveBg: Boolean(initialRemoveBg),
    };
}

function closeCropper() {
    if (cropState.value.tempObjectUrl) {
        revokeUrl(cropState.value.tempObjectUrl);
    }
    cropState.value = {
        show: false,
        target: null,
        imageSrc: "",
        fileName: "foto-menu.jpg",
        tempObjectUrl: "",
        initialRemoveBg: false,
    };
}

function handleCropConfirmed(croppedFile) {
    const target = cropState.value.target;
    const sourceRawUrl = cropState.value.imageSrc;
    const isFreshUpload = Boolean(cropState.value.tempObjectUrl);
    const croppedObjUrl = URL.createObjectURL(croppedFile);

    const prev = photoSlots.value[target];
    if (prev.previewUrl) revokeUrl(prev.previewUrl);
    if (isFreshUpload && prev.rawUrl && prev.rawUrl !== sourceRawUrl) {
        revokeUrl(prev.rawUrl);
    }

    photoSlots.value[target] = {
        rawUrl: isFreshUpload ? sourceRawUrl : prev.rawUrl,
        previewUrl: croppedObjUrl,
        croppedFile,
        dirty: true,
        cleared: false,
        fileName: croppedFile.name || `foto-menu-${target}.jpg`,
    };

    cropState.value = {
        show: false,
        target: null,
        imageSrc: "",
        fileName: "foto-menu.jpg",
        tempObjectUrl: "",
    };
}

function removeMenuPhoto(target) {
    const prev = photoSlots.value[target];
    revokeUrl(prev.rawUrl);
    revokeUrl(prev.previewUrl);
    photoSlots.value[target] = {
        ...emptyPhotoSlot(target),
        cleared: true,
    };
}

// Logo Tambahan opsional (mis. SLHS)
function onExtraLogoChange(event) {
    const file = event?.target?.files?.[0];
    if (event?.target) event.target.value = "";
    if (!file) return;
    revokeUrl(extraLogoState.value.url);
    extraLogoState.value = {
        url: URL.createObjectURL(file),
        file,
        dirty: true,
        cleared: false,
        name: file.name,
    };
}

function clearExtraLogo() {
    revokeUrl(extraLogoState.value.url);
    extraLogoState.value = {
        url: "",
        file: null,
        dirty: false,
        cleared: true,
        name: "",
    };
}

async function prepareUnder100KbImageFile(file, fallbackName) {
    if (!file) return null;
    if (file.size <= ASSET_MAX_IMAGE_BYTES) return file;
    const compressed = await compressImageToMaxBytes(file, ASSET_MAX_IMAGE_BYTES);
    return compressed.file || new File([compressed], fallbackName, { type: "image/jpeg" });
}

async function handleSaveToDokumentasi() {
    if (isSaving.value || isDownloading.value) return;
    missingPhotoAttempt.value = false;

    if (!props.workOrder?.id) {
        toast.error("Work Order tidak ditemukan untuk tanggal ini.");
        return;
    }
    if (!photoSlots.value.pb.previewUrl || !photoSlots.value.pk.previewUrl) {
        missingPhotoAttempt.value = true;
        toast.error("Masukkan foto menu Porsi Besar (PB) dan Porsi Kecil (PK) terlebih dahulu sebelum menyimpan.");
        return;
    }

    const ok = await confirmLogoWarningIfNeeded(
        ["kop_kiri", "kop_kanan"],
        "Simpan Desain Gambar Menu Harian",
    );
    if (!ok) return;

    isSaving.value = true;
    try {
        const imgs = await resolvePosterImages();
        const rawPosterBlob = await exportMenuPosterJpgBlob(posterPayload.value, imgs);
        const safeDate = (props.selectedDate || "harian").replace(/[^0-9-]/g, "");
        const rawPosterFile = new File([rawPosterBlob], `Menu_MBG_${safeDate}.jpg`, {
            type: "image/jpeg",
        });

        // Kompres hasil desain menu agar lolos limit <= 100 KB pada Dokumentasi Foto WO
        const compressedPosterFile = await prepareUnder100KbImageFile(
            rawPosterFile,
            `Menu_MBG_${safeDate}.jpg`,
        );

        const fd = new FormData();
        fd.append("poster_file", compressedPosterFile, compressedPosterFile.name);

        if (photoSlots.value.pb.dirty && photoSlots.value.pb.croppedFile) {
            const pbExt = String(photoSlots.value.pb.croppedFile.type || "").includes("webp")
                ? "webp"
                : String(photoSlots.value.pb.croppedFile.type || "").includes("png")
                  ? "png"
                  : "jpg";
            const pbUpload = await prepareUnder100KbImageFile(
                photoSlots.value.pb.croppedFile,
                `pb_${safeDate}.${pbExt}`,
            );
            fd.append("pb_photo", pbUpload, pbUpload.name);
        } else if (photoSlots.value.pb.cleared) {
            fd.append("clear_pb_photo", "1");
        }

        if (photoSlots.value.pk.dirty && photoSlots.value.pk.croppedFile) {
            const pkExt = String(photoSlots.value.pk.croppedFile.type || "").includes("webp")
                ? "webp"
                : String(photoSlots.value.pk.croppedFile.type || "").includes("png")
                  ? "png"
                  : "jpg";
            const pkUpload = await prepareUnder100KbImageFile(
                photoSlots.value.pk.croppedFile,
                `pk_${safeDate}.${pkExt}`,
            );
            fd.append("pk_photo", pkUpload, pkUpload.name);
        } else if (photoSlots.value.pk.cleared) {
            fd.append("clear_pk_photo", "1");
        }

        if (extraLogoState.value.dirty && extraLogoState.value.file) {
            const extraUpload = await prepareUnder100KbImageFile(
                extraLogoState.value.file,
                "extra_logo.png",
            );
            fd.append("extra_logo", extraUpload, extraUpload.name);
        } else if (extraLogoState.value.cleared) {
            fd.append("clear_extra_logo", "1");
        }

        const configToSave = {
            menu_key: activeMenuKey.value || "menu_1",
            template_id: selectedTemplateId.value || "template_1",
            poster_title: formConfig.value.poster_title,
            nama_sppg: formConfig.value.nama_sppg,
            nama_yayasan: formConfig.value.nama_yayasan,
            tanggal_label: formConfig.value.tanggal_label,
            date_prefix: formConfig.value.date_prefix,
            menu_section_label: formConfig.value.menu_section_label,
            menu_text: formConfig.value.menu_text,
            pm_section_label: formConfig.value.pm_section_label,
            total_penerima: Number(formConfig.value.total_penerima || 0),
            pm_unit_label: formConfig.value.pm_unit_label,
            pb_title: formConfig.value.pb_title,
            pb_subtitle: formConfig.value.pb_subtitle,
            pk_title: formConfig.value.pk_title,
            pk_subtitle: formConfig.value.pk_subtitle,
            left_tags: posterPayload.value.leftTags,
            right_sign_lines: posterPayload.value.rightSignLines,
        };
        fd.append("config", JSON.stringify(configToSave));

        const res = await window.axios.post(
            route("laporan.harian.desain-menu.save", { workOrder: props.workOrder.id }),
            fd,
            { headers: { "Content-Type": "multipart/form-data" } },
        );

        const data = res?.data || {};
        if (!data.success) {
            throw new Error(data.message || "Gagal menyimpan desain menu harian.");
        }

        // Reset flag dirty karena sudah tersimpan di server & Cloudflare R2
        for (const side of ["pb", "pk"]) {
            const urlFromServer = data.desain_menu_config?.[`${side}_photo_url`] || "";
            if (urlFromServer) {
                revokeUrl(photoSlots.value[side].rawUrl);
                revokeUrl(photoSlots.value[side].previewUrl);
                photoSlots.value[side] = {
                    rawUrl: urlFromServer,
                    previewUrl: urlFromServer,
                    croppedFile: null,
                    dirty: false,
                    cleared: false,
                    fileName: `menu-porsi-${side === "pb" ? "besar" : "kecil"}.jpg`,
                };
            }
        }
        if (data.desain_menu_config?.extra_logo_url) {
            revokeUrl(extraLogoState.value.url);
            extraLogoState.value = {
                url: data.desain_menu_config.extra_logo_url,
                file: null,
                dirty: false,
                cleared: false,
                name: "Logo Tambahan Tersimpan",
            };
        }

        const savedMsg = data.message || "Desain menu berhasil disimpan dan disinkronkan ke Dokumentasi Foto.";
        toast.success(savedMsg);

        emit("saved", {
            desain_menu_config: data.desain_menu_config,
            dokumentasi_files: data.dokumentasi_files,
            message: savedMsg,
        });
    } catch (err) {
        toast.error(
            err?.response?.data?.message ||
            err?.message ||
            "Gagal menyimpan desain menu ke Dokumentasi Foto."
        );
    } finally {
        isSaving.value = false;
    }
}

async function handleDownloadJpg() {
    missingPhotoAttempt.value = false;

    if (!photoSlots.value.pb.previewUrl || !photoSlots.value.pk.previewUrl) {
        missingPhotoAttempt.value = true;
        toast.error("Masukkan foto menu Porsi Besar (PB) dan Porsi Kecil (PK) terlebih dahulu agar desain menu lengkap.");
        return;
    }

    const ok = await confirmLogoWarningIfNeeded(
        ["kop_kiri", "kop_kanan"],
        "Desain Gambar Menu Harian (.JPG)",
    );
    if (!ok) return;

    isDownloading.value = true;
    try {
        const imgs = await resolvePosterImages();
        const blob = await exportMenuPosterJpgBlob(posterPayload.value, imgs);
        const safeDate = (props.selectedDate || "harian").replace(/[^0-9-]/g, "");
        const menuSuffix = woMenusList.value.length > 1 ? `_${activeMenuKey.value}` : "";
        const filename = `Menu_MBG_${safeDate}${menuSuffix}.jpg`;

        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => URL.revokeObjectURL(url), 1000);

        toast.success(`Desain menu berhasil diunduh sebagai ${filename} (1080 × 1350 px • JPG).`);
    } catch (err) {
        toast.error(err?.message || "Gagal mengekspor desain gambar menu JPG.");
    } finally {
        isDownloading.value = false;
    }
}

onBeforeUnmount(() => {
    resetPhotoHoldersOnly();
    if (cropState.value.tempObjectUrl) {
        revokeUrl(cropState.value.tempObjectUrl);
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            role="dialog"
            aria-modal="true"
            aria-labelledby="menu-design-modal-title"
            @keydown.esc="!isDownloading && !isSaving && emit('close')"
            class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/70 p-2 sm:p-4 overflow-y-auto"
            @click.self="!isDownloading && !isSaving && emit('close')"
        >
            <div class="w-full max-w-6xl rounded-xl sm:rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden flex flex-col h-[95dvh] sm:h-[92vh] max-h-[95dvh] sm:max-h-[92vh] my-auto">
                <!-- Header -->
                <div class="px-3.5 sm:px-6 py-2.5 sm:py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2.5 shrink-0 flex-wrap">
                    <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                        <div class="h-9 w-9 sm:h-10 sm:w-10 rounded-xl bg-amber-700 text-white flex items-center justify-center shadow-xs shrink-0">
                            <ImageIcon class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                                <h2 id="menu-design-modal-title" class="text-xs sm:text-base font-black text-slate-900 truncate">
                                    Desain Gambar Menu Harian
                                </h2>
                                <span class="hidden sm:inline-flex px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-extrabold">
                                    Portrait 4:5 (1080 × 1350) • JPG
                                </span>
                                <span class="hidden md:inline-flex px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold">
                                    Khusus Porsi Normal
                                </span>
                                <span
                                    v-if="hasSavedDesign"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-300 text-[9.5px] sm:text-[10px] font-extrabold"
                                >
                                    <CheckCircle2 class="w-3 h-3 shrink-0" />
                                    <span class="truncate max-w-[140px] sm:max-w-none">Tersimpan</span>
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 truncate mt-0.5">
                                Otomatis dari WO ({{ workOrder?.nomor_wo || "-" }}) • Portrait 4:5 (1080 × 1350 px) JPG
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 shrink-0">
                        <div v-if="woMenusList.length > 1" class="inline-flex items-center gap-1 bg-slate-200/70 p-1 rounded-xl">
                            <button
                                v-for="(mv, mIdx) in woMenusList"
                                :key="mv.menu_key || mIdx"
                                type="button"
                                @click="switchPosterMenu(mv.menu_key || `menu_${mIdx + 1}`)"
                                :class="[
                                    'px-3 py-1 rounded-lg text-[11px] font-black transition-all cursor-pointer',
                                    activeMenuKey === (mv.menu_key || `menu_${mIdx + 1}`)
                                        ? 'bg-amber-700 text-white shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                {{ mv.label || `Menu ${mIdx + 1}` }}
                            </button>
                        </div>
                        <button
                            type="button"
                            @click="emit('close')"
                            aria-label="Tutup modal desain menu harian"
                            :disabled="isDownloading || isSaving"
                            class="p-1.5 sm:p-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 transition cursor-pointer shrink-0 disabled:opacity-50"
                        >
                            <X class="w-5 h-5" />
                        </button>
                    </div>
                </div>

                <!-- Switcher Khusus Tampilan HP (< lg) -->
                <div class="lg:hidden grid grid-cols-2 gap-1.5 px-3 py-2 bg-slate-100 border-b border-slate-200 shrink-0">
                    <button
                        type="button"
                        @click="mobileTab = 'editor'"
                        :class="[
                            'py-2 px-2.5 rounded-xl text-xs font-extrabold transition flex items-center justify-center gap-1.5 cursor-pointer',
                            mobileTab === 'editor'
                                ? 'bg-white text-slate-900 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        <ImageIcon class="w-3.5 h-3.5" />
                        <span>1. Foto &amp; Data</span>
                    </button>
                    <button
                        type="button"
                        @click="mobileTab = 'preview'; nextTick(renderPreviewCanvas)"
                        :class="[
                            'py-2 px-2.5 rounded-xl text-xs font-extrabold transition flex items-center justify-center gap-1.5 cursor-pointer',
                            mobileTab === 'preview'
                                ? 'bg-white text-primary shadow-xs'
                                : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        <LayoutGrid class="w-3.5 h-3.5" />
                        <span>2. Pratinjau Hasil</span>
                    </button>
                </div>

                <!-- Body 2 Kolom: Kiri Scroll Independen, Kanan Fixed Diam (Desktop lg+) -->
                <div class="flex-1 min-h-0 flex flex-col lg:grid lg:grid-cols-12 overflow-y-auto lg:overflow-hidden bg-slate-50/70">
                    <!-- Kolom Kiri: Scrollable secara independen di desktop & tab 'editor' di HP -->
                    <div
                        :class="[
                            'lg:col-span-5 lg:h-full lg:overflow-y-auto p-3 sm:p-5 space-y-4 lg:border-r lg:border-slate-200',
                            mobileTab === 'editor' ? 'block' : 'hidden lg:block',
                        ]"
                    >
                        <!-- Pilihan Template Desain (Default: Template 1) -->
                        <div class="p-3.5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                                    <LayoutGrid class="w-3.5 h-3.5 text-indigo-600" />
                                    <span>Pilih Template Desain ({{ MENU_POSTER_TEMPLATES.length }})</span>
                                </span>
                                <span class="text-[10.5px] font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200/80 truncate max-w-[165px]">
                                    {{ MENU_POSTER_TEMPLATES.find((t) => t.id === selectedTemplateId)?.name || "Ceria Nusantara" }}
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 max-h-[228px] overflow-y-auto pr-1">
                                <button
                                    v-for="(tpl, idx) in MENU_POSTER_TEMPLATES"
                                    :key="tpl.id"
                                    type="button"
                                    @click="selectedTemplateId = tpl.id"
                                    :class="[
                                        'group relative text-left p-2 rounded-xl border transition cursor-pointer flex flex-col gap-1.5',
                                        selectedTemplateId === tpl.id
                                            ? 'border-indigo-500 bg-indigo-50/70 ring-1 ring-indigo-400 shadow-2xs'
                                            : 'border-slate-200 bg-slate-50/50 hover:border-slate-300 hover:bg-white',
                                    ]"
                                >
                                    <!-- Mini Palette Bar Preview -->
                                    <div class="w-full h-3 rounded-md overflow-hidden flex border border-slate-200/70">
                                        <span
                                            v-for="(hex, cIdx) in tpl.colors"
                                            :key="cIdx"
                                            class="flex-1 h-full"
                                            :style="{ backgroundColor: hex }"
                                        ></span>
                                    </div>
                                    <div class="flex items-start justify-between gap-1 min-w-0">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1 flex-wrap">
                                                <span class="text-[11px] font-extrabold text-slate-800 leading-tight truncate">
                                                    {{ idx + 1 }}. {{ tpl.name }}
                                                </span>
                                                <span
                                                    v-if="tpl.isDefault"
                                                    class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase tracking-tight bg-amber-100 text-amber-800 border border-amber-200"
                                                >
                                                    Default
                                                </span>
                                            </div>
                                            <p class="text-[10.5px] text-slate-600 truncate mt-0.5">
                                                {{ tpl.category }}
                                            </p>
                                        </div>
                                        <span
                                            v-if="selectedTemplateId === tpl.id"
                                            class="h-4 w-4 rounded-md bg-indigo-600 text-white flex items-center justify-center shrink-0 mt-0.5"
                                        >
                                            <Check class="w-2.5 h-2.5" />
                                        </span>
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Info Sinkron WO -->
                        <div class="p-3.5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-2 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 font-extrabold text-slate-800">
                                    <Utensils class="w-3.5 h-3.5 text-amber-600" />
                                    <span>Data Otomatis dari WO</span>
                                </span>
                                <span class="text-[10.5px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                    {{ workOrder?.nomor_wo || "-" }}
                                </span>
                            </div>
                            <p class="text-[11.5px] font-bold text-slate-800 leading-snug">
                                {{ formConfig.menu_text }}
                            </p>
                            <div class="grid grid-cols-2 gap-2 pt-1 text-[10.5px] text-slate-600">
                                <div class="p-2 rounded-xl bg-rose-50/70 border border-rose-200/80">
                                    <span class="font-extrabold text-rose-800 block">Gizi {{ formConfig.pb_title }}</span>
                                    <span>{{ activeAkgPB?.energi || 0 }} kkal • P {{ activeAkgPB?.protein || 0 }}g</span>
                                </div>
                                <div class="p-2 rounded-xl bg-sky-50/70 border border-sky-200/80">
                                    <span class="font-extrabold text-sky-800 block">Gizi {{ formConfig.pk_title }}</span>
                                    <span>{{ activeAkgPK?.energi || 0 }} kkal • P {{ activeAkgPK?.protein || 0 }}g</span>
                                </div>
                            </div>
                        </div>

                        <!-- Loop Dinamis Kartu Upload + Cropper PB & PK -->
                        <div
                            v-for="card in portionCardsMeta"
                            :key="card.key"
                            :class="[
                                'p-4 rounded-2xl bg-white border shadow-2xs space-y-3',
                                !photoSlots[card.key].previewUrl && missingPhotoAttempt
                                    ? 'border-rose-300 ring-1 ring-rose-200'
                                    : card.cardBorder,
                            ]"
                        >
                            <input
                                :ref="(el) => { if (el) galleryInputRefs[card.key] = el; }"
                                type="file"
                                accept="image/*"
                                class="hidden"
                                @change="(e) => onGalleryFileChange(e, card.key)"
                            />

                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h3 :class="['text-xs font-black flex items-center gap-1.5', card.headingText]">
                                        <span :class="['h-2.5 w-2.5 rounded-sm', card.accentDot]"></span>
                                        <span>{{ card.badgeText }}</span>
                                    </h3>
                                    <p class="text-[11px] text-slate-600">Format 4:3 + opsional hapus background (remove BG)</p>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span
                                        v-if="photoSlots[card.key].previewUrl && /\.(webp|png)$/i.test(photoSlots[card.key].fileName || '')"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold"
                                    >
                                        <Scissors class="w-3 h-3" />
                                        <span>Tanpa BG</span>
                                    </span>
                                    <span
                                        v-if="photoSlots[card.key].previewUrl"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold"
                                    >
                                        <CheckCircle2 class="w-3 h-3" />
                                        <span>Siap</span>
                                    </span>
                                </div>
                            </div>

                            <div
                                :class="[
                                    'relative aspect-[4/3] w-full rounded-xl overflow-hidden border-2 border-dashed flex items-center justify-center',
                                    photoSlots[card.key].previewUrl ? 'bg-slate-100' : card.boxBg,
                                ]"
                                :style="
                                    photoSlots[card.key].previewUrl
                                        ? {
                                              backgroundImage:
                                                  'linear-gradient(45deg, #e2e8f0 25%, transparent 25%), linear-gradient(-45deg, #e2e8f0 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e2e8f0 75%), linear-gradient(-45deg, transparent 75%, #e2e8f0 75%)',
                                              backgroundSize: '16px 16px',
                                              backgroundPosition: '0 0, 0 8px, 8px -8px, -8px 0px',
                                          }
                                        : {}
                                "
                            >
                                <img
                                    v-if="photoSlots[card.key].previewUrl"
                                    :src="photoSlots[card.key].previewUrl"
                                    :alt="`Preview ${card.title}`"
                                    width="400"
                                    height="300"
                                    class="w-full h-full object-cover"
                                />
                                <div v-else class="text-center p-4 space-y-1">
                                    <ImageIcon :class="['w-8 h-8 mx-auto', card.emptyIcon]" />
                                    <p :class="['text-[11px] font-bold', card.emptyTitle]">Belum ada foto {{ card.title }}</p>
                                    <p class="text-[10.5px] text-slate-600">Pilih Kamera atau Galeri di bawah</p>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="openCameraModal(card.key)"
                                    :class="['inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold shadow-2xs transition cursor-pointer', card.primaryBtn]"
                                >
                                    <Camera class="w-3.5 h-3.5" />
                                    <span>Foto Langsung</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openGalleryPicker(card.key)"
                                    :class="['inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border text-xs font-bold transition cursor-pointer', card.secondaryBtn]"
                                >
                                    <ImageIcon class="w-3.5 h-3.5" />
                                    <span>Pilih dari Galeri</span>
                                </button>
                            </div>

                            <div v-if="photoSlots[card.key].previewUrl" class="flex flex-wrap items-center justify-end gap-1.5 pt-1">
                                <button
                                    type="button"
                                    @click="recropExistingPhoto(card.key, true)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50/80 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                                >
                                    <Scissors class="w-3 h-3" />
                                    <span>Hapus BG</span>
                                </button>
                                <button
                                    type="button"
                                    @click="recropExistingPhoto(card.key, false)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 text-[11px] font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                >
                                    <Crop class="w-3 h-3" />
                                    <span>Crop Ulang</span>
                                </button>
                                <button
                                    type="button"
                                    @click="removeMenuPhoto(card.key)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 text-[11px] font-bold text-rose-600 hover:bg-rose-50 cursor-pointer"
                                >
                                    <Trash2 class="w-3 h-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom Kanan: Fixed Diam di Desktop (lg+), Pratinjau Penuh 4:5 Portrait -->
                    <div
                        :class="[
                            'lg:col-span-7 lg:h-full lg:overflow-hidden p-3 sm:p-5 flex flex-col gap-3 min-h-0',
                            mobileTab === 'preview' ? 'flex' : 'hidden lg:flex',
                        ]"
                    >
                        <div class="p-3 sm:p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs flex flex-col items-center gap-2.5 flex-1 min-h-0">
                            <div class="w-full flex items-center justify-between text-[11px] sm:text-xs text-slate-600 shrink-0">
                                <span class="font-bold">Pratinjau Hasil Desain (Portrait 4:5)</span>
                                <span class="font-mono text-[10.5px] text-slate-600">1080 × 1350 • .JPG</span>
                            </div>

                            <div class="flex-1 min-h-0 w-full flex items-center justify-center overflow-hidden p-0.5">
                                <div class="h-full max-h-full w-auto max-w-full aspect-[4/5] rounded-2xl overflow-hidden border border-slate-200 shadow-md bg-slate-100">
                                    <canvas
                                        ref="previewCanvasRef"
                                        class="w-full h-full block"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Responsif Desktop & HP -->
                <div class="px-3.5 sm:px-6 py-2.5 sm:py-3 bg-white border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 shrink-0">
                    <p class="hidden xl:block text-[11px] text-slate-600">
                        2 Logo atas otomatis dari Aset Digital SPPG; menyimpan akan menyinkronkan gambar ke <strong>Dokumentasi Foto</strong> WO.
                    </p>
                    <div class="grid grid-cols-1 sm:flex sm:flex-wrap items-center gap-2 w-full sm:w-auto sm:ml-auto">
                        <div class="grid grid-cols-2 sm:contents gap-2">
                            <button
                                type="button"
                                @click="emit('close')"
                                :disabled="isDownloading || isSaving"
                                class="px-3 sm:px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer disabled:opacity-50 text-center"
                            >
                                Tutup
                            </button>
                            <button
                                type="button"
                                @click="handleDownloadJpg"
                                :disabled="isDownloading || isSaving"
                                class="inline-flex items-center justify-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl border border-primary/30 bg-primary/10 hover:bg-primary/15 text-primary text-xs font-extrabold transition cursor-pointer disabled:opacity-60"
                            >
                                <Loader2 v-if="isDownloading" class="w-4 h-4 animate-spin shrink-0" />
                                <Download v-else class="w-4 h-4 shrink-0" />
                                <span class="truncate">{{ isDownloading ? "Memproses..." : "Unduh JPG" }}</span>
                            </button>
                        </div>
                        <button
                            type="button"
                            @click="handleSaveToDokumentasi"
                            :disabled="isSaving || isDownloading"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2.5 sm:py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs font-extrabold shadow-xs transition cursor-pointer disabled:opacity-60"
                        >
                            <Loader2 v-if="isSaving" class="w-4 h-4 animate-spin shrink-0" />
                            <Save v-else class="w-4 h-4 shrink-0" />
                            <span class="truncate">
                                {{
                                    isSaving
                                        ? "Menyimpan..."
                                        : hasSavedDesign
                                          ? "Simpan & Perbarui Dokumentasi"
                                          : "Simpan & Masukkan Dokumentasi"
                                }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- Modal Kamera Langsung -->
    <CameraCaptureModal
        :show="isCameraOpen"
        :title="cameraTarget === 'pb' ? `Ambil Foto ${formConfig.pb_title}` : `Ambil Foto ${formConfig.pk_title}`"
        z-index-class="z-[120]"
        @close="isCameraOpen = false"
        @capture="onCameraCaptured"
        @fallback-file="onCameraFallbackFile"
    />

    <!-- Modal Cropper 4:3 Landscape + Opsi Remove BG Sebelum Foto Masuk ke Desain -->
    <ImageCropModal4x3
        :show="cropState.show"
        :image-src="cropState.imageSrc"
        :file-name="cropState.fileName"
        :aspect-ratio="4 / 3"
        :output-width="1200"
        :output-height="900"
        :allow-remove-bg="true"
        :initial-remove-bg="cropState.initialRemoveBg"
        :title="cropState.target === 'pb' ? `Crop &amp; Edit Foto ${formConfig.pb_title} (4:3)` : `Crop &amp; Edit Foto ${formConfig.pk_title} (4:3)`"
        subtitle="Sesuaikan bingkai 4:3 dan hapus background bila diinginkan sebelum masuk ke desain menu"
        z-index-class="z-[120]"
        @close="closeCropper"
        @confirm="handleCropConfirmed"
    />
</template>
