import {
    LOGO_BGN_BASE64,
    LOGO_BGN_RAW_BASE64,
    LOGO_YAYASAN_BASE64,
    LOGO_YAYASAN_RAW_BASE64,
} from "@/Services/logoBase64Helper";

const STORAGE_KEY_LOGOS = "sipege_resolved_logos_v1";

export const DEFAULT_PUBLIC_SLOT_URLS = {
    kop_kiri: "/images/logo/BGN_LOGO_MAIN.png",
    kop_kanan: "/images/logo/Logo_Yayasan.png",
    label_template_1: "/images/logo/BGN_LOGOTYPE_MAIN.png",
    label_template_2: "/images/logo/label_bgn_logo_template2.png",
    web_logo: "/images/logo/BGN_LOGO_MAIN.png",
};

export const SLOT_DEFAULT_LABELS = {
    kop_kiri: "Logo Kiri Kop Surat (BGN / Utama)",
    kop_kanan: "Logo Kanan Kop Surat (Yayasan / Mitra)",
    label_template_1: "Logo Label Kemasan (Template 1)",
    label_template_2: "Logo Label Kemasan (Template 2)",
    web_logo: "Logo Tampilan Web (Sidebar & Footer)",
};

const FALLBACK_DATA_URLS = {
    kop_kiri: LOGO_BGN_BASE64,
    kop_kanan: LOGO_YAYASAN_BASE64,
    label_template_1: LOGO_BGN_BASE64,
    label_template_2: LOGO_BGN_BASE64,
    web_logo: LOGO_BGN_BASE64,
};

const FALLBACK_RAW_BASE64 = {
    kop_kiri: LOGO_BGN_RAW_BASE64,
    kop_kanan: LOGO_YAYASAN_RAW_BASE64,
    label_template_1: LOGO_BGN_RAW_BASE64,
    label_template_2: LOGO_BGN_RAW_BASE64,
    web_logo: LOGO_BGN_RAW_BASE64,
};

const _resolvedDataCache = new Map();
let _cachedPlaceholderPng = null;
const _cachedPlaceholderSvgMap = new Map();

const TINY_TRANSPARENT_PNG_RAW =
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=";
const TINY_TRANSPARENT_PNG_DATA = `data:image/png;base64,${TINY_TRANSPARENT_PNG_RAW}`;

function utf8ToBase64(str) {
    try {
        if (typeof window !== "undefined" && typeof window.btoa === "function") {
            return window.btoa(unescape(encodeURIComponent(str)));
        }
    } catch {
        // Fallback
    }
    return "";
}

/**
 * Kembalikan Data URL transparan 1x1 (clear/kosong) untuk elemen <img> pratinjau HTML saat logo belum diisi.
 */
export function getPlaceholderLogoSvgDataUrl() {
    return TINY_TRANSPARENT_PNG_DATA;
}

/**
 * Kembalikan penanda objek kosong ({ dataUrl: null, rawBase64: null, isBlank: true })
 * agar slot logo yang belum diisi tidak digambar pada dokumen PDF, Excel, maupun Word (.docx).
 */
export function getPlaceholderLogoPngData() {
    if (_cachedPlaceholderPng) {
        return _cachedPlaceholderPng;
    }

    _cachedPlaceholderPng = {
        dataUrl: null,
        rawBase64: null,
        format: "PNG",
        extension: "png",
        isBlank: true,
    };
    return _cachedPlaceholderPng;
}

/**
 * Sinkronkan peta resolvedLogos dari server Inertia ke memori window & localStorage.
 */
export function syncResolvedLogos(resolvedLogos) {
    if (!resolvedLogos || typeof resolvedLogos !== "object") return;
    if (typeof window !== "undefined") {
        window.__UNIT_LOGOS__ = resolvedLogos;
        try {
            localStorage.setItem(STORAGE_KEY_LOGOS, JSON.stringify(resolvedLogos));
        } catch {
            // Abaikan error quota localStorage
        }
    }
    _resolvedDataCache.clear();
}

/**
 * Ambil seluruh peta slot logo yang tersinkron saat ini.
 */
export function getAllResolvedLogos() {
    if (typeof window !== "undefined") {
        if (window.__UNIT_LOGOS__ && typeof window.__UNIT_LOGOS__ === "object") {
            return window.__UNIT_LOGOS__;
        }
        try {
            const raw = localStorage.getItem(STORAGE_KEY_LOGOS);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === "object") {
                    window.__UNIT_LOGOS__ = parsed;
                    return parsed;
                }
            }
        } catch {
            // Abaikan
        }
    }
    return {};
}

/**
 * Ambil entry metadata logo untuk slot tertentu.
 */
export function getResolvedLogoEntry(slot) {
    const map = getAllResolvedLogos();
    return map?.[slot] || null;
}

/**
 * Periksa apakah slot logo sudah diisi oleh unit SPPG (memilih aset Publik/Pribadi atau mengunggah Pribadi).
 */
export function isSlotLogoFilled(slot) {
    const entry = getResolvedLogoEntry(slot);
    if (!entry) return false;
    return Boolean(entry.is_filled && entry.url);
}

/**
 * Kembalikan daftar slot yang masih kosong dari requiredSlots.
 */
export function getMissingRequiredLogos(requiredSlots = ["kop_kiri", "kop_kanan"]) {
    const map = getAllResolvedLogos();
    const list = Array.isArray(requiredSlots) ? requiredSlots : [requiredSlots];
    const missing = [];

    for (const slotKey of list) {
        const entry = map?.[slotKey];
        if (!entry || !entry.is_filled || !entry.url) {
            missing.push({
                key: slotKey,
                label: entry?.label || SLOT_DEFAULT_LABELS[slotKey] || slotKey,
                short_label: entry?.short_label || slotKey,
                description: entry?.description || "Silakan pilih dari aset atau unggah logo unit di menu Aset Digital.",
            });
        }
    }

    return missing;
}

/**
 * Konfirmasi TERPUSAT (tengah layar) sebelum proses download/export dokumen berjalan.
 * Mengembalikan Promise<boolean>:
 * - true  => semua slot terisi ATAU pengguna menekan "Tetap Download (Placeholder)"
 * - false => pengguna menekan "Batal" atau "Isi / Unggah Logo"
 */
export function confirmLogoWarningIfNeeded(
    requiredSlots = ["kop_kiri", "kop_kanan"],
    docTitle = "Dokumen",
) {
    const map = getAllResolvedLogos();
    if (!map || Object.keys(map).length === 0) {
        return Promise.resolve(true);
    }

    const missingSlots = getMissingRequiredLogos(requiredSlots);
    if (missingSlots.length === 0) {
        return Promise.resolve(true);
    }

    if (typeof window === "undefined") {
        return Promise.resolve(true);
    }

    return new Promise((resolve) => {
        let settled = false;
        const safeResolve = (val) => {
            if (settled) return;
            settled = true;
            resolve(Boolean(val));
        };

        // Jika komponen modal global belum terpasang di DOM (mis. halaman publik), tetap lanjutkan unduhan
        if (!window.__SIPEGE_MISSING_LOGO_OWNER__) {
            safeResolve(true);
            return;
        }

        window.dispatchEvent(
            new CustomEvent("sipege:missing-logos", {
                detail: {
                    docTitle,
                    missingSlots,
                    resolve: safeResolve,
                },
            }),
        );
    });
}

/**
 * Helper kompatibilitas non-blokir.
 */
export function assertRequiredLogosFilled(
    requiredSlots = ["kop_kiri", "kop_kanan"],
    docTitle = "Dokumen",
) {
    const missingSlots = getMissingRequiredLogos(requiredSlots);
    return missingSlots.length === 0;
}

/**
 * Ambil URL aktif untuk kebutuhan tampilan Web UI (Sidebar, Footer, Label Card, Kuitansi).
 * Jika unit belum mengisi/mengunggah slot logo, kembalikan placeholder netral (bukan logo bawaan).
 */
export function getResolvedLogoUrl(slot) {
    const entry = getResolvedLogoEntry(slot);
    if (entry?.is_filled && entry?.url) return entry.url;
    if (slot === "web_logo") return DEFAULT_PUBLIC_SLOT_URLS.web_logo;
    return getPlaceholderLogoSvgDataUrl(slot);
}

function stripDataUrlPrefix(dataUrl) {
    if (typeof dataUrl !== "string") return "";
    const idx = dataUrl.indexOf("base64,");
    return idx >= 0 ? dataUrl.slice(idx + 7) : dataUrl;
}

async function fetchUrlAsPngOrJpegDataUrl(url) {
    if (!url || typeof url !== "string") return null;

    const trimmed = url.trim();
    if (!trimmed) return null;

    if (trimmed.startsWith("data:image/")) {
        const isJpeg = trimmed.startsWith("data:image/jpeg") || trimmed.startsWith("data:image/jpg");
        const isPng = trimmed.startsWith("data:image/png");
        if (isJpeg || isPng) {
            return {
                dataUrl: trimmed,
                rawBase64: stripDataUrlPrefix(trimmed),
                format: isJpeg ? "JPEG" : "PNG",
                extension: isJpeg ? "jpeg" : "png",
            };
        }
    }

    if (_resolvedDataCache.has(trimmed)) {
        return _resolvedDataCache.get(trimmed);
    }

    const promise = (async () => {
        try {
            const res = await fetch(trimmed, { credentials: "same-origin" });
            if (!res.ok) return null;
            const blob = await res.blob();
            if (!blob || blob.size === 0) return null;

            const mime = (blob.type || "").toLowerCase();
            if (mime === "application/pdf") return null;

            if (mime === "image/png" || mime === "image/jpeg" || mime === "image/jpg") {
                const dataUrl = await new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = () => resolve(String(reader.result || ""));
                    reader.onerror = reject;
                    reader.readAsDataURL(blob);
                });
                if (!dataUrl.startsWith("data:image/")) return null;
                const isJpeg = mime !== "image/png";
                return {
                    dataUrl,
                    rawBase64: stripDataUrlPrefix(dataUrl),
                    format: isJpeg ? "JPEG" : "PNG",
                    extension: isJpeg ? "jpeg" : "png",
                };
            }

            const objUrl = URL.createObjectURL(blob);
            try {
                const img = await new Promise((resolve, reject) => {
                    const el = new Image();
                    el.crossOrigin = "anonymous";
                    el.onload = () => resolve(el);
                    el.onerror = reject;
                    el.src = objUrl;
                });
                const w = Math.max(1, img.naturalWidth || img.width || 512);
                const h = Math.max(1, img.naturalHeight || img.height || 512);
                const canvas = document.createElement("canvas");
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext("2d");
                ctx.drawImage(img, 0, 0, w, h);
                const pngDataUrl = canvas.toDataURL("image/png");
                return {
                    dataUrl: pngDataUrl,
                    rawBase64: stripDataUrlPrefix(pngDataUrl),
                    format: "PNG",
                    extension: "png",
                };
            } finally {
                URL.revokeObjectURL(objUrl);
            }
        } catch {
            return null;
        }
    })();

    _resolvedDataCache.set(trimmed, promise);
    const result = await promise;
    if (!result) {
        _resolvedDataCache.delete(trimmed);
    }
    return result;
}

/**
 * Resolve logo untuk kebutuhan ekspor PDF/Excel/Word pada slot tertentu.
 * Memeriksa dulu apakah slot wajib sudah diisi, kemudian memuat berkas Pribadi -> Publik.
 */
export async function resolveLogoForExport(slot, options = {}) {
    const {
        fallbackDataUrl = FALLBACK_DATA_URLS[slot] || LOGO_BGN_BASE64,
        fallbackRawBase64 = FALLBACK_RAW_BASE64[slot] || LOGO_BGN_RAW_BASE64,
        defaultPublicUrl = DEFAULT_PUBLIC_SLOT_URLS[slot] || "/images/logo/BGN_LOGO_MAIN.png",
        enforceRequired = true,
        docTitle = "Dokumen",
    } = options;

    if (enforceRequired) {
        assertRequiredLogosFilled([slot], docTitle);
    }

    const entry = getResolvedLogoEntry(slot);
    // Jika slot belum diisi/diunggah oleh unit, selalu pakai placeholder/blank kosongan (bukan logo bawaan)
    if (!entry?.is_filled || !entry?.url) {
        return getPlaceholderLogoPngData();
    }

    const loaded = await fetchUrlAsPngOrJpegDataUrl(entry.url);
    if (loaded && loaded.dataUrl && loaded.rawBase64) {
        return loaded;
    }

    // Fallback apabila slot sudah terisi namun fetch URL gagal sesaat
    const backupUrls = [];
    if (entry.fallback_url && entry.fallback_url !== entry.url) {
        backupUrls.push(entry.fallback_url);
    }
    if (defaultPublicUrl && defaultPublicUrl !== entry.url && !backupUrls.includes(defaultPublicUrl)) {
        backupUrls.push(defaultPublicUrl);
    }
    for (const candidateUrl of backupUrls) {
        const alt = await fetchUrlAsPngOrJpegDataUrl(candidateUrl);
        if (alt && alt.dataUrl && alt.rawBase64) {
            return alt;
        }
    }

    const finalDataUrl = fallbackDataUrl || LOGO_BGN_BASE64;
    const finalRaw = fallbackRawBase64 || stripDataUrlPrefix(finalDataUrl);
    return {
        dataUrl: finalDataUrl,
        rawBase64: finalRaw,
        format: "PNG",
        extension: "png",
    };
}

/**
 * Helper terpadu untuk mengambil pasangan logo Kop Surat (Kiri & Kanan) dengan validasi wajib diisi.
 */
export async function resolveKopLogosForExport(kopConfig = null, docTitle = "Dokumen Ber-Kop Resmi") {
    assertRequiredLogosFilled(["kop_kiri", "kop_kanan"], docTitle);

    const [kiri, kanan] = await Promise.all([
        resolveLogoForExport("kop_kiri", {
            explicitUrl: kopConfig?.logo_kiri_url || null,
            fallbackDataUrl: LOGO_BGN_BASE64,
            fallbackRawBase64: LOGO_BGN_RAW_BASE64,
            defaultPublicUrl: DEFAULT_PUBLIC_SLOT_URLS.kop_kiri,
            enforceRequired: false,
        }),
        resolveLogoForExport("kop_kanan", {
            explicitUrl: kopConfig?.logo_kanan_url || null,
            fallbackDataUrl: LOGO_YAYASAN_BASE64,
            fallbackRawBase64: LOGO_YAYASAN_RAW_BASE64,
            defaultPublicUrl: DEFAULT_PUBLIC_SLOT_URLS.kop_kanan,
            enforceRequired: false,
        }),
    ]);

    return { kiri, kanan };
}
