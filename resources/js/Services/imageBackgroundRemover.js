/**
 * Engine penghapus background berbasis AI (@imgly/background-removal / ISNet)
 * + Deteksi Batas Ompreng Utuh (Outer Stainless Rim & Rounded-Rect Cutout)
 * + Interior Hole-Fill untuk mode bebas.
 */

let bgRemovalModulePromise = null;

async function getBgRemovalModule() {
    if (!bgRemovalModulePromise) {
        bgRemovalModulePromise = import("@imgly/background-removal");
    }
    return bgRemovalModulePromise;
}

function loadBlobAsImage(blob) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(blob);
        const img = new Image();
        img.onload = () => {
            URL.revokeObjectURL(url);
            resolve(img);
        };
        img.onerror = (err) => {
            URL.revokeObjectURL(url);
            reject(err || new Error("Gagal memuat hasil gambar transparan."));
        };
        img.src = url;
    });
}

function drawSourceRotatedToCanvas(img, rotationDeg = 0, maxDim = 1280) {
    const natW = Math.max(1, img.naturalWidth || img.width || 800);
    const natH = Math.max(1, img.naturalHeight || img.height || 600);
    const isSwapped = rotationDeg % 180 !== 0;
    const effW = isSwapped ? natH : natW;
    const effH = isSwapped ? natW : natH;

    const largest = Math.max(effW, effH);
    const scale = largest > maxDim ? maxDim / largest : 1;
    const outW = Math.max(1, Math.round(effW * scale));
    const outH = Math.max(1, Math.round(effH * scale));

    const canvas = document.createElement("canvas");
    canvas.width = outW;
    canvas.height = outH;
    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) throw new Error("Canvas 2D tidak tersedia.");

    ctx.save();
    ctx.translate(outW / 2, outH / 2);
    ctx.rotate((rotationDeg * Math.PI) / 180);
    ctx.scale(scale, scale);
    ctx.drawImage(img, -natW / 2, -natH / 2);
    ctx.restore();

    return canvas;
}

async function prepareAiInputBlob(img, rotationDeg = 0, maxDim = 1280) {
    const canvas = drawSourceRotatedToCanvas(img, rotationDeg, maxDim);
    const blob = await new Promise((resolve) =>
        canvas.toBlob((b) => resolve(b), "image/png"),
    );
    canvas.width = 0;
    canvas.height = 0;
    if (!blob) throw new Error("Gagal menyiapkan foto untuk pemrosesan AI.");
    return blob;
}

/**
 * Menghapus background gambar menggunakan model AI ISNet (@imgly/background-removal).
 */
export async function removeBackgroundWithAI(sourceImg, options = {}) {
    if (!sourceImg) {
        throw new Error("Foto belum dimuat.");
    }

    const onProgress = typeof options.onProgress === "function" ? options.onProgress : null;
    const rotationDeg = Number(options.rotationDeg || 0);

    onProgress?.({ phase: "Menyiapkan foto...", percent: 8 });
    const inputBlob = await prepareAiInputBlob(sourceImg, rotationDeg, 1280);

    onProgress?.({ phase: "Memuat modul AI...", percent: 15 });
    const mod = await getBgRemovalModule();
    const removeBackground = mod.removeBackground || mod.default;
    if (typeof removeBackground !== "function") {
        throw new Error("Fungsi AI background removal tidak tersedia.");
    }

    const resultBlob = await removeBackground(inputBlob, {
        model: "isnet_quint8",
        device: "cpu",
        output: {
            format: "image/png",
            quality: 0.95,
        },
        progress: (key, current, total) => {
            if (!onProgress) return;
            const ratio = total > 0 ? Math.max(0, Math.min(1, current / total)) : 0;
            if (String(key).startsWith("fetch:")) {
                const pct = Math.round(15 + ratio * 65);
                onProgress({
                    phase:
                        ratio < 0.99
                            ? "Mengunduh model AI (hanya sekali)..."
                            : "Menyiapkan sesi AI...",
                    percent: pct,
                });
            } else if (String(key).startsWith("compute:inference")) {
                onProgress({
                    phase: "Mendeteksi posisi ompreng & makanan...",
                    percent: Math.round(80 + ratio * 14),
                });
            } else if (String(key).startsWith("compute:")) {
                onProgress({
                    phase: "Menghaluskan tepian objek...",
                    percent: Math.round(94 + ratio * 6),
                });
            }
        },
    });

    const aiCutoutImg = await loadBlobAsImage(resultBlob);
    onProgress?.({ phase: "Menyelaraskan bingkai ompreng...", percent: 99 });

    return {
        image: aiCutoutImg,
        width: aiCutoutImg.naturalWidth || aiCutoutImg.width,
        height: aiCutoutImg.naturalHeight || aiCutoutImg.height,
    };
}

/**
 * Mencari bounding box utama kompartemen makanan dari hasil alpha AI
 * (mengabaikan objek kecil di tepi seperti pinggiran ompreng lain).
 */
function findPrimaryCompartmentsBox(aiImg, w, h) {
    const canvas = document.createElement("canvas");
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    ctx.drawImage(aiImg, 0, 0, w, h);
    const data = ctx.getImageData(0, 0, w, h).data;

    // Connected components pada piksel foreground (alpha >= 110)
    const total = w * h;
    const visited = new Uint8Array(total);
    const queue = new Int32Array(total);
    const components = [];

    for (let i = 0; i < total; i++) {
        if (visited[i] || data[i * 4 + 3] < 110) continue;
        let head = 0;
        let tail = 0;
        visited[i] = 1;
        queue[tail++] = i;

        let minX = w;
        let maxX = 0;
        let minY = h;
        let maxY = 0;
        let area = 0;

        while (head < tail) {
            const curr = queue[head++];
            const x = curr % w;
            const y = (curr - x) / w;
            area++;
            if (x < minX) minX = x;
            if (x > maxX) maxX = x;
            if (y < minY) minY = y;
            if (y > maxY) maxY = y;

            if (x > 0 && !visited[curr - 1] && data[(curr - 1) * 4 + 3] >= 110) {
                visited[curr - 1] = 1;
                queue[tail++] = curr - 1;
            }
            if (x < w - 1 && !visited[curr + 1] && data[(curr + 1) * 4 + 3] >= 110) {
                visited[curr + 1] = 1;
                queue[tail++] = curr + 1;
            }
            if (y > 0 && !visited[curr - w] && data[(curr - w) * 4 + 3] >= 110) {
                visited[curr - w] = 1;
                queue[tail++] = curr - w;
            }
            if (y < h - 1 && !visited[curr + w] && data[(curr + w) * 4 + 3] >= 110) {
                visited[curr + w] = 1;
                queue[tail++] = curr + w;
            }
        }

        if (area >= 40) {
            const touchesLeft = minX <= 2;
            const touchesRight = maxX >= w - 3;
            const spanW = maxX - minX + 1;
            const touchesEdgeSliver =
                (touchesLeft || touchesRight) && spanW < w * 0.14;
            components.push({
                minX,
                maxX,
                minY,
                maxY,
                area,
                touchesEdgeSliver,
            });
        }
    }

    const valid = components.filter((c) => !c.touchesEdgeSliver);
    const pool = valid.length > 0 ? valid : components;
    if (pool.length === 0) {
        return {
            minX: Math.round(w * 0.12),
            maxX: Math.round(w * 0.88),
            minY: Math.round(h * 0.1),
            maxY: Math.round(h * 0.9),
        };
    }

    // Gabungkan semua komponen kompartemen utama (yang tidak jauh di luar klaster pusat)
    const maxArea = Math.max(...pool.map((c) => c.area));
    const major = pool.filter((c) => c.area >= maxArea * 0.12);
    const chosen = major.length > 0 ? major : pool;

    let minX = w;
    let maxX = 0;
    let minY = h;
    let maxY = 0;
    for (const c of chosen) {
        if (c.minX < minX) minX = c.minX;
        if (c.maxX > maxX) maxX = c.maxX;
        if (c.minY < minY) minY = c.minY;
        if (c.maxY > maxY) maxY = c.maxY;
    }

    return { minX, maxX, minY, maxY };
}

/**
 * Mendeteksi batas luar bibir stainless ompreng secara otomatis di sekitar kompartemen AI
 * menggunakan proyeksi gradien vertikal & horizontal sepanjang sisi tengah nampan.
 */
export function detectOmprengBounds(sourceImg, aiCutoutImg, rotationDeg = 0) {
    const sampleW = 320;
    const natW = Math.max(1, sourceImg.naturalWidth || sourceImg.width || 800);
    const natH = Math.max(1, sourceImg.naturalHeight || sourceImg.height || 600);
    const isSwapped = rotationDeg % 180 !== 0;
    const effW = isSwapped ? natH : natW;
    const effH = isSwapped ? natW : natH;
    const sampleH = Math.max(120, Math.round((sampleW * effH) / effW));

    const srcCanvas = drawSourceRotatedToCanvas(sourceImg, rotationDeg, Math.max(sampleW, sampleH));
    const sw = srcCanvas.width;
    const sh = srcCanvas.height;
    const sCtx = srcCanvas.getContext("2d", { willReadFrequently: true });
    const srcData = sCtx.getImageData(0, 0, sw, sh).data;

    // Grayscale luma & chroma (saturasi) array agar garis bibir metalik akurat & tidak tertarik ke kayu/kertas
    const total = sw * sh;
    const luma = new Float32Array(total);
    const chroma = new Float32Array(total);
    for (let i = 0; i < total; i++) {
        const off = i * 4;
        const r = srcData[off];
        const g = srcData[off + 1];
        const b = srcData[off + 2];
        luma[i] = r * 0.299 + g * 0.587 + b * 0.114;
        chroma[i] = Math.max(r, g, b) - Math.min(r, g, b);
    }

    const box = aiCutoutImg
        ? findPrimaryCompartmentsBox(aiCutoutImg, sw, sh)
        : {
              minX: Math.round(sw * 0.15),
              maxX: Math.round(sw * 0.85),
              minY: Math.round(sh * 0.12),
              maxY: Math.round(sh * 0.88),
          };

    const boxW = Math.max(20, box.maxX - box.minX);
    const boxH = Math.max(20, box.maxY - box.minY);

    const xSpanStart = Math.max(2, Math.round(box.minX + boxW * 0.18));
    const xSpanEnd = Math.min(sw - 3, Math.round(box.maxX - boxW * 0.18));
    const ySpanStart = Math.max(2, Math.round(box.minY + boxH * 0.18));
    const ySpanEnd = Math.min(sh - 3, Math.round(box.maxY - boxH * 0.18));

    // Cari garis tepi horizontal (Top & Bottom) dengan syarat sisi dalam merupakan stainless metalik (chroma rendah)
    const findHorizontalRim = (yFrom, yTo, preferOuterDir) => {
        const start = Math.max(3, Math.min(yFrom, yTo));
        const end = Math.min(sh - 4, Math.max(yFrom, yTo));
        let bestY = null;
        let bestScore = 0;

        for (let y = start; y <= end; y++) {
            let sumGrad = 0;
            let strongCols = 0;
            let metallicCols = 0;
            let count = 0;
            const innerY = Math.max(0, Math.min(sh - 1, y + (preferOuterDir < 0 ? 3 : -3)));
            for (let x = xSpanStart; x <= xSpanEnd; x++) {
                const diff = Math.abs(luma[(y - 1) * sw + x] - luma[(y + 1) * sw + x]);
                const step = preferOuterDir < 0
                    ? luma[(y + 2) * sw + x] - luma[(y - 2) * sw + x]
                    : luma[(y - 2) * sw + x] - luma[(y + 2) * sw + x];
                const inChroma = chroma[innerY * sw + x];
                const inLuma = luma[innerY * sw + x];
                if (inChroma <= 34 && inLuma >= 120) {
                    metallicCols++;
                }
                const edgeVal = diff + Math.max(0, step * 0.45);
                sumGrad += edgeVal;
                if (diff > 9) strongCols++;
                count++;
            }
            if (count === 0) continue;
            const consistency = strongCols / count;
            const metallicRatio = metallicCols / count;
            if (consistency < 0.25 || metallicRatio < 0.45) continue;
            const score = (sumGrad / count) * (0.5 + consistency) * (0.6 + metallicRatio * 0.6);
            if (score > bestScore) {
                bestScore = score;
                bestY = y;
            }
        }
        return bestScore >= 10 ? bestY : null;
    };

    // Cari garis tepi vertikal (Left & Right) dengan syarat sisi dalam merupakan stainless metalik
    const findVerticalRim = (xFrom, xTo, preferOuterDir) => {
        const start = Math.max(3, Math.min(xFrom, xTo));
        const end = Math.min(sw - 4, Math.max(xFrom, xTo));
        let bestX = null;
        let bestScore = 0;

        for (let x = start; x <= end; x++) {
            let sumGrad = 0;
            let strongRows = 0;
            let metallicRows = 0;
            let count = 0;
            const innerX = Math.max(0, Math.min(sw - 1, x + (preferOuterDir < 0 ? 3 : -3)));
            for (let y = ySpanStart; y <= ySpanEnd; y++) {
                const diff = Math.abs(luma[y * sw + (x - 1)] - luma[y * sw + (x + 1)]);
                const step = preferOuterDir < 0
                    ? luma[y * sw + (x + 2)] - luma[y * sw + (x - 2)]
                    : luma[y * sw + (x - 2)] - luma[y * sw + (x + 2)];
                const inChroma = chroma[y * sw + innerX];
                const inLuma = luma[y * sw + innerX];
                if (inChroma <= 34 && inLuma >= 120) {
                    metallicRows++;
                }
                const edgeVal = diff + Math.max(0, step * 0.45);
                sumGrad += edgeVal;
                if (diff > 9) strongRows++;
                count++;
            }
            if (count === 0) continue;
            const consistency = strongRows / count;
            const metallicRatio = metallicRows / count;
            if (consistency < 0.25 || metallicRatio < 0.45) continue;
            const score = (sumGrad / count) * (0.5 + consistency) * (0.6 + metallicRatio * 0.6);
            if (score > bestScore) {
                bestScore = score;
                bestX = x;
            }
        }
        return bestScore >= 10 ? bestX : null;
    };

    // Rentang pencarian di luar kompartemen makanan (1.5% - 11.5% dari ukuran kompartemen)
    const topPx =
        findHorizontalRim(box.minY - boxH * 0.115, box.minY - boxH * 0.015, -1) ??
        Math.max(2, Math.round(box.minY - boxH * 0.055));
    const bottomPx =
        findHorizontalRim(box.maxY + boxH * 0.015, box.maxY + boxH * 0.115, 1) ??
        Math.min(sh - 3, Math.round(box.maxY + boxH * 0.055));
    const leftPx =
        findVerticalRim(box.minX - boxW * 0.11, box.minX - boxW * 0.012, -1) ??
        Math.max(2, Math.round(box.minX - boxW * 0.048));
    const rightPx =
        findVerticalRim(box.maxX + boxW * 0.012, box.maxX + boxW * 0.11, 1) ??
        Math.min(sw - 3, Math.round(box.maxX + boxW * 0.048));

    srcCanvas.width = 0;
    srcCanvas.height = 0;

    return {
        left: Math.max(0, Math.min(0.45, leftPx / sw)),
        top: Math.max(0, Math.min(0.45, topPx / sh)),
        right: Math.min(1, Math.max(0.55, rightPx / sw)),
        bottom: Math.min(1, Math.max(0.55, bottomPx / sh)),
        radius: 0.075,
        tiltDeg: 0,
    };
}

function drawRoundedRectPath(ctx, x, y, w, h, r) {
    const rr = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + rr, y);
    ctx.lineTo(x + w - rr, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + rr);
    ctx.lineTo(x + w, y + h - rr);
    ctx.quadraticCurveTo(x + w, y + h, x + w - rr, y + h);
    ctx.lineTo(x + rr, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - rr);
    ctx.lineTo(x, y + rr);
    ctx.quadraticCurveTo(x, y, x + rr, y);
    ctx.closePath();
}

/**
 * Menghasilkan canvas transparan dengan seluruh bagian ompreng utuh
 * sesuai bingkai sudut-melengkung (rounded-rect) + pemangkasan tepi luar berbasis AI & Toleransi.
 */
export function buildOmprengCutoutCanvas(
    sourceImg,
    rotationDeg,
    bounds,
    maxDim = 1280,
    aiCutoutImg = null,
    aiTolerance = 45,
) {
    const srcCanvas = drawSourceRotatedToCanvas(sourceImg, rotationDeg, maxDim);
    const w = srcCanvas.width;
    const h = srcCanvas.height;

    const outCanvas = document.createElement("canvas");
    outCanvas.width = w;
    outCanvas.height = h;
    const tol = Math.max(0, Math.min(100, Number(aiTolerance ?? 45)));
    const ctx = outCanvas.getContext("2d", {
        willReadFrequently: Boolean(aiCutoutImg && tol > 0),
    });

    const x1 = Math.max(0, Math.min(w - 10, (bounds.left ?? 0.05) * w));
    const y1 = Math.max(0, Math.min(h - 10, (bounds.top ?? 0.05) * h));
    const x2 = Math.max(x1 + 10, Math.min(w, (bounds.right ?? 0.95) * w));
    const y2 = Math.max(y1 + 10, Math.min(h, (bounds.bottom ?? 0.95) * h));
    const bw = x2 - x1;
    const bh = y2 - y1;
    const radiusPx = Math.max(0, Number(bounds.radius ?? 0.075) * Math.min(bw, bh));
    const tiltRad = (Number(bounds.tiltDeg || 0) * Math.PI) / 180;

    const cx = (x1 + x2) / 2;
    const cy = (y1 + y2) / 2;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.rotate(tiltRad);
    drawRoundedRectPath(ctx, -bw / 2, -bh / 2, bw, bh, radiusPx);
    ctx.clip();
    ctx.rotate(-tiltRad);
    ctx.translate(-cx, -cy);
    ctx.drawImage(srcCanvas, 0, 0);
    ctx.restore();

    // Pemangkasan dari tepi luar bingkai ke dalam (berhenti di bibir stainless / batas margin toleransi)
    if (aiCutoutImg && tol > 0) {
        const aiCanvas = document.createElement("canvas");
        aiCanvas.width = w;
        aiCanvas.height = h;
        const aiCtx = aiCanvas.getContext("2d", { willReadFrequently: true });
        aiCtx.drawImage(aiCutoutImg, 0, 0, w, h);
        const aiData = aiCtx.getImageData(0, 0, w, h).data;

        const outImgData = ctx.getImageData(0, 0, w, h);
        const outData = outImgData.data;

        const t = tol / 100;
        const alphaLimit = Math.round(28 + t * 212); // 28..240
        const stepLimit = 18 + t * 30; // 18..48 luma barrier
        const marginRatio = 0.02 + t * 0.085; // 2%..10.5% dari ukuran ompreng

        const marginX = Math.max(10, bw * marginRatio);
        const marginY = Math.max(10, bh * marginRatio);
        const innerX1 = x1 + marginX;
        const innerY1 = y1 + marginY;
        const innerX2 = x2 - marginX;
        const innerY2 = y2 - marginY;

        const total = w * h;
        const trimmed = new Uint8Array(total);
        const queue = new Int32Array(total);
        let head = 0;
        let tail = 0;

        const pxLuma = (off) =>
            outData[off] * 0.299 + outData[off + 1] * 0.587 + outData[off + 2] * 0.114;

        const canTrimPixel = (idx, refLuma) => {
            if (trimmed[idx]) return false;
            const off = idx * 4;
            if (outData[off + 3] === 0) return false;

            const x = idx % w;
            const y = (idx - x) / w;
            if (x >= innerX1 && x <= innerX2 && y >= innerY1 && y <= innerY2) {
                return false;
            }

            if (aiData[off + 3] > alphaLimit) return false;

            if (refLuma !== null) {
                const l = pxLuma(off);
                if (Math.abs(l - refLuma) > stepLimit) {
                    // Tetap hapus jika jelas berwarna kayu/kotor atau gelap di tepi luar
                    const chroma = Math.max(outData[off], outData[off + 1], outData[off + 2]) -
                        Math.min(outData[off], outData[off + 1], outData[off + 2]);
                    if (chroma < 26 && l > 115) return false;
                }
            }
            return true;
        };

        const minY = Math.max(0, Math.floor(y1));
        const maxY = Math.min(h - 1, Math.ceil(y2));
        const minX = Math.max(0, Math.floor(x1));
        const maxX = Math.min(w - 1, Math.ceil(x2));

        // Seed piksel solid yang langsung bersentuhan dengan luar batas rounded-rect
        for (let y = minY; y <= maxY; y++) {
            const row = y * w;
            for (let x = minX; x <= maxX; x++) {
                const idx = row + x;
                if (outData[idx * 4 + 3] === 0) continue;
                if (x >= innerX1 && x <= innerX2 && y >= innerY1 && y <= innerY2) continue;

                const touchesOutside =
                    x === 0 ||
                    x === w - 1 ||
                    y === 0 ||
                    y === h - 1 ||
                    outData[(idx - 1) * 4 + 3] === 0 ||
                    outData[(idx + 1) * 4 + 3] === 0 ||
                    outData[(idx - w) * 4 + 3] === 0 ||
                    outData[(idx + w) * 4 + 3] === 0;

                if (touchesOutside && canTrimPixel(idx, null)) {
                    trimmed[idx] = 1;
                    queue[tail++] = idx;
                }
            }
        }

        while (head < tail) {
            const curr = queue[head++];
            const currL = pxLuma(curr * 4);
            const x = curr % w;
            const y = (curr - x) / w;

            if (x > 0 && canTrimPixel(curr - 1, currL)) {
                trimmed[curr - 1] = 1;
                queue[tail++] = curr - 1;
            }
            if (x < w - 1 && canTrimPixel(curr + 1, currL)) {
                trimmed[curr + 1] = 1;
                queue[tail++] = curr + 1;
            }
            if (y > 0 && canTrimPixel(curr - w, currL)) {
                trimmed[curr - w] = 1;
                queue[tail++] = curr - w;
            }
            if (y < h - 1 && canTrimPixel(curr + w, currL)) {
                trimmed[curr + w] = 1;
                queue[tail++] = curr + w;
            }
        }

        for (let i = 0; i < tail; i++) {
            outData[queue[i] * 4 + 3] = 0;
        }

        ctx.putImageData(outImgData, 0, 0);
        aiCanvas.width = 0;
        aiCanvas.height = 0;
    }

    srcCanvas.width = 0;
    srcCanvas.height = 0;
    return outCanvas;
}

/**
 * Untuk mode AI Fix (piring bundar / bebas): mengatur ambang batas toleransi alpha AI
 * dan mengisi lubang transparan yang terkurung di dalam objek.
 */
export function buildFreeAiWithHoleFillCanvas(
    sourceImg,
    aiCutoutImg,
    rotationDeg,
    maxDim = 1280,
    aiTolerance = 50,
) {
    const srcCanvas = drawSourceRotatedToCanvas(sourceImg, rotationDeg, maxDim);
    const w = srcCanvas.width;
    const h = srcCanvas.height;

    const aiCanvas = document.createElement("canvas");
    aiCanvas.width = w;
    aiCanvas.height = h;
    const aiCtx = aiCanvas.getContext("2d", { willReadFrequently: true });
    aiCtx.drawImage(aiCutoutImg, 0, 0, w, h);

    const srcCtx = srcCanvas.getContext("2d", { willReadFrequently: true });
    const srcData = srcCtx.getImageData(0, 0, w, h).data;
    const aiImgData = aiCtx.getImageData(0, 0, w, h);
    const aiData = aiImgData.data;

    const tol = Math.max(0, Math.min(100, Number(aiTolerance ?? 50)));
    const alphaThreshold = Math.round(18 + (tol / 100) * 195); // 18..213

    const total = w * h;
    // 0 = belum diperiksa, 1 = background luar terhubung ke tepi
    const exterior = new Uint8Array(total);
    const queue = new Int32Array(total);
    let head = 0;
    let tail = 0;

    const trySeed = (idx) => {
        if (exterior[idx]) return;
        if (aiData[idx * 4 + 3] <= alphaThreshold) {
            exterior[idx] = 1;
            queue[tail++] = idx;
        }
    };

    for (let x = 0; x < w; x++) {
        trySeed(x);
        trySeed((h - 1) * w + x);
    }
    for (let y = 1; y < h - 1; y++) {
        trySeed(y * w);
        trySeed(y * w + (w - 1));
    }

    while (head < tail) {
        const curr = queue[head++];
        const x = curr % w;
        const y = (curr - x) / w;
        if (x > 0) trySeed(curr - 1);
        if (x < w - 1) trySeed(curr + 1);
        if (y > 0) trySeed(curr - w);
        if (y < h - 1) trySeed(curr + w);
    }

    // Sedikit erosi tepian halo jika toleransi tinggi (>= 65)
    let eroded = null;
    if (tol >= 65) {
        eroded = new Uint8Array(total);
        for (let y = 1; y < h - 1; y++) {
            const row = y * w;
            for (let x = 1; x < w - 1; x++) {
                const idx = row + x;
                if (exterior[idx]) continue;
                if (exterior[idx - 1] || exterior[idx + 1] || exterior[idx - w] || exterior[idx + w]) {
                    eroded[idx] = 1;
                }
            }
        }
    }

    for (let i = 0; i < total; i++) {
        const off = i * 4;
        if (exterior[i] || (eroded && eroded[i])) {
            aiData[off + 3] = 0;
        } else {
            // Di dalam kontur tertutup -> pulihkan penuh dari foto asli
            aiData[off] = srcData[off];
            aiData[off + 1] = srcData[off + 1];
            aiData[off + 2] = srcData[off + 2];
            aiData[off + 3] = 255;
        }
    }

    aiCtx.putImageData(aiImgData, 0, 0);
    srcCanvas.width = 0;
    srcCanvas.height = 0;
    return aiCanvas;
}

/**
 * Menghapus area sisa kecil secara lokal dari titik klik pengguna.
 */
export function eraseSpotAtNormalizedPoint(canvas, seeds = [], aiTolerance = 45) {
    if (!canvas || !Array.isArray(seeds) || seeds.length === 0) return;
    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) return;

    const tol = Math.max(0, Math.min(100, Number(aiTolerance ?? 45)));
    const maxColorDist = Math.round(24 + (tol / 100) * 56);

    const w = canvas.width;
    const h = canvas.height;
    const total = w * h;
    const imgData = ctx.getImageData(0, 0, w, h);
    const data = imgData.data;
    const visited = new Uint8Array(total);
    const queue = new Int32Array(total);

    for (const seed of seeds) {
        const sx = Math.max(0, Math.min(w - 1, Math.round(Number(seed.nx || 0) * (w - 1))));
        const sy = Math.max(0, Math.min(h - 1, Math.round(Number(seed.ny || 0) * (h - 1))));
        const sIdx = sy * w + sx;
        const sOff = sIdx * 4;
        if (data[sOff + 3] < 15) continue;

        const sr = data[sOff];
        const sg = data[sOff + 1];
        const sb = data[sOff + 2];

        let head = 0;
        let tail = 0;
        visited[sIdx] = 1;
        queue[tail++] = sIdx;

        while (head < tail) {
            const curr = queue[head++];
            const off = curr * 4;
            data[off + 3] = 0;

            const x = curr % w;
            const y = (curr - x) / w;

            const checkNeighbor = (nIdx) => {
                if (visited[nIdx]) return;
                const nOff = nIdx * 4;
                if (data[nOff + 3] < 15) return;
                const dr = data[nOff] - sr;
                const dg = data[nOff + 1] - sg;
                const db = data[nOff + 2] - sb;
                const dist = Math.sqrt(dr * dr + dg * dg + db * db);
                if (dist <= maxColorDist) {
                    visited[nIdx] = 1;
                    queue[tail++] = nIdx;
                }
            };

            if (x > 0) checkNeighbor(curr - 1);
            if (x < w - 1) checkNeighbor(curr + 1);
            if (y > 0) checkNeighbor(curr - w);
            if (y < h - 1) checkNeighbor(curr + w);
        }
    }

    ctx.putImageData(imgData, 0, 0);
}

/**
 * Menghasilkan salinan canvas foto asli berotasi untuk kebutuhan Kuas Pulihkan.
 */
export function createRotatedSourceCanvas(sourceImg, rotationDeg = 0, maxDim = 1280) {
    return drawSourceRotatedToCanvas(sourceImg, rotationDeg, maxDim);
}

let sharedBrushScratch = null;

function getBrushScratchCanvas(w, h) {
    if (!sharedBrushScratch) {
        sharedBrushScratch = document.createElement("canvas");
    }
    if (sharedBrushScratch.width !== w || sharedBrushScratch.height !== h) {
        sharedBrushScratch.width = w;
        sharedBrushScratch.height = h;
    }
    return sharedBrushScratch;
}

/**
 * Menggambar satu segmen kuas (Hapus / Pulihkan) langsung ke targetCanvas secara real-time.
 */
export function paintBrushSegmentOnCanvas(
    targetCanvas,
    rotatedOrigCanvas,
    mode,
    p0,
    p1,
    radiusN,
    featherPx = 2,
) {
    if (!targetCanvas || !p0 || !p1) return;
    const w = targetCanvas.width;
    const h = targetCanvas.height;
    const ctx = targetCanvas.getContext("2d");
    if (!ctx) return;

    const r = Math.max(2, Number(radiusN || 0.025) * Math.min(w, h));
    const feather = Math.max(0, Math.min(12, Number(featherPx ?? 2)));
    const x0 = Math.max(0, Math.min(w, p0.nx * w));
    const y0 = Math.max(0, Math.min(h, p0.ny * h));
    const x1 = Math.max(0, Math.min(w, p1.nx * w));
    const y1 = Math.max(0, Math.min(h, p1.ny * h));

    if (mode === "erase") {
        ctx.save();
        ctx.globalCompositeOperation = "destination-out";
        ctx.strokeStyle = "#000000";
        ctx.fillStyle = "#000000";
        if (feather > 0) {
            ctx.shadowColor = "#000000";
            ctx.shadowBlur = feather * 1.4;
        }
        ctx.lineCap = "round";
        ctx.lineJoin = "round";
        ctx.lineWidth = r * 2;
        if (Math.hypot(x1 - x0, y1 - y0) < 0.5) {
            ctx.beginPath();
            ctx.arc(x1, y1, r, 0, Math.PI * 2);
            ctx.fill();
        } else {
            ctx.beginPath();
            ctx.moveTo(x0, y0);
            ctx.lineTo(x1, y1);
            ctx.stroke();
        }
        ctx.restore();
        return;
    }

    if (mode === "restore" && rotatedOrigCanvas) {
        const pad = Math.ceil(r + feather * 2 + 2);
        const bx = Math.max(0, Math.floor(Math.min(x0, x1) - pad));
        const by = Math.max(0, Math.floor(Math.min(y0, y1) - pad));
        const bx2 = Math.min(w, Math.ceil(Math.max(x0, x1) + pad));
        const by2 = Math.min(h, Math.ceil(Math.max(y0, y1) + pad));
        const bw = bx2 - bx;
        const bh = by2 - by;
        if (bw <= 0 || bh <= 0) return;

        const scratch = getBrushScratchCanvas(bw, bh);
        const sCtx = scratch.getContext("2d");
        if (!sCtx) return;

        sCtx.save();
        sCtx.clearRect(0, 0, bw, bh);
        sCtx.globalCompositeOperation = "source-over";
        sCtx.fillStyle = "#ffffff";
        sCtx.strokeStyle = "#ffffff";
        if (feather > 0) {
            sCtx.shadowColor = "#ffffff";
            sCtx.shadowBlur = feather * 1.4;
        }
        sCtx.lineCap = "round";
        sCtx.lineJoin = "round";
        sCtx.lineWidth = r * 2;
        if (Math.hypot(x1 - x0, y1 - y0) < 0.5) {
            sCtx.beginPath();
            sCtx.arc(x1 - bx, y1 - by, r, 0, Math.PI * 2);
            sCtx.fill();
        } else {
            sCtx.beginPath();
            sCtx.moveTo(x0 - bx, y0 - by);
            sCtx.lineTo(x1 - bx, y1 - by);
            sCtx.stroke();
        }
        sCtx.shadowBlur = 0;
        sCtx.globalCompositeOperation = "source-in";
        sCtx.drawImage(rotatedOrigCanvas, bx, by, bw, bh, 0, 0, bw, bh);
        sCtx.restore();

        ctx.save();
        ctx.globalCompositeOperation = "source-over";
        ctx.drawImage(scratch, 0, 0, bw, bh, bx, by, bw, bh);
        ctx.restore();
    }
}

/**
 * Menerapkan seluruh riwayat koreksi manual (spot-erase & goresan kuas hapus/pulihkan).
 */
export function applyManualOpsToCanvas(targetCanvas, rotatedOrigCanvas, ops = []) {
    if (!targetCanvas || !Array.isArray(ops) || ops.length === 0) return;
    const w = targetCanvas.width;
    const h = targetCanvas.height;
    const ctx = targetCanvas.getContext("2d");
    if (!ctx) return;

    for (const op of ops) {
        if (!op) continue;
        if (op.kind === "spot") {
            eraseSpotAtNormalizedPoint(
                targetCanvas,
                [{ nx: op.nx, ny: op.ny }],
                op.tol ?? 45,
            );
            continue;
        }

        if (op.kind === "brush" && Array.isArray(op.points) && op.points.length > 0) {
            const pts = op.points;
            const r = Math.max(2, Number(op.radiusN || 0.025) * Math.min(w, h));

            if (op.mode === "erase") {
                ctx.save();
                ctx.globalCompositeOperation = "destination-out";
                ctx.fillStyle = "#000000";
                ctx.strokeStyle = "#000000";
                ctx.lineCap = "round";
                ctx.lineJoin = "round";
                ctx.lineWidth = r * 2;
                if (pts.length === 1) {
                    ctx.beginPath();
                    ctx.arc(pts[0].nx * w, pts[0].ny * h, r, 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    ctx.beginPath();
                    ctx.moveTo(pts[0].nx * w, pts[0].ny * h);
                    for (let i = 1; i < pts.length; i++) {
                        ctx.lineTo(pts[i].nx * w, pts[i].ny * h);
                    }
                    ctx.stroke();
                }
                ctx.restore();
            } else if (op.mode === "restore" && rotatedOrigCanvas) {
                const scratch = getBrushScratchCanvas(w, h);
                const sCtx = scratch.getContext("2d");
                if (!sCtx) continue;
                sCtx.save();
                sCtx.clearRect(0, 0, w, h);
                sCtx.globalCompositeOperation = "source-over";
                sCtx.fillStyle = "#ffffff";
                sCtx.strokeStyle = "#ffffff";
                sCtx.lineCap = "round";
                sCtx.lineJoin = "round";
                sCtx.lineWidth = r * 2;
                if (pts.length === 1) {
                    sCtx.beginPath();
                    sCtx.arc(pts[0].nx * w, pts[0].ny * h, r, 0, Math.PI * 2);
                    sCtx.fill();
                } else {
                    sCtx.beginPath();
                    sCtx.moveTo(pts[0].nx * w, pts[0].ny * h);
                    for (let i = 1; i < pts.length; i++) {
                        sCtx.lineTo(pts[i].nx * w, pts[i].ny * h);
                    }
                    sCtx.stroke();
                }
                sCtx.globalCompositeOperation = "source-in";
                sCtx.drawImage(rotatedOrigCanvas, 0, 0, w, h);
                sCtx.restore();

                ctx.save();
                ctx.globalCompositeOperation = "source-over";
                ctx.drawImage(scratch, 0, 0);
                ctx.restore();
            }
        }
    }
}

/**
 * Menghaluskan & memudarkan tepian potongan (inward edge feathering O(W*H))
 * tanpa membocorkan warna background di piksel luar.
 */
export function applyAlphaFeatherToCanvas(canvas, featherPx = 2) {
    const r = Math.round(Number(featherPx || 0));
    if (!canvas || r <= 0) return;

    const w = canvas.width;
    const h = canvas.height;
    if (w < 4 || h < 4) return;

    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) return;

    const imgData = ctx.getImageData(0, 0, w, h);
    const data = imgData.data;
    const total = w * h;

    const origAlpha = new Uint8Array(total);
    for (let i = 0; i < total; i++) {
        origAlpha[i] = data[i * 4 + 3];
    }

    const tempH = new Float32Array(total);
    const win = r * 2 + 1;

    // Pass 1: horizontal sliding window blur pada kanal alpha
    for (let y = 0; y < h; y++) {
        const row = y * w;
        let acc = 0;
        for (let k = -r; k <= r; k++) {
            const sx = Math.max(0, Math.min(w - 1, k));
            acc += origAlpha[row + sx];
        }
        tempH[row] = acc / win;
        for (let x = 1; x < w; x++) {
            const addX = Math.min(w - 1, x + r);
            const remX = Math.max(0, x - r - 1);
            acc += origAlpha[row + addX] - origAlpha[row + remX];
            tempH[row + x] = acc / win;
        }
    }

    // Pass 2: vertical sliding window blur + inward clamp + kurva lembut di tepi terluar
    for (let x = 0; x < w; x++) {
        let acc = 0;
        for (let k = -r; k <= r; k++) {
            const sy = Math.max(0, Math.min(h - 1, k));
            acc += tempH[sy * w + x];
        }
        const applyPixel = (idx, blurred) => {
            const oa = origAlpha[idx];
            if (oa === 0) return;
            if (blurred >= 254) {
                data[idx * 4 + 3] = oa;
                return;
            }
            // Peta inward ramp: 127 di tepi terluar menjadi transisi halus 25..255
            const norm = Math.max(0, Math.min(1, (blurred - 90) / 165));
            const faded = Math.round(norm * norm * (3 - 2 * norm) * 255);
            data[idx * 4 + 3] = Math.min(oa, faded);
        };

        applyPixel(x, acc / win);
        for (let y = 1; y < h; y++) {
            const addY = Math.min(h - 1, y + r);
            const remY = Math.max(0, y - r - 1);
            acc += tempH[addY * w + x] - tempH[remY * w + x];
            applyPixel(y * w + x, acc / win);
        }
    }

    ctx.putImageData(imgData, 0, 0);
}
