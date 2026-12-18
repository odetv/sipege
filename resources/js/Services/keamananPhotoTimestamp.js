import { loadHtmlImage } from "./menuPosterCanvasRenderer.js";

let timemarkFontsPromise = null;

export function normalizeAngleDeg(deg) {
    const n = Number(deg) || 0;
    return ((n % 360) + 360) % 360;
}

/**
 * Menghitung sudut arah "ATAS dunia nyata" pada bidang layar perangkat (0, 90, 180, 270)
 * dari data sensor DeviceOrientationEvent (beta, gamma) bebas gimbal-lock.
 * Mengembalikan null bila sensor belum tersedia atau perangkat dalam posisi datar (meja/lantai).
 */
export function computePhysicalUpAngleDeg(beta, gamma) {
    if (
        beta === null ||
        beta === undefined ||
        gamma === null ||
        gamma === undefined ||
        !Number.isFinite(Number(beta)) ||
        !Number.isFinite(Number(gamma))
    ) {
        return null;
    }
    const b = (Number(beta) * Math.PI) / 180;
    const g = (Number(gamma) * Math.PI) / 180;
    const ux = -Math.cos(b) * Math.sin(g);
    const uy = Math.sin(b);
    const mag = Math.hypot(ux, uy);
    if (mag < 0.38) {
        return null;
    }
    return normalizeAngleDeg((Math.atan2(ux, uy) * 180) / Math.PI);
}

/**
 * Menghitung rotasi relatif (0, 90, 180, 270 derajat searah sudut layar) antara
 * gravitasi fisik perangkat dan orientasi layar browser saat ini.
 * - Jika layar browser sudah ikut berotasi (Auto-Rotate ON: screenAngle !== 0),
 *   stream kamera sudah otomatis tegak lurus -> selalu kembalikan 0 agar tidak dobel putar.
 * - Jika layar terkunci (screenAngle === 0), pakai ambang sudut tegas supaya posisi agak datar
 *   atau menghadap ke atas/bawah tidak mudah memicu balik 180° secara keliru.
 */
export function computeRelativeDeviceRotation({
    beta,
    gamma,
    screenAngle = 0,
    prevRelativeDeg = 0,
} = {}) {
    const normScreen = normalizeAngleDeg(screenAngle);
    if (normScreen !== 0) {
        return 0;
    }

    const prev = [0, 90, 180, 270].includes(prevRelativeDeg) ? prevRelativeDeg : 0;
    if (
        beta === null ||
        beta === undefined ||
        gamma === null ||
        gamma === undefined ||
        !Number.isFinite(Number(beta)) ||
        !Number.isFinite(Number(gamma))
    ) {
        return prev;
    }

    const b = (Number(beta) * Math.PI) / 180;
    const g = (Number(gamma) * Math.PI) / 180;
    const ux = -Math.cos(b) * Math.sin(g);
    const uy = Math.sin(b);
    const mag = Math.hypot(ux, uy);

    // Posisi hampir datar (meja/menghadap langit-langit atau lantai): pertahankan orientasi stabil
    if (mag < 0.55) {
        return prev;
    }

    const diff = normalizeAngleDeg((Math.atan2(ux, uy) * 180) / Math.PI);
    // Hanya balik 180° jika perangkat benar-benar dibalik terbalik (uy <= -0.72, sekitar >=46° terbalik)
    if (uy <= -0.72 && Math.abs(ux) < 0.52) {
        return 180;
    }
    if (diff <= 35 || diff >= 325) return 0;
    if (diff >= 55 && diff <= 125 && Math.abs(ux) >= 0.58) return 90;
    if (diff >= 235 && diff <= 305 && Math.abs(ux) >= 0.58) return 270;
    return prev;
}

export function getEffectiveOrientationLabel(relativeDeg = 0, streamW = 4, streamH = 3) {
    const swapAxes = relativeDeg === 90 || relativeDeg === 270;
    const outW = swapAxes ? streamH : streamW;
    const outH = swapAxes ? streamW : streamH;
    const isLandscape = outW >= outH;
    if (relativeDeg === 180) {
        return isLandscape ? "Lanskap (Terbalik 180°)" : "Potret (Terbalik 180°)";
    }
    if (relativeDeg === 90 || relativeDeg === 270) {
        return isLandscape ? `Lanskap (${relativeDeg}°)` : `Potret (${relativeDeg}°)`;
    }
    return isLandscape ? "Lanskap" : "Potret";
}

export async function requestDeviceOrientationPermissionIfNeeded() {
    if (
        typeof window !== "undefined" &&
        typeof window.DeviceOrientationEvent !== "undefined" &&
        typeof window.DeviceOrientationEvent.requestPermission === "function"
    ) {
        try {
            const res = await window.DeviceOrientationEvent.requestPermission();
            return res === "granted";
        } catch {
            return false;
        }
    }
    return true;
}

/**
 * Memastikan webfont lokal Roboto & Roboto Condensed dimuat ke FontFaceSet sebelum
 * Canvas 2D mencetak watermark Timemark agar font identik di seluruh perangkat.
 */
export async function ensureTimemarkFontsLoaded() {
    if (typeof document === "undefined" || !document.fonts?.load) {
        return;
    }
    if (!timemarkFontsPromise) {
        const descriptors = [
            '400 20px "Roboto"',
            '500 20px "Roboto"',
            '700 20px "Roboto"',
            '500 64px "Roboto Condensed"',
            '600 64px "Roboto Condensed"',
            '700 64px "Roboto Condensed"',
        ];
        timemarkFontsPromise = Promise.allSettled(
            descriptors.map((d) => document.fonts.load(d)),
        ).then(() => document.fonts.ready);
    }
    await timemarkFontsPromise;
}

/**
 * Memecah waktu & tanggal WITA (Asia/Makassar) persis gaya Timemark (HH:MM, DD/MM/YYYY, Hari).
 */
export function getWitaTimemarkParts(dateInput = new Date()) {
    try {
        const dt = dateInput instanceof Date ? dateInput : new Date(dateInput);
        const hmPart = new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
        })
            .format(dt)
            .replace(/\./g, ":");
        const secPart = new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            second: "2-digit",
        })
            .format(dt)
            .padStart(2, "0");
        const dayNum = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            day: "2-digit",
        }).format(dt);
        const monthNum = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            month: "2-digit",
        }).format(dt);
        const yearNum = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            year: "numeric",
        }).format(dt);
        const dayName = new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            weekday: "long",
        }).format(dt);

        const dateSlash = `${dayNum}/${monthNum}/${yearNum}`;
        return {
            hm: hmPart,
            sec: secPart,
            timeFull: hmPart,
            dateSlash,
            dayName,
            stampText: `${hmPart} | ${dateSlash} (${dayName})`,
        };
    } catch {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, "0");
        const hm = `${pad(d.getHours())}:${pad(d.getMinutes())}`;
        const dateSlash = `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
        return {
            hm,
            sec: pad(d.getSeconds()),
            timeFull: hm,
            dateSlash,
            dayName: "",
            stampText: `${hm} | ${dateSlash}`,
        };
    }
}

export function formatNowWitaStamp(dateInput = new Date()) {
    return getWitaTimemarkParts(dateInput).stampText;
}

function getCurrentBrowserPosition(timeoutMs = 6000) {
    return new Promise((resolve) => {
        if (typeof navigator === "undefined" || !navigator.geolocation) {
            resolve(null);
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                resolve({
                    latitude: Number(pos.coords.latitude.toFixed(7)),
                    longitude: Number(pos.coords.longitude.toFixed(7)),
                });
            },
            () => resolve(null),
            { enableHighAccuracy: true, timeout: timeoutMs, maximumAge: 15000 },
        );
    });
}

function hasValidCoord(lat, lng) {
    return (
        lat !== null &&
        lat !== undefined &&
        lat !== "" &&
        lng !== null &&
        lng !== undefined &&
        lng !== "" &&
        !Number.isNaN(Number(lat)) &&
        !Number.isNaN(Number(lng))
    );
}

/**
 * Mengambil koordinat GPS & alamat hasil reverse-geocode sesuai koordinat GPS tersebut.
 */
export async function resolveTimemarkLocationMeta({
    latitude = null,
    longitude = null,
    reverseGeocodeUrl = "",
    fallbackLokasi = "",
    fallbackAddress = "",
} = {}) {
    let lat = hasValidCoord(latitude, longitude) ? Number(latitude) : null;
    let lng = hasValidCoord(latitude, longitude) ? Number(longitude) : null;

    if (lat === null || lng === null) {
        const gps = await getCurrentBrowserPosition(6000);
        if (gps) {
            lat = gps.latitude;
            lng = gps.longitude;
        }
    }

    let address = "";
    if (lat !== null && lng !== null) {
        if (reverseGeocodeUrl) {
            try {
                const sep = reverseGeocodeUrl.includes("?") ? "&" : "?";
                const resp = await fetch(
                    `${reverseGeocodeUrl}${sep}lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`,
                    { headers: { Accept: "application/json" } },
                );
                if (resp.ok) {
                    const data = await resp.json();
                    if (data?.address) {
                        address = String(data.address).trim();
                    }
                }
            } catch {
                // Fallback di bawah
            }
        }

        if (!address) {
            try {
                const resp2 = await fetch(
                    `https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${encodeURIComponent(lat)}&longitude=${encodeURIComponent(lng)}&localityLanguage=id`,
                );
                if (resp2.ok) {
                    const d2 = await resp2.json();
                    const parts = [
                        d2?.locality,
                        d2?.city,
                        d2?.principalSubdivision,
                        d2?.countryName,
                    ]
                        .map((s) => String(s || "").trim())
                        .filter(Boolean);
                    address = [...new Set(parts)].join(", ");
                }
            } catch {
                // Abaikan jika offline
            }
        }
    }

    if (!address) {
        address = [fallbackLokasi, fallbackAddress]
            .map((s) => String(s || "").trim())
            .filter(Boolean)
            .join(" — ");
    }

    return {
        latitude: lat,
        longitude: lng,
        address,
    };
}

function wrapTextLines(ctx, text, maxWidth, maxLines = 3) {
    const clean = String(text || "").replace(/\s+/g, " ").trim();
    if (!clean) return [];
    const words = clean.split(" ");
    const lines = [];
    let current = "";

    for (let i = 0; i < words.length; i++) {
        const test = current ? `${current} ${words[i]}` : words[i];
        if (ctx.measureText(test).width <= maxWidth) {
            current = test;
        } else {
            if (current) {
                lines.push(current);
                current = words[i];
            } else {
                lines.push(words[i]);
                current = "";
            }
            if (lines.length >= maxLines) break;
        }
    }
    if (current && lines.length < maxLines) {
        lines.push(current);
    } else if (lines.length === maxLines && current) {
        let last = lines[maxLines - 1];
        while (last.length > 3 && ctx.measureText(`${last}…`).width > maxWidth) {
            last = last.slice(0, -1);
        }
        lines[maxLines - 1] = `${last}…`;
    }
    return lines;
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
            reject(new Error("Gagal memuat gambar kamera untuk pemberian timestamp."));
        };
        img.src = url;
    });
}

function drawSharpCircularLogo(ctx, img, cx, cy, radius) {
    ctx.save();
    ctx.shadowColor = "rgba(0, 0, 0, 0.35)";
    ctx.shadowBlur = 10;
    ctx.shadowOffsetY = 2;

    ctx.fillStyle = "#FFFFFF";
    ctx.beginPath();
    ctx.arc(cx, cy, radius, 0, Math.PI * 2);
    ctx.fill();
    ctx.shadowColor = "transparent";

    ctx.beginPath();
    ctx.arc(cx, cy, radius - 3, 0, Math.PI * 2);
    ctx.clip();

    const iw = img.naturalWidth || img.width || radius * 2;
    const ih = img.naturalHeight || img.height || radius * 2;
    const box = (radius - 3) * 2;
    const scale = Math.min(box / iw, box / ih);
    const dw = iw * scale;
    const dh = ih * scale;
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(img, cx - dw / 2, cy - dh / 2, dw, dh);
    ctx.restore();
}

function loadImageFromBlob(blob) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(blob);
        const img = new Image();
        img.onload = () => {
            URL.revokeObjectURL(url);
            resolve(img);
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error("Gagal memuat gambar hasil kompresi."));
        };
        img.src = url;
    });
}

function canvasToJpegBlob(canvas, quality = 0.9) {
    return new Promise((resolve) => {
        canvas.toBlob((b) => resolve(b), "image/jpeg", quality);
    });
}

/**
 * Mengompresi HANYA latar foto kamera (tanpa overlay teks) ke anggaran byte tertentu.
 * Dengan memisahkan kompresi latar sebelum menggambar Timemark pada kanvas beresolusi penuh,
 * teks waktu, alamat, koordinat, dan logo BGN tetap tajam & tidak buram meski total file <= 100 KB.
 */
async function createCompactBackgroundLayer(img, targetW, targetH, bgBudgetBytes) {
    const bgCanvas = document.createElement("canvas");
    const bgCtx = bgCanvas.getContext("2d");
    if (!bgCtx) return img;

    const scaleSteps = [0.85, 0.72, 0.58, 0.46];
    const qualitySteps = [0.76, 0.64, 0.52, 0.40, 0.30];

    let smallestBlob = null;
    for (const s of scaleSteps) {
        bgCanvas.width = Math.max(240, Math.round(targetW * s));
        bgCanvas.height = Math.max(180, Math.round(targetH * s));
        bgCtx.imageSmoothingEnabled = true;
        bgCtx.imageSmoothingQuality = "high";
        bgCtx.clearRect(0, 0, bgCanvas.width, bgCanvas.height);
        bgCtx.drawImage(img, 0, 0, bgCanvas.width, bgCanvas.height);

        for (const q of qualitySteps) {
            const blob = await canvasToJpegBlob(bgCanvas, q);
            if (!blob) continue;
            if (!smallestBlob || blob.size < smallestBlob.size) {
                smallestBlob = blob;
            }
            if (blob.size <= bgBudgetBytes) {
                return loadImageFromBlob(blob).catch(() => img);
            }
        }
    }

    if (smallestBlob) {
        return loadImageFromBlob(smallestBlob).catch(() => img);
    }
    return img;
}

function drawCrispTimemarkText(ctx, text, x, y, maxW, outlineWidth = 2) {
    const rx = Math.round(x);
    const ry = Math.round(y);
    ctx.save();
    ctx.shadowColor = "transparent";
    ctx.lineJoin = "round";
    ctx.miterLimit = 2;
    ctx.strokeStyle = "rgba(0, 0, 0, 0.52)";
    ctx.lineWidth = Math.max(1.2, outlineWidth);
    if (maxW) {
        ctx.strokeText(text, rx, ry, maxW);
    } else {
        ctx.strokeText(text, rx, ry);
    }
    ctx.restore();

    if (maxW) {
        ctx.fillText(text, rx, ry, maxW);
    } else {
        ctx.fillText(text, rx, ry);
    }
}

function renderTimemarkOverlay(ctx, w, h, { tm, sppgText, alamatRaw, coordStr, logoImg }) {
    const uiScale = Math.max(0.75, Math.min(1.28, Math.min(w, h) / 760));
    const padX = Math.round(24 * uiScale);
    const padBottom = Math.round(22 * uiScale);
    const maxTextW = Math.max(220, Math.round(w * 0.8));

    const logoRadius = logoImg ? Math.round(50 * uiScale) : 0;
    const logoGap = logoImg ? Math.round(14 * uiScale) : 0;
    const timeFontSize = Math.round(68 * uiScale);
    const dateFontSize = Math.round(21 * uiScale);
    const subFontSize = Math.round(18.5 * uiScale);
    const coordFontSize = Math.round(16 * uiScale);
    const subLineH = Math.round(25 * uiScale);

    ctx.font = `500 ${subFontSize}px 'Roboto', sans-serif`;
    const addressLines = alamatRaw ? wrapTextLines(ctx, alamatRaw, maxTextW, 3) : [];

    const timeRowH = Math.round(timeFontSize * 1.02);
    const detailsLinesCount = (sppgText ? 1 : 0) + addressLines.length + 1;
    const detailsGap = Math.round(12 * uiScale);

    const totalBlockH =
        (logoImg ? logoRadius * 2 + logoGap : 0) +
        timeRowH +
        detailsGap +
        detailsLinesCount * subLineH;

    const gradTop = Math.max(0, h - padBottom - totalBlockH - Math.round(54 * uiScale));
    const grad = ctx.createLinearGradient(0, gradTop, 0, h);
    grad.addColorStop(0, "rgba(0, 0, 0, 0)");
    grad.addColorStop(0.38, "rgba(0, 0, 0, 0.36)");
    grad.addColorStop(1, "rgba(0, 0, 0, 0.68)");
    ctx.fillStyle = grad;
    ctx.fillRect(0, gradTop, w, h - gradTop);

    let cursorY = h - padBottom - totalBlockH;

    // 1. Logo BGN bulat di atas jam (jika tersedia)
    if (logoImg) {
        drawSharpCircularLogo(
            ctx,
            logoImg,
            Math.round(padX + logoRadius),
            Math.round(cursorY + logoRadius),
            logoRadius,
        );
        cursorY += logoRadius * 2 + logoGap;
    }

    ctx.save();
    ctx.shadowColor = "rgba(0, 0, 0, 0.62)";
    ctx.shadowBlur = Math.max(1.5, Math.round(2.5 * uiScale));
    ctx.shadowOffsetY = 1;
    ctx.textAlign = "left";

    // 2. Baris Jam Besar (22:02) | Garis Kuning | Tanggal (16/12/2026) & Hari (Rabu)
    ctx.fillStyle = "#FFFFFF";
    ctx.textBaseline = "top";
    ctx.font = `500 ${timeFontSize}px 'Roboto Condensed', sans-serif`;
    const hmWidth = ctx.measureText(tm.hm).width;
    drawCrispTimemarkText(ctx, tm.hm, padX, cursorY, null, Math.max(2, 2.8 * uiScale));

    // Garis vertikal kuning Timemark
    const barX = Math.round(padX + hmWidth + 14 * uiScale);
    const barW = Math.max(3, Math.round(4 * uiScale));
    ctx.fillStyle = "#FACC15";
    ctx.fillRect(
        barX,
        Math.round(cursorY + 8 * uiScale),
        barW,
        Math.round(timeRowH - 14 * uiScale),
    );

    // Tanggal DD/MM/YYYY & Hari di sebelah garis kuning
    const dateX = Math.round(barX + barW + 12 * uiScale);
    const maxDateW = Math.max(120, w - dateX - padX);
    ctx.fillStyle = "#FFFFFF";
    ctx.font = `500 ${dateFontSize}px 'Roboto', sans-serif`;
    drawCrispTimemarkText(ctx, tm.dateSlash, dateX, cursorY + 6 * uiScale, maxDateW, 1.8 * uiScale);
    drawCrispTimemarkText(
        ctx,
        tm.dayName || "",
        dateX,
        cursorY + timeRowH - dateFontSize - 6 * uiScale,
        maxDateW,
        1.8 * uiScale,
    );

    cursorY += timeRowH + detailsGap;

    // 3. Nama SPPG, Alamat sesuai GPS, dan Titik Koordinat
    if (sppgText) {
        ctx.fillStyle = "#FFFFFF";
        ctx.font = `700 ${subFontSize}px 'Roboto', sans-serif`;
        drawCrispTimemarkText(ctx, sppgText, padX, cursorY, maxTextW, 1.9 * uiScale);
        cursorY += subLineH;
    }

    if (addressLines.length > 0) {
        ctx.fillStyle = "#FFFFFF";
        ctx.font = `500 ${subFontSize}px 'Roboto', sans-serif`;
        addressLines.forEach((ln) => {
            drawCrispTimemarkText(ctx, ln, padX, cursorY, maxTextW, 1.7 * uiScale);
            cursorY += subLineH;
        });
    }

    ctx.fillStyle = "#F1F5F9";
    ctx.font = `500 ${coordFontSize}px 'Roboto', sans-serif`;
    drawCrispTimemarkText(ctx, coordStr, padX, cursorY, maxTextW, 1.6 * uiScale);
    ctx.restore();
}

/**
 * Menempelkan watermark Timemark-style dengan ketajaman maksimal meski hasil <= 100 KB:
 * - Memisahkan kompresi latar foto terlebih dahulu
 * - Menggambar overlay Timemark langsung pada kanvas beresolusi tinggi (min 960px sisi terpanjang)
 * - Mengekspor satu kali pada kualitas JPEG optimal agar teks & logo tetap jernih.
 */
export async function stampKeamananPhotoTimestamp(file, meta = {}) {
    const [, img, logoImg] = await Promise.all([
        ensureTimemarkFontsLoaded().catch(() => {}),
        loadImageFromFile(file),
        meta.logoUrl
            ? loadHtmlImage(meta.logoUrl).catch(() => null)
            : Promise.resolve(null),
    ]);

    const srcW = Math.max(1, img.naturalWidth || img.width || 1080);
    const srcH = Math.max(1, img.naturalHeight || img.height || 810);
    const aspect = srcW / srcH;

    const tm = getWitaTimemarkParts(meta.capturedAt || new Date());
    const sppgText = String(meta.sppgName || "").trim();
    const alamatRaw = String(meta.address || meta.lokasi || "").trim();
    const coordStr = hasValidCoord(meta.latitude, meta.longitude)
        ? `Koordinat: ${Number(meta.latitude).toFixed(6)}, ${Number(meta.longitude).toFixed(6)}`
        : "Koordinat GPS: Tidak tersedia (aktifkan izin lokasi)";

    const overlayData = { tm, sppgText, alamatRaw, coordStr, logoImg };
    const maxBytes = Number(meta.maxBytes) > 0 ? Number(meta.maxBytes) : 0;

    // Tanpa batas maxBytes: render langsung resolusi penuh (maks 1280px) kualitas 0.92
    if (!maxBytes) {
        const longSide = Math.min(1280, Math.max(960, Math.max(srcW, srcH)));
        const w = aspect >= 1 ? longSide : Math.max(320, Math.round(longSide * aspect));
        const h = aspect >= 1 ? Math.max(240, Math.round(longSide / aspect)) : longSide;
        const canvas = document.createElement("canvas");
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext("2d");
        if (!ctx) throw new Error("Canvas 2D tidak tersedia.");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(img, 0, 0, w, h);
        renderTimemarkOverlay(ctx, w, h, overlayData);
        const blob = await canvasToJpegBlob(canvas, 0.92);
        if (!blob) throw new Error("Gagal membuat gambar Timemark.");
        const baseName = String(file.name || `keamanan_${Date.now()}.jpg`).replace(/\.[^.]+$/, "");
        return {
            file: new File([blob], `${baseName}_timemark.jpg`, { type: "image/jpeg" }),
            stampText: tm.stampText,
            address: alamatRaw,
            latitude: meta.latitude,
            longitude: meta.longitude,
        };
    }

    // Dengan batas maxBytes (mis. 100 KB): latar dikompresi lebih dulu agar teks Timemark bisa
    // digambar di resolusi >= 900px pada kualitas tinggi dalam 1 kali ekspor.
    const canvasLongSides = [1080, 960, 860];
    const bgBudgetRatios = [0.56, 0.42];
    const finalQualitySteps = [0.88, 0.82, 0.76, 0.70, 0.62, 0.54];

    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");
    if (!ctx) throw new Error("Canvas 2D tidak tersedia.");

    let bestBlob = null;

    for (const budgetRatio of bgBudgetRatios) {
        const bgBudget = Math.max(18 * 1024, Math.round(maxBytes * budgetRatio));
        const firstLong = canvasLongSides[0];
        const initW = aspect >= 1 ? firstLong : Math.max(320, Math.round(firstLong * aspect));
        const initH = aspect >= 1 ? Math.max(240, Math.round(firstLong / aspect)) : firstLong;
        const compactBgImg = await createCompactBackgroundLayer(img, initW, initH, bgBudget);

        for (const longSide of canvasLongSides) {
            const w = aspect >= 1 ? longSide : Math.max(320, Math.round(longSide * aspect));
            const h = aspect >= 1 ? Math.max(240, Math.round(longSide / aspect)) : longSide;

            canvas.width = w;
            canvas.height = h;
            ctx.fillStyle = "#0F172A";
            ctx.fillRect(0, 0, w, h);
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = "high";
            ctx.drawImage(compactBgImg, 0, 0, w, h);
            renderTimemarkOverlay(ctx, w, h, overlayData);

            for (const q of finalQualitySteps) {
                const blob = await canvasToJpegBlob(canvas, q);
                if (!blob) continue;
                if (!bestBlob || blob.size < bestBlob.size) {
                    bestBlob = blob;
                }
                if (blob.size <= maxBytes) {
                    const baseName = String(file.name || `keamanan_${Date.now()}.jpg`).replace(/\.[^.]+$/, "");
                    return {
                        file: new File([blob], `${baseName}_timemark.jpg`, { type: "image/jpeg" }),
                        stampText: tm.stampText,
                        address: alamatRaw,
                        latitude: meta.latitude,
                        longitude: meta.longitude,
                    };
                }
            }
        }
    }

    if (!bestBlob) {
        throw new Error("Gagal membuat gambar Timemark.");
    }

    const baseName = String(file.name || `keamanan_${Date.now()}.jpg`).replace(/\.[^.]+$/, "");
    return {
        file: new File([bestBlob], `${baseName}_timemark.jpg`, { type: "image/jpeg" }),
        stampText: tm.stampText,
        address: alamatRaw,
        latitude: meta.latitude,
        longitude: meta.longitude,
    };
}
