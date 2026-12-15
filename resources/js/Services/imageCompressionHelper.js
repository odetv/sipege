export const MAX_PHOTO_SIZE_BYTES = 100 * 1024; // 100 KB
export const MIN_PHOTO_COUNT = 4;
export const MAX_PHOTO_COUNT = 8;

export function formatFileSize(bytes) {
    const b = Number(bytes || 0);
    if (b >= 1024 * 1024) {
        return `${(b / (1024 * 1024)).toFixed(2)} MB`;
    }
    return `${Math.max(1, Math.round(b / 1024))} KB`;
}

export function formatEtaText(startedAtMs, completedRatio) {
    if (!startedAtMs || completedRatio <= 0.02) {
        return "Menghitung estimasi...";
    }
    const elapsedMs = Math.max(150, Date.now() - startedAtMs);
    const totalEstimatedMs = elapsedMs / completedRatio;
    const remainingSec = Math.max(
        1,
        Math.ceil((totalEstimatedMs - elapsedMs) / 1000),
    );
    if (remainingSec < 60) {
        return `Estimasi ±${remainingSec} detik lagi`;
    }
    const mins = Math.floor(remainingSec / 60);
    const secs = remainingSec % 60;
    return secs > 0
        ? `Estimasi ±${mins} mnt ${secs} dtk lagi`
        : `Estimasi ±${mins} menit lagi`;
}

function loadImageFromFile(file) {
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

function canvasToBlob(canvas, mimeType, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mimeType, quality);
    });
}

/**
 * Kompres berkas gambar secara bertahap lewat canvas hingga ukuran <= maxBytes (default 100 KB).
 */
export async function compressImageFile(file, maxBytes = MAX_PHOTO_SIZE_BYTES) {
    if (file.size <= maxBytes) {
        return {
            file,
            compressed: false,
            originalSize: file.size,
            finalSize: file.size,
        };
    }

    const img = await loadImageFromFile(file);
    const largestSide = Math.max(img.width, img.height);
    const dimCandidates = [1200, 1024, 860, 720, 600, 480, 360]
        .map((d) => Math.min(largestSide, d))
        .filter((v, i, arr) => arr.indexOf(v) === i);
    const qualitySteps = [0.82, 0.72, 0.62, 0.52, 0.42, 0.32, 0.22];

    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");

    for (const maxDim of dimCandidates) {
        const scale = largestSide > maxDim ? maxDim / largestSide : 1;
        canvas.width = Math.max(1, Math.round(img.width * scale));
        canvas.height = Math.max(1, Math.round(img.height * scale));

        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

        for (const q of qualitySteps) {
            const blob = await canvasToBlob(canvas, "image/jpeg", q);
            if (!blob) continue;
            if (blob.size <= maxBytes) {
                const stem = (file.name || "foto").replace(/\.[^/.]+$/, "");
                const compressedFile = new File([blob], `${stem}.jpg`, {
                    type: "image/jpeg",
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
    }

    throw new Error(
        `Foto "${file.name}" tidak dapat dikompresi hingga di bawah ${formatFileSize(maxBytes)}.`,
    );
}

/**
 * Ambil foto tersimpan dari stream_url, kompres ke <= 100 KB, lalu ganti di backend.
 */
export async function compressAndReplaceStoredPhoto(
    wo,
    foto,
    maxBytes = MAX_PHOTO_SIZE_BYTES,
    replaceRouteName = "laporan.mingguan.dokumentasi.replace-compressed",
) {
    const res = await fetch(foto.stream_url, { credentials: "same-origin" });
    if (!res.ok) {
        throw new Error(
            `Gagal mengunduh berkas "${foto.original_name}" untuk dikompresi.`,
        );
    }
    const blob = await res.blob();
    const rawFile = new File([blob], foto.original_name || "foto.jpg", {
        type: blob.type || foto.mime_type || "image/jpeg",
    });

    const compressedResult = await compressImageFile(rawFile, maxBytes);
    const formData = new FormData();
    formData.append("file", compressedResult.file);

    const { data: json } = await window.axios.post(
        route(replaceRouteName, foto.uuid),
        formData,
        {
            headers: { "Content-Type": "multipart/form-data" },
        },
    );

    if (!json?.success || !json?.file) {
        throw new Error(
            json?.message || "Gagal memperbarui foto terkompresi.",
        );
    }

    const idx = (wo.dokumentasi_files || []).findIndex(
        (f) => f.uuid === foto.uuid,
    );
    if (idx !== -1) {
        wo.dokumentasi_files.splice(idx, 1, json.file);
    }

    return {
        file: json.file,
        name: foto.original_name,
        originalSize: Number(foto.size_bytes || rawFile.size),
        finalSize: Number(json.file.size_bytes || compressedResult.finalSize),
    };
}
