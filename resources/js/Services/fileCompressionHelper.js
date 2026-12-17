import jsPDF from "jspdf";
import * as pdfjsLib from "pdfjs-dist";
import pdfWorkerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

export const ASSET_MAX_IMAGE_BYTES = 100 * 1024; // 100 KB
export const ASSET_MAX_PDF_BYTES = 5 * 1024 * 1024; // 5 MB
export const SUPPLIER_MAX_PDF_BYTES = 1024 * 1024; // 1 MB

export function formatBytesReadable(bytes) {
    const b = Number(bytes || 0);
    if (b >= 1024 * 1024) {
        return `${(b / (1024 * 1024)).toFixed(2)} MB`;
    }
    if (b >= 1024) {
        return `${Math.max(1, Math.round(b / 1024))} KB`;
    }
    return `${b} B`;
}

export function isPdfFile(file) {
    if (!file) return false;
    const ext = String(file.name || "")
        .split(".")
        .pop()
        .toLowerCase();
    return file.type === "application/pdf" || ext === "pdf";
}

export function isImageFile(file) {
    if (!file) return false;
    const ext = String(file.name || "")
        .split(".")
        .pop()
        .toLowerCase();
    return (
        String(file.type || "").startsWith("image/") ||
        ["png", "jpg", "jpeg", "webp", "svg"].includes(ext)
    );
}

function loadImageElement(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            URL.revokeObjectURL(url);
            resolve(img);
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error(`Gagal membaca berkas gambar "${file.name}".`));
        };
        img.src = url;
    });
}

function canvasToBlobAsync(canvas, mimeType, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mimeType, quality);
    });
}

/**
 * Kompres berkas gambar hingga ukuran <= maxBytes (default 100 KB).
 * Mencoba menjaga PNG transparan lebih dahulu untuk berkas PNG/SVG, lalu fallback ke JPEG progresif.
 */
export async function compressImageToMaxBytes(
    file,
    maxBytes = ASSET_MAX_IMAGE_BYTES,
) {
    if (!file || file.size <= maxBytes) {
        return {
            file,
            compressed: false,
            originalSize: Number(file?.size || 0),
            finalSize: Number(file?.size || 0),
        };
    }

    const img = await loadImageElement(file);
    const width = Math.max(1, img.naturalWidth || img.width || 800);
    const height = Math.max(1, img.naturalHeight || img.height || 600);
    const largestSide = Math.max(width, height);
    const ext = String(file.name || "")
        .split(".")
        .pop()
        .toLowerCase();
    const stem = (file.name || "aset").replace(/\.[^/.]+$/, "");
    const prefersAlpha = ["png", "svg", "webp"].includes(ext);

    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");

    if (prefersAlpha) {
        const pngDims = [1024, 800, 640, 480, 360]
            .map((d) => Math.min(largestSide, d))
            .filter((v, i, arr) => arr.indexOf(v) === i);

        for (const maxDim of pngDims) {
            const scale = largestSide > maxDim ? maxDim / largestSide : 1;
            canvas.width = Math.max(1, Math.round(width * scale));
            canvas.height = Math.max(1, Math.round(height * scale));
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

            const pngBlob = await canvasToBlobAsync(canvas, "image/png");
            if (pngBlob && pngBlob.size <= maxBytes) {
                const outFile = new File([pngBlob], `${stem}.png`, {
                    type: "image/png",
                    lastModified: Date.now(),
                });
                return {
                    file: outFile,
                    compressed: true,
                    originalSize: file.size,
                    finalSize: outFile.size,
                };
            }
        }

        // Fallback WebP transparan sebelum JPEG agar transparansi hasil remove-bg tetap terjaga <= maxBytes
        const webpDims = [1024, 860, 720, 600, 480]
            .map((d) => Math.min(largestSide, d))
            .filter((v, i, arr) => arr.indexOf(v) === i);
        const webpQualities = [0.84, 0.74, 0.62, 0.50, 0.38];

        for (const maxDim of webpDims) {
            const scale = largestSide > maxDim ? maxDim / largestSide : 1;
            canvas.width = Math.max(1, Math.round(width * scale));
            canvas.height = Math.max(1, Math.round(height * scale));
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

            for (const q of webpQualities) {
                const webpBlob = await canvasToBlobAsync(canvas, "image/webp", q);
                if (webpBlob && webpBlob.size <= maxBytes) {
                    const outFile = new File([webpBlob], `${stem}.webp`, {
                        type: "image/webp",
                        lastModified: Date.now(),
                    });
                    return {
                        file: outFile,
                        compressed: true,
                        originalSize: file.size,
                        finalSize: outFile.size,
                    };
                }
            }
        }
    }

    const dimCandidates = [1200, 1024, 860, 720, 600, 480, 360]
        .map((d) => Math.min(largestSide, d))
        .filter((v, i, arr) => arr.indexOf(v) === i);
    const qualitySteps = [0.84, 0.74, 0.64, 0.54, 0.44, 0.34, 0.24, 0.16];

    for (const maxDim of dimCandidates) {
        const scale = largestSide > maxDim ? maxDim / largestSide : 1;
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

        for (const q of qualitySteps) {
            const blob = await canvasToBlobAsync(canvas, "image/jpeg", q);
            if (blob && blob.size <= maxBytes) {
                const outFile = new File([blob], `${stem}.jpg`, {
                    type: "image/jpeg",
                    lastModified: Date.now(),
                });
                return {
                    file: outFile,
                    compressed: true,
                    originalSize: file.size,
                    finalSize: outFile.size,
                };
            }
        }
    }

    throw new Error(
        `Gambar "${file.name}" tidak dapat dikompresi hingga di bawah ${formatBytesReadable(maxBytes)}.`,
    );
}

async function renderPdfPageToJpegBytes(page, preset) {
    const baseVp = page.getViewport({ scale: 1.0 });
    const renderVp = page.getViewport({ scale: preset.scale });

    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");
    canvas.width = Math.max(1, Math.round(renderVp.width));
    canvas.height = Math.max(1, Math.round(renderVp.height));

    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    if (preset.grayscale && "filter" in ctx) {
        ctx.filter = "grayscale(100%)";
    }

    await page.render({ canvasContext: ctx, viewport: renderVp }).promise;

    if ("filter" in ctx) {
        ctx.filter = "none";
    }

    const blob = await canvasToBlobAsync(canvas, "image/jpeg", preset.quality);
    canvas.width = 0;
    canvas.height = 0;

    if (!blob) {
        throw new Error("Browser gagal merender halaman PDF menjadi JPEG.");
    }

    const bytes = new Uint8Array(await blob.arrayBuffer());
    return {
        bytes,
        byteLength: bytes.byteLength,
        baseWidth: baseVp.width,
        baseHeight: baseVp.height,
    };
}

/**
 * Kompres berkas PDF di browser menggunakan pdfjs-dist + jsPDF hingga ukuran <= maxBytes.
 * Menggunakan estimasi sampel awal untuk dokumen banyak halaman agar langsung memilih level kompresi terbaik.
 */
export async function compressPdfToMaxBytes(
    file,
    maxBytes = ASSET_MAX_PDF_BYTES,
    onProgress = null,
) {
    if (!file || file.size <= maxBytes) {
        return {
            file,
            compressed: false,
            originalSize: Number(file?.size || 0),
            finalSize: Number(file?.size || 0),
        };
    }

    const buffer = await file.arrayBuffer();
    const loadingTask = pdfjsLib.getDocument({ data: new Uint8Array(buffer) });
    const pdf = await loadingTask.promise;
    const totalPages = pdf.numPages || 1;
    const stem = (file.name || "dokumen").replace(/\.pdf$/i, "");

    const presets = [
        { scale: 1.45, quality: 0.76, grayscale: false },
        { scale: 1.2, quality: 0.64, grayscale: false },
        { scale: 1.0, quality: 0.52, grayscale: false },
        { scale: 0.85, quality: 0.42, grayscale: false },
        { scale: 0.72, quality: 0.32, grayscale: false },
        { scale: 0.6, quality: 0.24, grayscale: false },
        { scale: 0.48, quality: 0.22, grayscale: true },
        { scale: 0.36, quality: 0.18, grayscale: true },
        { scale: 0.26, quality: 0.14, grayscale: true },
        { scale: 0.18, quality: 0.1, grayscale: true },
    ];

    // Untuk dokumen > 4 halaman, ukur dulu rata-rata byte per halaman pada maksimal 3 halaman sampel
    // supaya tidak mengulang render seluruh halaman pada preset yang jelas melebihi batas.
    let startPresetIndex = 0;
    const pdfPerPageOverhead = 480;
    if (totalPages > 4) {
        const samplePages = [
            1,
            Math.max(1, Math.ceil(totalPages / 2)),
            totalPages,
        ].filter((v, idx, arr) => arr.indexOf(v) === idx);

        startPresetIndex = presets.length - 1;
        for (let pIdx = 0; pIdx < presets.length; pIdx++) {
            const preset = presets[pIdx];
            if (typeof onProgress === "function") {
                onProgress({
                    presetIndex: pIdx + 1,
                    totalPresets: presets.length,
                    page: 1,
                    totalPages,
                    sampling: true,
                });
            }

            let sampleBytes = 0;
            for (const sp of samplePages) {
                const page = await pdf.getPage(sp);
                const rendered = await renderPdfPageToJpegBytes(page, preset);
                sampleBytes += rendered.byteLength;
            }
            const avgPageBytes = sampleBytes / samplePages.length;
            const estimatedTotal =
                avgPageBytes * totalPages +
                totalPages * pdfPerPageOverhead +
                2048;

            if (estimatedTotal <= maxBytes * 0.96) {
                startPresetIndex = pIdx;
                break;
            }
        }
    }

    let bestBlob = null;

    for (let pIdx = startPresetIndex; pIdx < presets.length; pIdx++) {
        const preset = presets[pIdx];
        let doc = null;
        let cumulativeImageBytes = 0;
        let abortedEarly = false;

        for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
            if (typeof onProgress === "function") {
                onProgress({
                    presetIndex: pIdx + 1,
                    totalPresets: presets.length,
                    page: pageNum,
                    totalPages,
                    sampling: false,
                });
            }

            const page = await pdf.getPage(pageNum);
            const rendered = await renderPdfPageToJpegBytes(page, preset);
            cumulativeImageBytes += rendered.byteLength;

            const orientation =
                rendered.baseWidth > rendered.baseHeight ? "l" : "p";

            if (pageNum === 1) {
                doc = new jsPDF({
                    orientation,
                    unit: "pt",
                    format: [rendered.baseWidth, rendered.baseHeight],
                    compress: true,
                });
            } else {
                doc.addPage(
                    [rendered.baseWidth, rendered.baseHeight],
                    orientation,
                );
            }

            doc.addImage(
                rendered.bytes,
                "JPEG",
                0,
                0,
                rendered.baseWidth,
                rendered.baseHeight,
                `page_${pageNum}`,
                "FAST",
            );

            // Hentikan lebih awal jika proyeksi ukuran jelas melebihi batas dan masih ada level lebih kecil
            if (
                pIdx < presets.length - 1 &&
                pageNum >= 10 &&
                pageNum < totalPages
            ) {
                const projectedTotal =
                    (cumulativeImageBytes / pageNum) * totalPages +
                    totalPages * pdfPerPageOverhead +
                    2048;
                if (projectedTotal > maxBytes * 1.12) {
                    abortedEarly = true;
                    break;
                }
            }
        }

        if (abortedEarly) {
            continue;
        }

        const outBlob = doc.output("blob");
        if (!bestBlob || outBlob.size < bestBlob.size) {
            bestBlob = outBlob;
        }

        if (outBlob.size <= maxBytes) {
            const compressedFile = new File([outBlob], `${stem}.pdf`, {
                type: "application/pdf",
                lastModified: Date.now(),
            });
            return {
                file: compressedFile,
                compressed: true,
                originalSize: file.size,
                finalSize: compressedFile.size,
            };
        }
    }

    const bestSizeText = bestBlob ? formatBytesReadable(bestBlob.size) : "-";
    const pageHint =
        totalPages > 20
            ? ` (terlalu banyak halaman untuk batas ${formatBytesReadable(maxBytes)}; gunakan berkas PDF khusus dokumen terkait)`
            : "";
    throw new Error(
        `PDF "${file.name}" (${totalPages} halaman) paling kecil hanya terkompresi ke ${bestSizeText}, masih melebihi batas ${formatBytesReadable(maxBytes)}${pageHint}.`,
    );
}

/**
 * Dispatcher kompresi untuk aset gambar (maks. 100 KB) maupun PDF (maks. 5 MB / sesuai target).
 */
export async function compressAssetFileToMaxBytes(
    file,
    maxImageBytes = ASSET_MAX_IMAGE_BYTES,
    maxPdfBytes = ASSET_MAX_PDF_BYTES,
    onProgress = null,
) {
    if (isPdfFile(file)) {
        return compressPdfToMaxBytes(file, maxPdfBytes, onProgress);
    }
    return compressImageToMaxBytes(file, maxImageBytes);
}
