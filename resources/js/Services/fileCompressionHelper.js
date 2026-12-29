import jsPDF from "jspdf";
import { PDFArray, PDFDocument, PDFName, PDFNumber, PDFRawStream } from "pdf-lib";
import * as pdfjsLib from "pdfjs-dist";
import pdfWorkerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

export const ASSET_MAX_IMAGE_BYTES = 100 * 1024; // 100 KB
export const ASSET_MAX_PDF_BYTES = 5 * 1024 * 1024; // 5 MB
export const SUPPLIER_MAX_PDF_BYTES = 1024 * 1024; // 1 MB
export const KEUANGAN_MAX_PDF_BYTES = 100 * 1024; // 100 KB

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
        ctx.filter = "grayscale(100%) contrast(115%)";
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

async function inflateDeflateBytes(bytes) {
    if (typeof DecompressionStream === "undefined") return null;
    const ds = new DecompressionStream("deflate");
    const stream = new Blob([bytes]).stream().pipeThrough(ds);
    return new Uint8Array(await new Response(stream).arrayBuffer());
}

function unfilterPngPredictor(raw, width, height, channels) {
    const rowBytes = width * channels;
    const stride = rowBytes + 1;
    if (raw.byteLength < stride * height) return null;
    const out = new Uint8Array(rowBytes * height);
    for (let y = 0; y < height; y++) {
        const filterType = raw[y * stride];
        const rowStart = y * stride + 1;
        const outStart = y * rowBytes;
        const prevStart = (y - 1) * rowBytes;
        for (let i = 0; i < rowBytes; i++) {
            const x = raw[rowStart + i];
            const a = i >= channels ? out[outStart + i - channels] : 0;
            const b = y > 0 ? out[prevStart + i] : 0;
            const c = y > 0 && i >= channels ? out[prevStart + i - channels] : 0;
            let val = x;
            if (filterType === 1) {
                val = (x + a) & 0xff;
            } else if (filterType === 2) {
                val = (x + b) & 0xff;
            } else if (filterType === 3) {
                val = (x + ((a + b) >> 1)) & 0xff;
            } else if (filterType === 4) {
                const p = a + b - c;
                const pa = Math.abs(p - a);
                const pb = Math.abs(p - b);
                const pc = Math.abs(p - c);
                const pr = pa <= pb && pa <= pc ? a : pb <= pc ? b : c;
                val = (x + pr) & 0xff;
            }
            out[outStart + i] = val;
        }
    }
    return out;
}

function getPdfImageFilterName(dict) {
    const f = dict.get(PDFName.of("Filter"));
    if (f instanceof PDFName) return f;
    if (f instanceof PDFArray && f.size() === 1) {
        const first = f.get(0);
        if (first instanceof PDFName) return first;
    }
    return null;
}

async function decodeFlateImagePixels(obj, w, h, channels, srcDoc) {
    const raw = await inflateDeflateBytes(obj.contents);
    if (!raw) return null;

    const decodeParms = obj.dict.get(PDFName.of("DecodeParms"));
    let pixels = null;
    if (!decodeParms) {
        if (raw.byteLength === w * h * channels) pixels = raw;
    } else {
        const parmsDict = srcDoc.context.lookup(decodeParms);
        const predObj = parmsDict && typeof parmsDict.get === "function" ? parmsDict.get(PDFName.of("Predictor")) : null;
        const pred = predObj && typeof predObj.asNumber === "function" ? predObj.asNumber() : 1;
        if (pred >= 10) {
            pixels = unfilterPngPredictor(raw, w, h, channels);
        } else if (pred <= 1 && raw.byteLength === w * h * channels) {
            pixels = raw;
        }
    }
    return pixels;
}

async function recompressEmbeddedPdfImages(buffer, maxBytes, stem) {
    const attempts = [
        { maxDim: 0, quality: 0.85, onlyLossless: true },
        { maxDim: 360, quality: 0.72, onlyLossless: false },
        { maxDim: 220, quality: 0.56, onlyLossless: false },
        { maxDim: 140, quality: 0.42, onlyLossless: false },
        { maxDim: 96, quality: 0.30, onlyLossless: false },
    ];

    for (const attempt of attempts) {
        const srcDoc = await PDFDocument.load(buffer, { ignoreEncryption: true });

        if (!attempt.onlyLossless) {
            const smaskRefs = new Set();
            const refsToDelete = [];
            for (const [, obj] of srcDoc.context.enumerateIndirectObjects()) {
                if (obj instanceof PDFRawStream) {
                    const smask = obj.dict.get(PDFName.of("SMask"));
                    if (smask && typeof smask.toString === "function") {
                        smaskRefs.add(smask.toString());
                    }
                }
            }

            for (const [ref, obj] of srcDoc.context.enumerateIndirectObjects()) {
                if (!(obj instanceof PDFRawStream)) continue;
                if (smaskRefs.has(ref.toString())) continue;
                if (obj.dict.get(PDFName.of("Subtype")) !== PDFName.of("Image")) continue;

                const filter = getPdfImageFilterName(obj.dict);
                const wObj = obj.dict.get(PDFName.of("Width"));
                const hObj = obj.dict.get(PDFName.of("Height"));
                const w = wObj && typeof wObj.asNumber === "function" ? wObj.asNumber() : 0;
                const h = hObj && typeof hObj.asNumber === "function" ? hObj.asNumber() : 0;
                if (w <= 0 || h <= 0) continue;

                let newJpegBytes = null;
                let outW = w;
                let outH = h;
                const smaskRef = obj.dict.get(PDFName.of("SMask"));

                if (filter === PDFName.of("DCTDecode")) {
                    try {
                        const img = await loadImageElement(new Blob([obj.contents], { type: "image/jpeg" }));
                        const largest = Math.max(w, h);
                        const scale = attempt.maxDim > 0 && largest > attempt.maxDim ? attempt.maxDim / largest : 1;
                        outW = Math.max(1, Math.round(w * scale));
                        outH = Math.max(1, Math.round(h * scale));
                        const canvas = document.createElement("canvas");
                        canvas.width = outW;
                        canvas.height = outH;
                        const ctx = canvas.getContext("2d");
                        ctx.fillStyle = "#ffffff";
                        ctx.fillRect(0, 0, outW, outH);
                        ctx.drawImage(img, 0, 0, outW, outH);
                        const blob = await canvasToBlobAsync(canvas, "image/jpeg", attempt.quality);
                        canvas.width = 0;
                        canvas.height = 0;
                        if (blob) {
                            const candidate = new Uint8Array(await blob.arrayBuffer());
                            if (candidate.byteLength < obj.contents.byteLength) {
                                newJpegBytes = candidate;
                            }
                        }
                    } catch {
                        // Biarkan gambar apa adanya jika gagal decode
                    }
                } else if (filter === PDFName.of("FlateDecode")) {
                    try {
                        const cs = obj.dict.get(PDFName.of("ColorSpace"));
                        const bpc = obj.dict.get(PDFName.of("BitsPerComponent"));
                        const bits = bpc && typeof bpc.asNumber === "function" ? bpc.asNumber() : 8;
                        const channels = cs === PDFName.of("DeviceRGB") ? 3 : (cs === PDFName.of("DeviceGray") ? 1 : 0);
                        if (bits === 8 && channels > 0) {
                            const raw = await decodeFlateImagePixels(obj, w, h, channels, srcDoc);
                            if (raw) {
                                let alphaRaw = null;
                                if (smaskRef) {
                                    const smaskObj = srcDoc.context.lookup(smaskRef);
                                    if (smaskObj instanceof PDFRawStream && getPdfImageFilterName(smaskObj.dict) === PDFName.of("FlateDecode")) {
                                        alphaRaw = await decodeFlateImagePixels(smaskObj, w, h, 1, srcDoc);
                                    }
                                }
                                const srcCanvas = document.createElement("canvas");
                                srcCanvas.width = w;
                                srcCanvas.height = h;
                                const sctx = srcCanvas.getContext("2d");
                                const imgData = sctx.createImageData(w, h);
                                for (let p = 0; p < w * h; p++) {
                                    const r = channels === 3 ? raw[p * 3] : raw[p];
                                    const g = channels === 3 ? raw[p * 3 + 1] : raw[p];
                                    const b = channels === 3 ? raw[p * 3 + 2] : raw[p];
                                    const a = alphaRaw ? alphaRaw[p] / 255 : 1;
                                    imgData.data[p * 4] = Math.round(r * a + 255 * (1 - a));
                                    imgData.data[p * 4 + 1] = Math.round(g * a + 255 * (1 - a));
                                    imgData.data[p * 4 + 2] = Math.round(b * a + 255 * (1 - a));
                                    imgData.data[p * 4 + 3] = 255;
                                }
                                sctx.putImageData(imgData, 0, 0);

                                const largest = Math.max(w, h);
                                const scale = attempt.maxDim > 0 && largest > attempt.maxDim ? attempt.maxDim / largest : 1;
                                outW = Math.max(1, Math.round(w * scale));
                                outH = Math.max(1, Math.round(h * scale));
                                const dstCanvas = document.createElement("canvas");
                                dstCanvas.width = outW;
                                dstCanvas.height = outH;
                                const dctx = dstCanvas.getContext("2d");
                                dctx.fillStyle = "#ffffff";
                                dctx.fillRect(0, 0, outW, outH);
                                dctx.drawImage(srcCanvas, 0, 0, outW, outH);
                                srcCanvas.width = 0;
                                srcCanvas.height = 0;

                                const blob = await canvasToBlobAsync(dstCanvas, "image/jpeg", attempt.quality);
                                dstCanvas.width = 0;
                                dstCanvas.height = 0;
                                if (blob) {
                                    const candidate = new Uint8Array(await blob.arrayBuffer());
                                    if (candidate.byteLength < obj.contents.byteLength || smaskRef) {
                                        newJpegBytes = candidate;
                                    }
                                }
                            }
                        }
                    } catch {
                        // Lanjut jika stream tidak didukung
                    }
                }

                if (newJpegBytes) {
                    obj.contents = newJpegBytes;
                    obj.dict.set(PDFName.of("Filter"), PDFName.of("DCTDecode"));
                    obj.dict.set(PDFName.of("ColorSpace"), PDFName.of("DeviceRGB"));
                    obj.dict.set(PDFName.of("BitsPerComponent"), PDFNumber.of(8));
                    obj.dict.set(PDFName.of("Width"), PDFNumber.of(outW));
                    obj.dict.set(PDFName.of("Height"), PDFNumber.of(outH));
                    obj.dict.set(PDFName.of("Length"), PDFNumber.of(newJpegBytes.byteLength));
                    obj.dict.delete(PDFName.of("DecodeParms"));
                    if (smaskRef) {
                        obj.dict.delete(PDFName.of("SMask"));
                        refsToDelete.push(smaskRef);
                    }
                }
            }

            for (const delRef of refsToDelete) {
                try {
                    srcDoc.context.delete(delRef);
                } catch {
                    // Abaikan jika ref sudah tidak ada
                }
            }
        }

        const outBytes = await srcDoc.save({ useObjectStreams: true });
        if (outBytes && outBytes.byteLength <= maxBytes) {
            return new File([outBytes], `${stem}.pdf`, {
                type: "application/pdf",
                lastModified: Date.now(),
            });
        }
    }

    return null;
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
    const stem = (file.name || "dokumen").replace(/\.pdf$/i, "");

    // Coba optimasi lossless & kompresi gambar tertanam saja agar teks vektor tetap 100% tajam
    try {
        const vectorPreservedFile = await recompressEmbeddedPdfImages(buffer, maxBytes, stem);
        if (vectorPreservedFile) {
            return {
                file: vectorPreservedFile,
                compressed: true,
                originalSize: file.size,
                finalSize: vectorPreservedFile.size,
            };
        }
    } catch {
        // Lanjut ke kompresi raster jika optimasi vektor/gambar gagal atau masih melebihi batas
    }

    const loadingTask = pdfjsLib.getDocument({ data: new Uint8Array(buffer) });
    const pdf = await loadingTask.promise;
    const totalPages = pdf.numPages || 1;

    // Pertahankan resolusi (scale) setinggi mungkin agar teks tetap terbaca jelas
    const presets = [
        { scale: 1.5, quality: 0.78, grayscale: false },
        { scale: 1.35, quality: 0.62, grayscale: false },
        { scale: 1.25, quality: 0.45, grayscale: true },
        { scale: 1.15, quality: 0.34, grayscale: true },
        { scale: 1.05, quality: 0.25, grayscale: true },
        { scale: 0.95, quality: 0.19, grayscale: true },
        { scale: 0.85, quality: 0.15, grayscale: true },
        { scale: 0.75, quality: 0.12, grayscale: true },
        { scale: 0.65, quality: 0.10, grayscale: true },
        { scale: 0.55, quality: 0.09, grayscale: true },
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

/**
 * Mengonversi berkas gambar (foto kamera / pilih file gambar) menjadi PDF satu halaman
 * dengan ukuran otomatis dikompres hingga <= maxBytes (default 100 KB).
 */
export async function convertImageToPdfMaxBytes(
    file,
    maxBytes = KEUANGAN_MAX_PDF_BYTES,
) {
    if (!file) {
        throw new Error("Berkas gambar tidak ditemukan.");
    }

    const img = await loadImageElement(file);
    const width = Math.max(1, img.naturalWidth || img.width || 800);
    const height = Math.max(1, img.naturalHeight || img.height || 600);
    const largestSide = Math.max(width, height);
    const stem = (file.name || "bukti").replace(/\.[^/.]+$/, "");

    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");

    const attempts = [
        { maxDim: 1400, quality: 0.78 },
        { maxDim: 1200, quality: 0.65 },
        { maxDim: 1000, quality: 0.52 },
        { maxDim: 860, quality: 0.4 },
        { maxDim: 720, quality: 0.3 },
        { maxDim: 580, quality: 0.22 },
        { maxDim: 460, quality: 0.16 },
    ];

    let bestBlob = null;

    for (const attempt of attempts) {
        const scale = largestSide > attempt.maxDim ? attempt.maxDim / largestSide : 1;
        const targetW = Math.max(1, Math.round(width * scale));
        const targetH = Math.max(1, Math.round(height * scale));
        canvas.width = targetW;
        canvas.height = targetH;
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, targetW, targetH);
        ctx.drawImage(img, 0, 0, targetW, targetH);

        const jpegBlob = await canvasToBlobAsync(canvas, "image/jpeg", attempt.quality);
        if (!jpegBlob) continue;
        const jpegBytes = new Uint8Array(await jpegBlob.arrayBuffer());

        const orientation = targetW > targetH ? "l" : "p";
        const doc = new jsPDF({
            orientation,
            unit: "pt",
            format: [targetW, targetH],
            compress: true,
        });
        doc.addImage(jpegBytes, "JPEG", 0, 0, targetW, targetH, "img_0", "FAST");
        const pdfBlob = doc.output("blob");

        if (!bestBlob || pdfBlob.size < bestBlob.size) {
            bestBlob = pdfBlob;
        }

        if (pdfBlob.size <= maxBytes) {
            const pdfFile = new File([pdfBlob], `${stem}.pdf`, {
                type: "application/pdf",
                lastModified: Date.now(),
            });
            return {
                file: pdfFile,
                compressed: true,
                convertedFromImage: true,
                originalSize: file.size,
                finalSize: pdfFile.size,
            };
        }
    }

    const bestSize = bestBlob ? formatBytesReadable(bestBlob.size) : "-";
    throw new Error(
        `Gambar "${file.name}" paling kecil hanya terkompresi menjadi PDF ${bestSize}, masih melebihi batas ${formatBytesReadable(maxBytes)}.`,
    );
}

export async function convertImagesToPdfMaxBytes(
    files,
    maxBytes = KEUANGAN_MAX_PDF_BYTES,
) {
    const fileList = Array.from(files || []).filter(Boolean);
    if (fileList.length === 0) {
        throw new Error("Berkas gambar tidak ditemukan.");
    }
    if (fileList.length > 4) {
        throw new Error("Maksimal 4 foto/gambar dalam satu dokumen bukti.");
    }
    if (fileList.length === 1) {
        return convertImageToPdfMaxBytes(fileList[0], maxBytes);
    }

    const loaded = [];
    let totalOriginalSize = 0;
    for (const f of fileList) {
        totalOriginalSize += f.size || 0;
        const img = await loadImageElement(f);
        loaded.push({
            file: f,
            img,
            width: Math.max(1, img.naturalWidth || img.width || 800),
            height: Math.max(1, img.naturalHeight || img.height || 600),
        });
    }

    const stem = (fileList[0].name || "bukti").replace(/\.[^/.]+$/, "");
    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");

    const attempts = [
        { maxDim: 1100, quality: 0.65 },
        { maxDim: 920, quality: 0.5 },
        { maxDim: 760, quality: 0.36 },
        { maxDim: 640, quality: 0.26 },
        { maxDim: 520, quality: 0.2 },
        { maxDim: 420, quality: 0.16 },
        { maxDim: 340, quality: 0.13 },
    ];

    let bestBlob = null;

    for (const attempt of attempts) {
        let doc = null;

        for (let i = 0; i < loaded.length; i++) {
            const item = loaded[i];
            const largestSide = Math.max(item.width, item.height);
            const scale = largestSide > attempt.maxDim ? attempt.maxDim / largestSide : 1;
            const targetW = Math.max(1, Math.round(item.width * scale));
            const targetH = Math.max(1, Math.round(item.height * scale));

            canvas.width = targetW;
            canvas.height = targetH;
            ctx.fillStyle = "#ffffff";
            ctx.fillRect(0, 0, targetW, targetH);
            ctx.drawImage(item.img, 0, 0, targetW, targetH);

            const jpegBlob = await canvasToBlobAsync(canvas, "image/jpeg", attempt.quality);
            if (!jpegBlob) continue;
            const jpegBytes = new Uint8Array(await jpegBlob.arrayBuffer());
            const orientation = targetW > targetH ? "l" : "p";

            if (!doc) {
                doc = new jsPDF({
                    orientation,
                    unit: "pt",
                    format: [targetW, targetH],
                    compress: true,
                });
            } else {
                doc.addPage([targetW, targetH], orientation);
            }
            doc.addImage(jpegBytes, "JPEG", 0, 0, targetW, targetH, `img_${i}`, "FAST");
        }

        if (!doc) continue;
        const pdfBlob = doc.output("blob");

        if (!bestBlob || pdfBlob.size < bestBlob.size) {
            bestBlob = pdfBlob;
        }

        if (pdfBlob.size <= maxBytes) {
            const pdfFile = new File([pdfBlob], `${stem}-${fileList.length}foto.pdf`, {
                type: "application/pdf",
                lastModified: Date.now(),
            });
            return {
                file: pdfFile,
                compressed: true,
                convertedFromImage: true,
                photoCount: fileList.length,
                originalSize: totalOriginalSize,
                finalSize: pdfFile.size,
            };
        }
    }

    const bestSize = bestBlob ? formatBytesReadable(bestBlob.size) : "-";
    throw new Error(
        `Gabungan ${fileList.length} foto paling kecil terkompresi menjadi PDF ${bestSize}, masih melebihi batas ${formatBytesReadable(maxBytes)}.`,
    );
}

/**
 * Menyiapkan berkas bukti transaksi keuangan (PDF maks. 100 KB).
 * - Gambar otomatis dikonversi menjadi PDF dan dikompres <= 100 KB.
 * - PDF > 100 KB otomatis dikompres <= 100 KB.
 */
export async function prepareKeuanganEvidencePdf(
    file,
    maxBytes = KEUANGAN_MAX_PDF_BYTES,
    onProgress = null,
) {
    if (!file) {
        throw new Error("Berkas tidak ditemukan.");
    }
    if (isImageFile(file)) {
        return convertImageToPdfMaxBytes(file, maxBytes);
    }
    if (isPdfFile(file)) {
        return compressPdfToMaxBytes(file, maxBytes, onProgress);
    }
    throw new Error(
        `Format berkas "${file.name}" tidak didukung. Gunakan berkas PDF atau gambar (akan otomatis dijadikan PDF).`,
    );
}

/**
 * Menggabungkan dokumen PDF asli (tanpa re-rasterisasi sehingga teks/font/gambar tetap asli 100%).
 * @param {ArrayBuffer|Uint8Array|null} basePdfBytes Opsional PDF utama di awal (mis. rekap Buku Bantu)
 * @param {string[]} pdfUrls Daftar URL PDF yang akan digabungkan berurutan
 * @returns {Promise<Uint8Array>}
 */
export async function mergePdfBuffersAndUrls(basePdfBytes = null, pdfUrls = []) {
    const mergedPdf = await PDFDocument.create();

    if (basePdfBytes) {
        const baseDoc = await PDFDocument.load(basePdfBytes, { ignoreEncryption: true });
        const basePages = await mergedPdf.copyPages(baseDoc, baseDoc.getPageIndices());
        basePages.forEach((p) => mergedPdf.addPage(p));
    }

    for (const url of pdfUrls || []) {
        if (!url) continue;
        const response = await fetch(url, { credentials: "same-origin" });
        if (!response.ok) {
            throw new Error(`Gagal mengunduh berkas bukti (${response.status}).`);
        }
        const buffer = await response.arrayBuffer();
        const srcDoc = await PDFDocument.load(buffer, { ignoreEncryption: true });
        const srcPages = await mergedPdf.copyPages(srcDoc, srcDoc.getPageIndices());
        srcPages.forEach((p) => mergedPdf.addPage(p));
    }

    return mergedPdf.save();
}

/**
 * Mengambil PDF dari URL (mis. bukti transaksi tersimpan) dan menambahkan seluruh halamannya
 * ke dokumen jsPDF yang sedang dibuat.
 */
export async function appendPdfUrlPagesToJsPdf(doc, pdfUrl, options = {}) {
    if (!doc || !pdfUrl) return 0;
    const response = await fetch(pdfUrl, { credentials: "same-origin" });
    if (!response.ok) {
        throw new Error(`Gagal mengunduh berkas bukti (${response.status}).`);
    }
    const buffer = await response.arrayBuffer();
    const loadingTask = pdfjsLib.getDocument({ data: new Uint8Array(buffer) });
    const pdf = await loadingTask.promise;
    const totalPages = pdf.numPages || 1;
    const headerTitle = String(options.headerTitle || "").trim();
    const headerSubtitle = String(options.headerSubtitle || "").trim();

    for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
        const page = await pdf.getPage(pageNum);
        const baseViewport = page.getViewport({ scale: 1 });
        const targetScale = Math.min(
            3.5,
            Math.max(2.4, 2100 / Math.max(1, baseViewport.width, baseViewport.height))
        );
        const viewport = page.getViewport({ scale: targetScale });
        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(viewport.width));
        canvas.height = Math.max(1, Math.round(viewport.height));
        const ctx = canvas.getContext("2d");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        await page.render({ canvasContext: ctx, viewport }).promise;
        const imgDataUrl = canvas.toDataURL("image/jpeg", 0.95);

        const isLandscape = canvas.width > canvas.height;
        doc.addPage("a4", isLandscape ? "landscape" : "portrait");
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        const margin = 10;
        let topY = margin;

        if (headerTitle) {
            doc.setFillColor(241, 245, 249);
            doc.rect(margin, topY, pageW - margin * 2, headerSubtitle ? 13 : 8, "F");
            doc.setFont("helvetica", "bold");
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(headerTitle, margin + 3, topY + 5);
            if (headerSubtitle) {
                doc.setFont("helvetica", "normal");
                doc.setFontSize(7.5);
                doc.setTextColor(71, 85, 105);
                doc.text(headerSubtitle, margin + 3, topY + 10);
            }
            topY += headerSubtitle ? 16 : 11;
        }

        const availW = pageW - margin * 2;
        const availH = pageH - topY - margin - 6;
        const ratio = Math.min(availW / canvas.width, availH / canvas.height);
        const drawW = canvas.width * ratio;
        const drawH = canvas.height * ratio;
        const drawX = margin + (availW - drawW) / 2;

        doc.addImage(imgDataUrl, "JPEG", drawX, topY, drawW, drawH, undefined, "FAST");
    }

    return totalPages;
}
