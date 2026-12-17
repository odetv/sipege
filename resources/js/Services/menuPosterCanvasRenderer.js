/**
 * Renderer Canvas 2D Resolusi Tinggi (1080 x 1350 px / 4:5 Portrait)
 * untuk Desain Gambar Menu Harian (Porsi Normal: Porsi Besar & Porsi Kecil) -> .JPG
 * Menggunakan progressive multi-step downscaling agar logo & foto tetap tajam.
 */

import { renderExtraPosterTemplate } from "./menuPosterTemplatesExtra.js";

export const POSTER_WIDTH = 1080;
export const POSTER_HEIGHT = 1350;

export const MENU_POSTER_TEMPLATES = [
    {
        id: "template_1",
        name: "Ceria Nusantara",
        badge: "Default",
        category: "Ceria & Ilustratif",
        colors: ["#7BD1FA", "#4ADE80", "#F472B6", "#60A5FA"],
        description: "Template utama langit cerah, awan, rumput hijau, dan kartu PB/PK.",
        isDefault: true,
    },
    {
        id: "template_2",
        name: "Biru Royal & Emas",
        badge: "Kontras",
        category: "Resmi & Bold",
        colors: ["#1748A3", "#FACC15", "#FFFFFF", "#0C2D6D"],
        description: "Latar biru tua kontras dengan grid gizi emas dan daftar kelompok penerima.",
    },
    {
        id: "template_3",
        name: "Biru Modern Geometris",
        badge: "Simetris",
        category: "Minimalis Bento",
        colors: ["#2E54AA", "#FACC15", "#16357C", "#FFFFFF"],
        description: "Tata letak bento zig-zag dengan kartu total porsi menonjol.",
    },
    {
        id: "template_4",
        name: "Krem Edukatif Oranye",
        badge: "Klasik",
        category: "Pastel Hangat",
        colors: ["#FBF5E8", "#EA580C", "#065F46", "#DC2626"],
        description: "Nuansa krem hangat dengan tabel perbandingan gizi dan daftar sekolah.",
    },
    {
        id: "template_5",
        name: "Hijau Editorial Minimalis",
        badge: "Editorial",
        category: "Modern & Rapi",
        colors: ["#194331", "#FAFAF7", "#F59E0B", "#B45309"],
        description: "Header hijau hutan tegas dengan ikon gizi 5 kolom yang bersih.",
    },
    {
        id: "template_6",
        name: "Hijau Fresh Modern",
        badge: "Lengkap",
        category: "Bersih & Informatif",
        colors: ["#E2E8F0", "#0F1E3F", "#FFFFFF", "#334155"],
        description: "Menampilkan detail komponen menu, daftar PM, dan dua tabel gizi terstruktur.",
    },
    {
        id: "template_7",
        name: "Jurnal Biru & Kertas Kraf",
        badge: "Playful",
        category: "Kolase Jurnal",
        colors: ["#D3E2F4", "#FACC15", "#EF4444", "#2563EB"],
        description: "Gaya kolase pita warna dengan kartu terpisah dan ringkasan jenjang PM.",
    },
    {
        id: "template_8",
        name: "Biru Kuning Sekolah",
        badge: "Sekolah",
        category: "Ceria Siswa",
        colors: ["#0B2447", "#FACC15", "#16A34A", "#84CC16"],
        description: "Banner navy lengkung dengan rincian jenjang TK/SD/SMP/SMA & karakter siswa.",
    },
    {
        id: "template_9",
        name: "Hijau Segar Buah & Sayur",
        badge: "Alami",
        category: "Gizi Seimbang",
        colors: ["#E2EFE0", "#14532D", "#F59E0B", "#FFFFFF"],
        description: "Dihiasi ilustrasi pangan sehat, tabel gizi ganda, dan rincian jenjang PM.",
    },
    {
        id: "template_10",
        name: "Teal Bersih & Ringkas",
        badge: "Dashboard",
        category: "Ringkas & Tegas",
        colors: ["#E2EAE7", "#134E4A", "#6B9B7B", "#FACC15"],
        description: "Kartu ringkasan jenjang PM 5 kotak dengan tabel perbandingan gizi penuh.",
    },
    {
        id: "template_11",
        name: "Hijau Alam & Sekolah",
        badge: "Operasional",
        category: "Distribusi MBG",
        colors: ["#0D5C36", "#65A30D", "#F59E0B", "#FAFAF7"],
        description: "Gelombang hijau alam dengan ilustrasi armada distribusi & gedung sekolah.",
    },
    {
        id: "template_12",
        name: "Pink Blush Estetik",
        badge: "Estetik",
        category: "Pastel Lembut",
        colors: ["#FFF8FA", "#FCE7F3", "#6B1136", "#EC4899"],
        description: "Desain lembut nuansa merah muda & marun dengan susunan 2 kolom simetris.",
    },
    {
        id: "template_13",
        name: "Ceria Anak Sekolah",
        badge: "Anak",
        category: "Ceria & Ramah",
        colors: ["#FEF3C7", "#FCE7F3", "#5C3414", "#65A30D"],
        description: "Bingkai awan lembut diapit siswa ceria, bullet menu, dan kapsul total PM.",
    },
];

export const DEFAULT_NUTRITION_FIELDS = [
    { key: "energi", label: "Energi", unit: "kkal" },
    { key: "lemak", label: "Lemak", unit: "g" },
    { key: "karbohidrat", label: "Karbohidrat", unit: "g" },
    { key: "protein", label: "Protein", unit: "g" },
    { key: "serat", label: "Serat", unit: "g" },
];

export const DEFAULT_POSTER_TEXTS = {
    posterTitle: "Menu MBG Harian",
    datePrefix: "",
    menuSectionLabel: "Menu Hari Ini",
    pmSectionLabel: "Total Penerima Manfaat :",
    pmUnitLabel: "Porsi",
    pbTitle: "Porsi Besar",
    pbSubtitle: "Kandungan Gizi (Porsi Besar)",
    pkTitle: "Porsi Kecil",
    pkSubtitle: "Kandungan Gizi (Porsi Kecil)",
    leftTags: ["Makan Sehat", "Tumbuh Optimal", "Raih Masa Depan"],
    rightSignLines: ["Makan", "Bergizi", "Gratis"],
};

export const DEFAULT_CARD_THEMES = {
    pb: {
        bgColor: "#FFF1F5",
        borderColor: "#F9A8D4",
        accentColor: "#F472B6",
        accentDark: "#DB2777",
    },
    pk: {
        bgColor: "#EFF7FF",
        borderColor: "#93C5FD",
        accentColor: "#60A5FA",
        accentDark: "#2563EB",
    },
};

function roundRectPath(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function formatNumberIndo(val) {
    const num = Number(val);
    if (!Number.isFinite(num) || num === 0) return "0";
    const rounded = Math.round(num * 100) / 100;
    return rounded.toLocaleString("id-ID", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

function formatIntegerIndo(val) {
    const num = Math.round(Number(val) || 0);
    return num.toLocaleString("id-ID");
}

function wrapLines(ctx, text, maxWidth, maxLines = 3) {
    const clean = String(text || "-").replace(/\s+/g, " ").trim() || "-";
    const words = clean.split(" ");
    const lines = [];
    let current = "";

    for (let i = 0; i < words.length; i++) {
        const word = words[i];
        const test = current ? `${current} ${word}` : word;
        if (ctx.measureText(test).width <= maxWidth) {
            current = test;
        } else {
            if (current) {
                lines.push(current);
                current = word;
            } else {
                lines.push(word);
                current = "";
            }
            if (lines.length >= maxLines) {
                break;
            }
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

/**
 * Downscaling multi-langkah (mipmapping) agar gambar beresolusi besar (logo PNG / foto)
 * tidak buram atau bergerigi saat digambar di ukuran lebih kecil pada Canvas 2D.
 */
function createProgressiveResizedCanvas(img, targetW, targetH) {
    const srcW = Math.max(1, img.naturalWidth || img.width || targetW);
    const srcH = Math.max(1, img.naturalHeight || img.height || targetH);

    // Jika gambar tidak lebih besar dari 2x target, gambar langsung dengan high smoothing
    if (srcW <= targetW * 2 && srcH <= targetH * 2) {
        return null;
    }

    let curW = srcW;
    let curH = srcH;
    let curCanvas = document.createElement("canvas");
    curCanvas.width = curW;
    curCanvas.height = curH;
    let curCtx = curCanvas.getContext("2d");
    curCtx.imageSmoothingEnabled = true;
    curCtx.imageSmoothingQuality = "high";
    curCtx.drawImage(img, 0, 0, curW, curH);

    while (curW * 0.5 > targetW && curH * 0.5 > targetH) {
        const nextW = Math.max(targetW, Math.round(curW * 0.5));
        const nextH = Math.max(targetH, Math.round(curH * 0.5));
        const stepCanvas = document.createElement("canvas");
        stepCanvas.width = nextW;
        stepCanvas.height = nextH;
        const stepCtx = stepCanvas.getContext("2d");
        stepCtx.imageSmoothingEnabled = true;
        stepCtx.imageSmoothingQuality = "high";
        stepCtx.drawImage(curCanvas, 0, 0, curW, curH, 0, 0, nextW, nextH);

        curCanvas.width = 0;
        curCanvas.height = 0;
        curCanvas = stepCanvas;
        curW = nextW;
        curH = nextH;
    }

    return curCanvas;
}

const alphaProbeCache = new WeakMap();

function imageHasTransparency(img) {
    if (!img || typeof document === "undefined") return false;
    if (alphaProbeCache.has(img)) return alphaProbeCache.get(img);

    let hasAlpha = false;
    try {
        const probe = document.createElement("canvas");
        probe.width = 24;
        probe.height = 18;
        const pCtx = probe.getContext("2d", { willReadFrequently: true });
        if (pCtx) {
            pCtx.clearRect(0, 0, 24, 18);
            pCtx.drawImage(img, 0, 0, 24, 18);
            const data = pCtx.getImageData(0, 0, 24, 18).data;
            let transparentCount = 0;
            for (let i = 3; i < data.length; i += 4) {
                if (data[i] < 240) {
                    transparentCount++;
                    if (transparentCount >= 6) {
                        hasAlpha = true;
                        break;
                    }
                }
            }
        }
    } catch {
        hasAlpha = false;
    }

    alphaProbeCache.set(img, hasAlpha);
    return hasAlpha;
}

function drawCoverImage(ctx, img, x, y, w, h) {
    const iw = img.naturalWidth || img.width || w;
    const ih = img.naturalHeight || img.height || h;
    const scale = Math.max(w / iw, h / ih);
    const dw = iw * scale;
    const dh = ih * scale;
    const dx = x + (w - dw) / 2;
    const dy = y + (h - dh) / 2;

    ctx.save();
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    const mip = createProgressiveResizedCanvas(img, Math.round(dw), Math.round(dh));
    if (mip) {
        ctx.drawImage(mip, dx, dy, dw, dh);
        mip.width = 0;
        mip.height = 0;
    } else {
        ctx.drawImage(img, dx, dy, dw, dh);
    }
    ctx.restore();
}

function drawSharpContainImage(ctx, img, x, y, w, h) {
    const iw = img.naturalWidth || img.width || w;
    const ih = img.naturalHeight || img.height || h;
    const scale = Math.min(w / iw, h / ih);
    const dw = iw * scale;
    const dh = ih * scale;
    const dx = x + (w - dw) / 2;
    const dy = y + (h - dh) / 2;

    ctx.save();
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    const mip = createProgressiveResizedCanvas(img, Math.max(1, Math.round(dw)), Math.max(1, Math.round(dh)));
    if (mip) {
        ctx.drawImage(mip, dx, dy, dw, dh);
        mip.width = 0;
        mip.height = 0;
    } else {
        ctx.drawImage(img, dx, dy, dw, dh);
    }
    ctx.restore();
}

function drawCloud(ctx, cx, cy, scale = 1, alpha = 0.88) {
    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(scale, scale);
    ctx.fillStyle = `rgba(255, 255, 255, ${alpha})`;
    ctx.beginPath();
    ctx.arc(0, 0, 34, 0, Math.PI * 2);
    ctx.arc(36, -12, 42, 0, Math.PI * 2);
    ctx.arc(78, -2, 34, 0, Math.PI * 2);
    ctx.arc(104, 14, 24, 0, Math.PI * 2);
    ctx.arc(-28, 12, 24, 0, Math.PI * 2);
    ctx.fillRect(-30, 8, 136, 28);
    ctx.fill();
    ctx.restore();
}

function drawSun(ctx, cx, cy) {
    ctx.save();
    ctx.translate(cx, cy);

    const glow = ctx.createRadialGradient(0, 0, 20, 0, 0, 92);
    glow.addColorStop(0, "rgba(253, 224, 71, 0.55)");
    glow.addColorStop(1, "rgba(253, 224, 71, 0)");
    ctx.fillStyle = glow;
    ctx.beginPath();
    ctx.arc(0, 0, 92, 0, Math.PI * 2);
    ctx.fill();

    ctx.strokeStyle = "#F59E0B";
    ctx.lineWidth = 5;
    ctx.lineCap = "round";
    for (let i = 0; i < 12; i++) {
        const ang = (i * Math.PI * 2) / 12;
        ctx.beginPath();
        ctx.moveTo(Math.cos(ang) * 46, Math.sin(ang) * 46);
        ctx.lineTo(Math.cos(ang) * 60, Math.sin(ang) * 60);
        ctx.stroke();
    }

    ctx.fillStyle = "#FDE047";
    ctx.strokeStyle = "#EA580C";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.arc(0, 0, 38, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#7C2D12";
    ctx.beginPath();
    ctx.arc(-12, -5, 3.4, 0, Math.PI * 2);
    ctx.arc(12, -5, 3.4, 0, Math.PI * 2);
    ctx.fill();

    ctx.strokeStyle = "#7C2D12";
    ctx.lineWidth = 2.6;
    ctx.beginPath();
    ctx.arc(0, 4, 10, 0.15 * Math.PI, 0.85 * Math.PI);
    ctx.stroke();

    ctx.restore();
}

function drawPalmTreeRight(ctx) {
    ctx.save();
    ctx.strokeStyle = "#B45309";
    ctx.lineWidth = 20;
    ctx.lineCap = "round";
    ctx.beginPath();
    ctx.moveTo(1066, 445);
    ctx.quadraticCurveTo(1034, 345, 1028, 252);
    ctx.stroke();

    const leaves = [
        [-84, 20, -42, -16],
        [-94, -22, -50, -40],
        [-50, -64, -16, -46],
        [40, -45, 75, -18],
        [45, 8, 84, 30],
    ];
    ctx.translate(1026, 248);
    for (const [ex, ey, cx, cy] of leaves) {
        ctx.fillStyle = "#22C55E";
        ctx.strokeStyle = "#15803D";
        ctx.lineWidth = 2.4;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.quadraticCurveTo(cx, cy, ex, ey);
        ctx.quadraticCurveTo(cx * 0.7, cy + 25, 0, 7);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
    }
    ctx.restore();
}

function drawAirplane(ctx, x, y) {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(-0.18);

    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#3B82F6";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.ellipse(0, 0, 44, 14, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#60A5FA";
    ctx.beginPath();
    ctx.moveTo(-8, 4);
    ctx.lineTo(14, 4);
    ctx.lineTo(-10, 30);
    ctx.lineTo(-22, 30);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();

    ctx.beginPath();
    ctx.moveTo(30, -8);
    ctx.lineTo(46, -24);
    ctx.lineTo(40, -2);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#BAE6FD";
    for (const wx of [-20, -7, 6, 18]) {
        ctx.beginPath();
        ctx.arc(wx, -3, 3.2, 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.restore();
}

function drawKidCharacter(ctx, x, y, variant = "boy") {
    ctx.save();
    ctx.translate(x, y);

    const isBoy = variant === "boy";
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#475569";
    ctx.lineWidth = 3;
    roundRectPath(ctx, -26, 22, 52, 54, 15);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#EF4444";
    ctx.beginPath();
    ctx.moveTo(-10, 24);
    ctx.lineTo(10, 24);
    ctx.lineTo(0, 40);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = "#DC2626";
    roundRectPath(ctx, -26, 64, 52, 24, 8);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#FDE68A";
    ctx.beginPath();
    ctx.arc(isBoy ? -36 : 36, 12, 10, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#FDE68A";
    ctx.beginPath();
    ctx.arc(0, -14, 32, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#3F230E";
    if (isBoy) {
        ctx.beginPath();
        ctx.arc(0, -22, 32, Math.PI * 0.95, Math.PI * 2.05);
        ctx.lineTo(26, -26);
        ctx.quadraticCurveTo(0, -32, -26, -18);
        ctx.fill();
    } else {
        ctx.beginPath();
        ctx.arc(-32, -8, 12, 0, Math.PI * 2);
        ctx.arc(32, -8, 12, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(0, -22, 32, Math.PI * 0.92, Math.PI * 2.08);
        ctx.fill();
    }

    ctx.fillStyle = "rgba(244, 63, 94, 0.35)";
    ctx.beginPath();
    ctx.arc(-16, -6, 5.5, 0, Math.PI * 2);
    ctx.arc(16, -6, 5.5, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = "#1E293B";
    ctx.beginPath();
    ctx.arc(-11, -14, 3.6, 0, Math.PI * 2);
    ctx.arc(11, -14, 3.6, 0, Math.PI * 2);
    ctx.fill();

    ctx.strokeStyle = "#9A3412";
    ctx.lineWidth = 2.8;
    ctx.beginPath();
    ctx.arc(0, -8, 10, 0.15 * Math.PI, 0.85 * Math.PI);
    ctx.stroke();

    ctx.restore();
}

function drawWoodPlaque(ctx, x, y, w, h, radius = 20) {
    ctx.save();
    ctx.shadowColor = "rgba(120, 53, 15, 0.22)";
    ctx.shadowBlur = 14;
    ctx.shadowOffsetY = 6;

    const grad = ctx.createLinearGradient(x, y, x, y + h);
    grad.addColorStop(0, "#F7D9A6");
    grad.addColorStop(0.5, "#EEC284");
    grad.addColorStop(1, "#DFA663");

    ctx.fillStyle = grad;
    ctx.strokeStyle = "#8C4F1E";
    ctx.lineWidth = 4;
    roundRectPath(ctx, x, y, w, h, radius);
    ctx.fill();
    ctx.shadowColor = "transparent";
    ctx.stroke();

    ctx.strokeStyle = "rgba(255, 248, 225, 0.55)";
    ctx.lineWidth = 2;
    roundRectPath(ctx, x + 5, y + 5, w - 10, h - 10, Math.max(8, radius - 4));
    ctx.stroke();

    ctx.fillStyle = "#78350F";
    for (const [rx, ry] of [
        [x + 18, y + 18],
        [x + w - 18, y + 18],
        [x + 18, y + h - 18],
        [x + w - 18, y + h - 18],
    ]) {
        ctx.beginPath();
        ctx.arc(rx, ry, 4, 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.restore();
}

function drawNutritionIcon(ctx, type, cx, cy) {
    ctx.save();
    ctx.translate(cx, cy);
    if (type === "energi") {
        ctx.fillStyle = "#F97316";
        ctx.beginPath();
        ctx.moveTo(0, -13);
        ctx.quadraticCurveTo(11, -3, 9, 6);
        ctx.arc(0, 5, 9, 0, Math.PI);
        ctx.quadraticCurveTo(-11, -2, 0, -13);
        ctx.fill();
        ctx.fillStyle = "#FDE047";
        ctx.beginPath();
        ctx.arc(0, 6, 4.5, 0, Math.PI * 2);
        ctx.fill();
    } else if (type === "lemak") {
        ctx.fillStyle = "#0EA5E9";
        ctx.beginPath();
        ctx.moveTo(0, -13);
        ctx.quadraticCurveTo(11, 2, 8, 8);
        ctx.arc(0, 6, 8.2, 0, Math.PI);
        ctx.quadraticCurveTo(-11, 2, 0, -13);
        ctx.fill();
        ctx.fillStyle = "rgba(255,255,255,0.55)";
        ctx.beginPath();
        ctx.arc(-2.5, 4, 2.2, 0, Math.PI * 2);
        ctx.fill();
    } else if (type === "karbohidrat") {
        ctx.strokeStyle = "#D97706";
        ctx.fillStyle = "#F59E0B";
        ctx.lineWidth = 2.4;
        ctx.beginPath();
        ctx.moveTo(-7, 11);
        ctx.lineTo(7, -10);
        ctx.stroke();
        for (const [bx, by] of [
            [-3, 4],
            [1, -1],
            [5, -6],
            [-6, 0],
            [-2, -5],
        ]) {
            ctx.beginPath();
            ctx.ellipse(bx, by, 4, 2.3, -0.6, 0, Math.PI * 2);
            ctx.fill();
        }
    } else if (type === "protein") {
        ctx.fillStyle = "#FB923C";
        ctx.strokeStyle = "#C2410C";
        ctx.lineWidth = 1.8;
        ctx.beginPath();
        ctx.arc(-4, 4, 8, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.beginPath();
        ctx.ellipse(5, -2, 7, 5, -0.5, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
    } else {
        ctx.fillStyle = "#22C55E";
        ctx.strokeStyle = "#15803D";
        ctx.lineWidth = 1.8;
        ctx.beginPath();
        ctx.moveTo(-9, 9);
        ctx.quadraticCurveTo(-9, -9, 10, -10);
        ctx.quadraticCurveTo(10, 9, -9, 9);
        ctx.fill();
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(-8, 8);
        ctx.lineTo(5, -5);
        ctx.stroke();
    }
    ctx.restore();
}

function drawPortionCard(ctx, cfg) {
    const {
        x,
        y,
        w,
        h,
        title,
        subtitle,
        bgColor,
        borderColor,
        accentColor,
        accentDark,
        photoImg,
        emptyHint,
        akg,
        nutritionFields = DEFAULT_NUTRITION_FIELDS,
        showEmptyPrompt = true,
    } = cfg;

    ctx.save();
    ctx.shadowColor = "rgba(15, 23, 42, 0.08)";
    ctx.shadowBlur = 18;
    ctx.shadowOffsetY = 8;

    ctx.fillStyle = bgColor;
    ctx.strokeStyle = borderColor;
    ctx.lineWidth = 4;
    roundRectPath(ctx, x, y, w, h, 28);
    ctx.fill();
    ctx.shadowColor = "transparent";
    ctx.stroke();

    ctx.strokeStyle = "rgba(255,255,255,0.85)";
    ctx.lineWidth = 2;
    roundRectPath(ctx, x + 7, y + 7, w - 14, h - 14, 22);
    ctx.stroke();

    // Floating Ribbon Title
    const ribW = 280;
    const ribH = 48;
    const ribX = x + (w - ribW) / 2;
    const ribY = y - 24;
    const ribGrad = ctx.createLinearGradient(ribX, ribY, ribX, ribY + ribH);
    ribGrad.addColorStop(0, accentColor);
    ribGrad.addColorStop(1, accentDark);

    ctx.save();
    ctx.shadowColor = "rgba(15, 23, 42, 0.16)";
    ctx.shadowBlur = 10;
    ctx.shadowOffsetY = 4;
    ctx.fillStyle = ribGrad;
    ctx.strokeStyle = "#FFFFFF";
    ctx.lineWidth = 3.5;
    roundRectPath(ctx, ribX, ribY, ribW, ribH, 24);
    ctx.fill();
    ctx.shadowColor = "transparent";
    ctx.stroke();
    ctx.restore();

    ctx.fillStyle = "#FEF08A";
    ctx.font = "700 24px 'Fredoka', 'Poppins', sans-serif";
    ctx.textBaseline = "middle";
    ctx.textAlign = "center";
    ctx.fillText(`★  ${title}`, ribX + ribW / 2 - 4, ribY + ribH / 2 + 1);

    // 4:3 Landscape Photo Frame
    const photoPad = 20;
    const photoW = w - photoPad * 2;
    const photoH = Math.round((photoW * 3) / 4);
    const photoX = x + photoPad;
    const photoY = y + 36;
    const isTransparentPhoto = photoImg ? imageHasTransparency(photoImg) : false;

    if (isTransparentPhoto) {
        ctx.save();
        ctx.shadowColor = "rgba(15, 23, 42, 0.28)";
        ctx.shadowBlur = 18;
        ctx.shadowOffsetY = 7;
        drawCoverImage(ctx, photoImg, photoX, photoY, photoW, photoH);
        ctx.restore();
    } else {
        ctx.save();
        ctx.shadowColor = "rgba(15, 23, 42, 0.10)";
        ctx.shadowBlur = 10;
        ctx.shadowOffsetY = 4;
        ctx.fillStyle = "#FFFFFF";
        roundRectPath(ctx, photoX - 5, photoY - 5, photoW + 10, photoH + 10, 20);
        ctx.fill();
        ctx.restore();

        ctx.save();
        roundRectPath(ctx, photoX, photoY, photoW, photoH, 16);
        ctx.clip();

        if (photoImg) {
            drawCoverImage(ctx, photoImg, photoX, photoY, photoW, photoH);
        } else {
            ctx.fillStyle = "#F8FAFC";
            ctx.fillRect(photoX, photoY, photoW, photoH);
            if (showEmptyPrompt) {
                ctx.strokeStyle = borderColor;
                ctx.lineWidth = 3;
                ctx.setLineDash([10, 8]);
                roundRectPath(ctx, photoX + 12, photoY + 12, photoW - 24, photoH - 24, 14);
                ctx.stroke();
                ctx.setLineDash([]);

                ctx.fillStyle = "#64748B";
                ctx.font = "700 20px 'Poppins', sans-serif";
                ctx.textAlign = "center";
                ctx.fillText(emptyHint || "Belum Ada Foto Menu", photoX + photoW / 2, photoY + photoH / 2 - 12);
                ctx.font = "600 15px 'Poppins', sans-serif";
                ctx.fillStyle = "#94A3B8";
                ctx.fillText("Format Landscape 4:3 (Kamera / Galeri + Crop)", photoX + photoW / 2, photoY + photoH / 2 + 16);
            }
        }
        ctx.restore();

        ctx.strokeStyle = "rgba(203, 213, 225, 0.9)";
        ctx.lineWidth = 2;
        roundRectPath(ctx, photoX, photoY, photoW, photoH, 16);
        ctx.stroke();
    }

    // Subtitle Pill
    const subY = photoY + photoH + 14;
    const subH = 36;
    ctx.fillStyle = accentColor;
    roundRectPath(ctx, photoX + 14, subY, photoW - 28, subH, 18);
    ctx.fill();

    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 19px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(subtitle, x + w / 2, subY + subH / 2 + 1);

    // Dynamic Nutrition Rows Table
    const tableY = subY + subH + 10;
    const rows = (Array.isArray(nutritionFields) && nutritionFields.length > 0
        ? nutritionFields
        : DEFAULT_NUTRITION_FIELDS
    ).map((nf) => ({
        key: nf.key,
        label: nf.label,
        val: `${formatNumberIndo(akg?.[nf.key])} ${nf.unit}`,
    }));
    const rowH = 42;
    const tableH = rowH * rows.length;

    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = borderColor;
    ctx.lineWidth = 2.5;
    roundRectPath(ctx, photoX, tableY, photoW, tableH, 16);
    ctx.fill();
    ctx.stroke();
    ctx.restore();

    rows.forEach((row, idx) => {
        const ry = tableY + idx * rowH;
        if (idx > 0) {
            ctx.strokeStyle = "#E2E8F0";
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(photoX + 12, ry);
            ctx.lineTo(photoX + photoW - 12, ry);
            ctx.stroke();
        }
        const splitX = photoX + photoW * 0.56;
        ctx.strokeStyle = "#F1F5F9";
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(splitX, ry + 7);
        ctx.lineTo(splitX, ry + rowH - 7);
        ctx.stroke();

        drawNutritionIcon(ctx, row.key, photoX + 28, ry + rowH / 2);

        ctx.textBaseline = "middle";
        ctx.textAlign = "left";
        ctx.fillStyle = "#1E293B";
        ctx.font = "700 19px 'Poppins', sans-serif";
        ctx.fillText(row.label, photoX + 50, ry + rowH / 2 + 1);

        ctx.textAlign = "center";
        ctx.fillStyle = "#0F172A";
        ctx.font = "800 20px 'Poppins', sans-serif";
        ctx.fillText(row.val, splitX + (photoX + photoW - splitX) / 2, ry + rowH / 2 + 1);
    });

    ctx.restore();
}

function drawCalendarMiniIcon(ctx, x, y, size = 24, color = "#0F172A") {
    ctx.save();
    ctx.translate(x, y);
    ctx.strokeStyle = color;
    ctx.fillStyle = color;
    ctx.lineWidth = Math.max(1.8, size * 0.09);
    const s = size;
    roundRectPath(ctx, 1, 3, s - 2, s - 4, Math.max(3, s * 0.16));
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(2, s * 0.36);
    ctx.lineTo(s - 2, s * 0.36);
    ctx.moveTo(s * 0.3, 0);
    ctx.lineTo(s * 0.3, s * 0.22);
    ctx.moveTo(s * 0.7, 0);
    ctx.lineTo(s * 0.7, s * 0.22);
    ctx.stroke();
    ctx.restore();
}

function drawUsersMiniIcon(ctx, x, y, size = 24, color = "#0F172A") {
    ctx.save();
    ctx.translate(x, y);
    ctx.fillStyle = color;
    const c = size / 24;
    ctx.beginPath();
    ctx.arc(9.5 * c, 8 * c, 3.6 * c, 0, Math.PI * 2);
    ctx.arc(16.5 * c, 9 * c, 2.8 * c, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(9.5 * c, 19 * c, 6 * c, Math.PI, 0);
    ctx.arc(16.5 * c, 19 * c, 4.5 * c, Math.PI, 0);
    ctx.fill();
    ctx.restore();
}

function drawUtensilsMiniIcon(ctx, x, y, size = 24, color = "#0F172A") {
    ctx.save();
    ctx.translate(x, y);
    ctx.strokeStyle = color;
    ctx.fillStyle = color;
    ctx.lineWidth = Math.max(2, size * 0.09);
    ctx.lineCap = "round";
    const c = size / 24;
    // Garpu kiri
    ctx.beginPath();
    ctx.moveTo(7 * c, 3 * c);
    ctx.lineTo(7 * c, 9 * c);
    ctx.moveTo(5 * c, 3 * c);
    ctx.lineTo(5 * c, 8 * c);
    ctx.quadraticCurveTo(7 * c, 11 * c, 9 * c, 8 * c);
    ctx.lineTo(9 * c, 3 * c);
    ctx.moveTo(7 * c, 10 * c);
    ctx.lineTo(7 * c, 21 * c);
    ctx.stroke();
    // Sendok kanan
    ctx.beginPath();
    ctx.ellipse(16.5 * c, 7 * c, 3 * c, 4.2 * c, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.moveTo(16.5 * c, 11 * c);
    ctx.lineTo(16.5 * c, 21 * c);
    ctx.stroke();
    ctx.restore();
}

function drawCircleLogos(ctx, imgs, logoY = 20, badgeSize = 80, gap = 16) {
    const headerLogos = [
        imgs?.logoLeftImg,
        imgs?.logoRightImg,
        imgs?.logoExtraImg,
    ].filter(Boolean);
    if (headerLogos.length === 0) return;
    const totalW = headerLogos.length * badgeSize + (headerLogos.length - 1) * gap;
    const startX = (POSTER_WIDTH - totalW) / 2;

    headerLogos.forEach((img, idx) => {
        const bx = startX + idx * (badgeSize + gap);
        ctx.save();
        ctx.shadowColor = "rgba(15, 23, 42, 0.14)";
        ctx.shadowBlur = 10;
        ctx.shadowOffsetY = 3;
        ctx.fillStyle = "#FFFFFF";
        ctx.beginPath();
        ctx.arc(bx + badgeSize / 2, logoY + badgeSize / 2, badgeSize / 2, 0, Math.PI * 2);
        ctx.fill();
        ctx.shadowColor = "transparent";
        ctx.strokeStyle = "rgba(255,255,255,0.95)";
        ctx.lineWidth = 3;
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(bx + badgeSize / 2, logoY + badgeSize / 2, badgeSize / 2 - 4, 0, Math.PI * 2);
        ctx.clip();
        drawSharpContainImage(ctx, img, bx + 5, logoY + 5, badgeSize - 10, badgeSize - 10);
        ctx.restore();
    });
}

function drawPhotoBox(ctx, photoImg, x, y, w, h, opts = {}) {
    const {
        radius = 18,
        framePad = 5,
        frameColor = "#FFFFFF",
        emptyHint = "Foto Menu",
        showEmptyPrompt = true,
    } = opts;

    const isTransparentPhoto = photoImg ? imageHasTransparency(photoImg) : false;

    if (isTransparentPhoto) {
        ctx.save();
        ctx.shadowColor = "rgba(15, 23, 42, 0.28)";
        ctx.shadowBlur = 18;
        ctx.shadowOffsetY = 7;
        drawCoverImage(ctx, photoImg, x, y, w, h);
        ctx.restore();
        return;
    }

    if (framePad > 0) {
        ctx.save();
        ctx.shadowColor = "rgba(15, 23, 42, 0.10)";
        ctx.shadowBlur = 10;
        ctx.shadowOffsetY = 4;
        ctx.fillStyle = frameColor;
        roundRectPath(
            ctx,
            x - framePad,
            y - framePad,
            w + framePad * 2,
            h + framePad * 2,
            radius + 4,
        );
        ctx.fill();
        ctx.restore();
    }

    ctx.save();
    roundRectPath(ctx, x, y, w, h, radius);
    ctx.clip();

    if (photoImg) {
        drawCoverImage(ctx, photoImg, x, y, w, h);
    } else {
        ctx.fillStyle = "#F8FAFC";
        ctx.fillRect(x, y, w, h);
        if (showEmptyPrompt) {
            ctx.strokeStyle = "#CBD5E1";
            ctx.lineWidth = 2.5;
            ctx.setLineDash([8, 7]);
            roundRectPath(ctx, x + 12, y + 12, w - 24, h - 24, Math.max(8, radius - 4));
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.fillStyle = "#64748B";
            ctx.textAlign = "center";
            ctx.textBaseline = "middle";
            ctx.font = "800 18px 'Poppins', sans-serif";
            ctx.fillText(emptyHint, x + w / 2, y + h / 2 - 10);
            ctx.font = "600 14px 'Poppins', sans-serif";
            ctx.fillStyle = "#94A3B8";
            ctx.fillText("Unggah / Ambil Foto 4:3", x + w / 2, y + h / 2 + 16);
        }
    }
    ctx.restore();
}

let posterFontsPromise = null;

/**
 * Memastikan seluruh webfont lokal (Poppins, Fredoka, Playfair Display) benar-benar
 * selesai diunduh dan dimuat ke FontFaceSet browser sebelum Canvas 2D menggambar,
 * sehingga hasil desain konsisten 100% di seluruh perangkat (Desktop, Android, iOS, macOS).
 */
export async function ensurePosterFontsLoaded() {
    if (typeof document === "undefined" || !document.fonts?.load) {
        return;
    }
    if (!posterFontsPromise) {
        const descriptors = [
            '400 20px "Poppins"',
            '600 20px "Poppins"',
            '700 20px "Poppins"',
            '800 20px "Poppins"',
            '900 20px "Poppins"',
            'italic 700 20px "Poppins"',
            'italic 800 20px "Poppins"',
            'italic 900 20px "Poppins"',
            '600 24px "Fredoka"',
            '700 24px "Fredoka"',
            '700 24px "Playfair Display"',
            '800 24px "Playfair Display"',
            '900 24px "Playfair Display"',
        ];
        posterFontsPromise = Promise.allSettled(
            descriptors.map((desc) => document.fonts.load(desc)),
        ).then(() => document.fonts.ready);
    }
    await posterFontsPromise;
}

export async function loadHtmlImage(src) {
    if (!src) return null;
    return new Promise((resolve) => {
        const img = new Image();
        if (!src.startsWith("data:") && !src.startsWith("blob:")) {
            img.crossOrigin = "anonymous";
        }
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

/**
 * Gambar keseluruhan poster 1080 x 1350 px (4:5 Portrait) ke canvas target dengan seluruh variabel dinamis.
 */
export function drawMenuPosterToCanvas(canvas, payload, loadedImages = {}, options = {}) {
    if (!canvas) return;
    canvas.width = POSTER_WIDTH;
    canvas.height = POSTER_HEIGHT;
    const ctx = canvas.getContext("2d");
    if (!ctx) return;

    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";

    const { showEmptyPrompt = true } = options;
    const cfg = {
        ...DEFAULT_POSTER_TEXTS,
        ...(payload || {}),
        showEmptyPrompt,
    };

    if (!ctx.roundRect) {
        ctx.roundRect = function (rx, ry, rw, rh, rr) {
            roundRectPath(this, rx, ry, rw, rh, Array.isArray(rr) ? rr[0] : (rr || 0));
        };
    }

    const templateId = cfg.templateId || cfg.template_id || "template_1";
    if (templateId !== "template_1") {
        const rendered = renderExtraPosterTemplate(
            ctx,
            templateId,
            cfg,
            loadedImages,
            {
                roundRectPath,
                formatNumberIndo,
                formatIntegerIndo,
                wrapLines,
                drawCoverImage,
                drawSharpContainImage,
                drawNutritionIcon,
                drawKidCharacter,
                drawWoodPlaque,
                drawCalendarMiniIcon,
                drawUsersMiniIcon,
                drawUtensilsMiniIcon,
                drawCircleLogos,
                drawPhotoBox,
            },
        );
        if (rendered) {
            return;
        }
    }

    const {
        posterTitle = DEFAULT_POSTER_TEXTS.posterTitle,
        namaSppg = "",
        namaYayasan = "",
        tanggalLabel = "-",
        datePrefix = DEFAULT_POSTER_TEXTS.datePrefix,
        menuSectionLabel = DEFAULT_POSTER_TEXTS.menuSectionLabel,
        menuText = "-",
        pmSectionLabel = DEFAULT_POSTER_TEXTS.pmSectionLabel,
        pmUnitLabel = DEFAULT_POSTER_TEXTS.pmUnitLabel,
        totalPenerima = 0,
        pbTitle = DEFAULT_POSTER_TEXTS.pbTitle,
        pbSubtitle = DEFAULT_POSTER_TEXTS.pbSubtitle,
        pkTitle = DEFAULT_POSTER_TEXTS.pkTitle,
        pkSubtitle = DEFAULT_POSTER_TEXTS.pkSubtitle,
        leftTags = DEFAULT_POSTER_TEXTS.leftTags,
        rightSignLines = DEFAULT_POSTER_TEXTS.rightSignLines,
        nutritionFields = DEFAULT_NUTRITION_FIELDS,
        cardThemes = DEFAULT_CARD_THEMES,
        akgPB = {},
        akgPK = {},
    } = cfg;

    const {
        logoLeftImg = null,
        logoRightImg = null,
        logoExtraImg = null,
        photoPBImg = null,
        photoPKImg = null,
    } = loadedImages || {};

    // 1. Latar Belakang Langit & Padang Rumput
    const skyGrad = ctx.createLinearGradient(0, 0, 0, POSTER_HEIGHT);
    skyGrad.addColorStop(0, "#7BD1FA");
    skyGrad.addColorStop(0.24, "#BCE9FD");
    skyGrad.addColorStop(0.55, "#F2FAFF");
    skyGrad.addColorStop(0.84, "#FEFCE8");
    skyGrad.addColorStop(1, "#DCFCE7");
    ctx.fillStyle = skyGrad;
    ctx.fillRect(0, 0, POSTER_WIDTH, POSTER_HEIGHT);

    ctx.save();
    ctx.fillStyle = "#86EFAC";
    ctx.beginPath();
    ctx.moveTo(0, 1180);
    ctx.quadraticCurveTo(310, 1122, 610, 1164);
    ctx.quadraticCurveTo(880, 1202, 1080, 1142);
    ctx.lineTo(1080, 1350);
    ctx.lineTo(0, 1350);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = "#4ADE80";
    ctx.beginPath();
    ctx.moveTo(0, 1236);
    ctx.quadraticCurveTo(320, 1202, 680, 1244);
    ctx.quadraticCurveTo(910, 1270, 1080, 1218);
    ctx.lineTo(1080, 1350);
    ctx.lineTo(0, 1350);
    ctx.closePath();
    ctx.fill();
    ctx.restore();

    drawCloud(ctx, 195, 200, 0.8, 0.72);
    drawCloud(ctx, 790, 156, 0.85, 0.78);
    drawCloud(ctx, 915, 298, 0.75, 0.65);
    drawSun(ctx, 84, 232);
    drawAirplane(ctx, 922, 82);
    drawPalmTreeRight(ctx);

    // 2. Logo Tengah Atas (Tajam dengan Mipmap + Jarak Bawah Lega ke Judul)
    const headerLogos = [logoLeftImg, logoRightImg, logoExtraImg].filter(Boolean);
    if (headerLogos.length > 0) {
        const badgeSize = 86;
        const gap = 16;
        const totalW = headerLogos.length * badgeSize + (headerLogos.length - 1) * gap;
        const startX = (POSTER_WIDTH - totalW) / 2;
        const logoY = 20;

        headerLogos.forEach((img, idx) => {
            const bx = startX + idx * (badgeSize + gap);
            ctx.save();
            ctx.shadowColor = "rgba(15, 23, 42, 0.14)";
            ctx.shadowBlur = 10;
            ctx.shadowOffsetY = 3;
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(bx + badgeSize / 2, logoY + badgeSize / 2, badgeSize / 2, 0, Math.PI * 2);
            ctx.fill();
            ctx.shadowColor = "transparent";
            ctx.strokeStyle = "rgba(255,255,255,0.95)";
            ctx.lineWidth = 3;
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(bx + badgeSize / 2, logoY + badgeSize / 2, badgeSize / 2 - 4, 0, Math.PI * 2);
            ctx.clip();
            drawSharpContainImage(ctx, img, bx + 5, logoY + 5, badgeSize - 10, badgeSize - 10);
            ctx.restore();
        });
    }

    // 3. Judul Poster Dinamis
    const titleY = 166;
    ctx.save();
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.font = "700 54px 'Fredoka', 'Poppins', sans-serif";
    ctx.shadowColor = "rgba(92, 52, 20, 0.35)";
    ctx.shadowBlur = 8;
    ctx.shadowOffsetY = 4;
    ctx.lineJoin = "round";
    ctx.lineWidth = 11;
    ctx.strokeStyle = "#4A2511";
    ctx.strokeText(posterTitle, POSTER_WIDTH / 2, titleY);
    ctx.shadowColor = "transparent";
    const titleGrad = ctx.createLinearGradient(0, titleY - 25, 0, titleY + 24);
    titleGrad.addColorStop(0, "#FEF08A");
    titleGrad.addColorStop(0.55, "#FACC15");
    titleGrad.addColorStop(1, "#F59E0B");
    ctx.fillStyle = titleGrad;
    ctx.fillText(posterTitle, POSTER_WIDTH / 2, titleY);
    ctx.restore();

    // 4. Nama SPPG Dinamis (1 baris tepat di bawah judul)
    const rawSppg = String(namaSppg || "").trim();
    if (rawSppg) {
        ctx.save();
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        let sppgFontSize = 28;
        ctx.font = `900 ${sppgFontSize}px 'Poppins', sans-serif`;
        while (sppgFontSize > 16 && ctx.measureText(rawSppg).width > 880) {
            sppgFontSize -= 1;
            ctx.font = `900 ${sppgFontSize}px 'Poppins', sans-serif`;
        }
        const sppgLine = wrapLines(ctx, rawSppg, 900, 1)[0];
        ctx.lineJoin = "round";
        ctx.lineWidth = 6;
        ctx.strokeStyle = "rgba(255, 255, 255, 0.94)";
        ctx.strokeText(sppgLine, POSTER_WIDTH / 2, 216);
        ctx.fillStyle = "#1E3A8A";
        ctx.fillText(sppgLine, POSTER_WIDTH / 2, 216);
        ctx.restore();
    }

    // 5. Pill Nama Yayasan Dinamis
    if (String(namaYayasan || "").trim()) {
        ctx.save();
        ctx.font = "800 20px 'Poppins', sans-serif";
        const yText = String(namaYayasan).trim();
        const pillW = Math.min(680, Math.max(340, ctx.measureText(yText).width + 64));
        const pillX = (POSTER_WIDTH - pillW) / 2;
        const pillY = 246;
        ctx.fillStyle = "#FEF3C7";
        ctx.strokeStyle = "#D97706";
        ctx.lineWidth = 2.8;
        roundRectPath(ctx, pillX, pillY, pillW, 38, 19);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "#78350F";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        const yLines = wrapLines(ctx, yText, pillW - 32, 1);
        ctx.fillText(yLines[0], POSTER_WIDTH / 2, pillY + 20);
        ctx.restore();
    }

    // 6. Papan Menu: Label "Menu Hari Ini" di kiri, Pill Hari Tanggal sejajar rata kanan
    const menuSignX = 76;
    const menuSignY = 322;
    const menuSignW = POSTER_WIDTH - menuSignX * 2;
    const menuSignH = 116;
    drawWoodPlaque(ctx, menuSignX, menuSignY, menuSignW, menuSignH, 20);

    const headerBarY = menuSignY - 17;
    const headerBarH = 35;

    // Kiri: Tab "Menu Hari Ini"
    ctx.save();
    ctx.font = "900 19px 'Poppins', sans-serif";
    const menuTabText = String(menuSectionLabel || "Menu Hari Ini").trim();
    const menuTabW = Math.max(175, ctx.measureText(menuTabText).width + 42);
    const menuTabX = menuSignX + 22;
    ctx.fillStyle = "#D97706";
    ctx.strokeStyle = "#FEF3C7";
    ctx.lineWidth = 2.5;
    roundRectPath(ctx, menuTabX, headerBarY, menuTabW, headerBarH, 17);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#FFFFFF";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(menuTabText, menuTabX + menuTabW / 2, headerBarY + headerBarH / 2 + 1);
    ctx.restore();

    // Kanan (sejajar): Pill Hari & Tanggal Dinamis
    ctx.save();
    ctx.font = "800 19px 'Poppins', sans-serif";
    const prefixStr = String(datePrefix || "").trim();
    const tglStr = prefixStr ? `${prefixStr} ${tanggalLabel || "-"}` : (tanggalLabel || "-");
    const tglPillW = Math.min(440, Math.max(240, ctx.measureText(tglStr).width + 72));
    const tglPillX = menuSignX + menuSignW - tglPillW - 22;

    ctx.shadowColor = "rgba(15, 23, 42, 0.12)";
    ctx.shadowBlur = 8;
    ctx.shadowOffsetY = 2;
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#CBD5E1";
    ctx.lineWidth = 2.5;
    roundRectPath(ctx, tglPillX, headerBarY, tglPillW, headerBarH, 17);
    ctx.fill();
    ctx.shadowColor = "transparent";
    ctx.stroke();

    const calX = tglPillX + 16;
    const calY = headerBarY + 7.5;
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#3B82F6";
    ctx.lineWidth = 2;
    roundRectPath(ctx, calX, calY, 20, 20, 5);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#EF4444";
    roundRectPath(ctx, calX, calY, 20, 6.5, 4);
    ctx.fill();

    ctx.fillStyle = "#1E293B";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(tglStr, tglPillX + 40 + (tglPillW - 52) / 2, headerBarY + headerBarH / 2 + 1);
    ctx.restore();

    // Isi Teks Daftar Menu di dalam papan kayu
    ctx.save();
    ctx.fillStyle = "#3F230E";
    ctx.font = "800 23px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    const menuLines = wrapLines(ctx, menuText || "-", menuSignW - 56, 3);
    const lineHeight = 29;
    const textCenterY = menuSignY + 68;
    const firstLineY = textCenterY - ((menuLines.length - 1) * lineHeight) / 2;
    menuLines.forEach((line, idx) => {
        ctx.fillText(line, POSTER_WIDTH / 2, firstLineY + idx * lineHeight);
    });
    ctx.restore();

    // 8. Kartu Porsi Besar & Porsi Kecil Dinamis (4:5 Canvas -> 482 x 656)
    const cardY = 478;
    const cardH = 656;
    const cardW = 482;
    const pbTheme = cardThemes?.pb || DEFAULT_CARD_THEMES.pb;
    const pkTheme = cardThemes?.pk || DEFAULT_CARD_THEMES.pk;

    drawPortionCard(ctx, {
        x: 44,
        y: cardY,
        w: cardW,
        h: cardH,
        title: pbTitle,
        subtitle: pbSubtitle,
        ...pbTheme,
        photoImg: photoPBImg,
        emptyHint: `Foto Menu ${pbTitle}`,
        akg: akgPB,
        nutritionFields,
        showEmptyPrompt,
    });

    drawPortionCard(ctx, {
        x: 554,
        y: cardY,
        w: cardW,
        h: cardH,
        title: pkTitle,
        subtitle: pkSubtitle,
        ...pkTheme,
        photoImg: photoPKImg,
        emptyHint: `Foto Menu ${pkTitle}`,
        akg: akgPK,
        nutritionFields,
        showEmptyPrompt,
    });

    // 9. Bagian Bawah: Anak Ceria + Motto + Papan Total Penerima Manfaat Dinamis
    ctx.fillStyle = "#9A5B25";
    ctx.fillRect(POSTER_WIDTH / 2 - 125, 1272, 22, 78);
    ctx.fillRect(POSTER_WIDTH / 2 + 103, 1272, 22, 78);

    ctx.save();
    ctx.translate(76, 1246);
    ctx.scale(0.86, 0.86);
    drawKidCharacter(ctx, 0, 0, "boy");
    ctx.restore();

    const safeLeftTags = (Array.isArray(leftTags) && leftTags.length > 0
        ? leftTags
        : DEFAULT_POSTER_TEXTS.leftTags
    ).slice(0, 3);
    safeLeftTags.forEach((tag, i) => {
        const tx = 130;
        const ty = 1188 + i * 44;
        drawWoodPlaque(ctx, tx, ty, 180, 36, 10);
        ctx.fillStyle = "#451A03";
        ctx.font = "800 15px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(String(tag || ""), tx + 90, ty + 19);
    });

    const pmX = 332;
    const pmY = 1172;
    const pmW = 416;
    const pmH = 126;
    drawWoodPlaque(ctx, pmX, pmY, pmW, pmH, 20);

    ctx.save();
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillStyle = "#5C3414";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText(pmSectionLabel, POSTER_WIDTH / 2, pmY + 38);

    ctx.fillStyle = "#3F230E";
    ctx.font = "900 42px 'Poppins', sans-serif";
    ctx.fillText(`${formatIntegerIndo(totalPenerima)} ${pmUnitLabel}`, POSTER_WIDTH / 2, pmY + 86);
    ctx.restore();

    ctx.save();
    ctx.translate(816, 1246);
    ctx.scale(0.86, 0.86);
    drawKidCharacter(ctx, 0, 0, "girl");
    ctx.restore();

    const rightSignX = 870;
    const rightSignY = 1178;
    const rightSignW = 176;
    const rightSignH = 128;
    ctx.fillStyle = "#9A5B25";
    ctx.fillRect(rightSignX + rightSignW / 2 - 9, rightSignY + rightSignH - 8, 18, 52);
    drawWoodPlaque(ctx, rightSignX, rightSignY, rightSignW, rightSignH, 16);
    ctx.save();
    ctx.fillStyle = "#451A03";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    const safeRightLines = (Array.isArray(rightSignLines) && rightSignLines.length > 0
        ? rightSignLines
        : DEFAULT_POSTER_TEXTS.rightSignLines
    ).slice(0, 4);
    const rightFontSize = safeRightLines.length <= 3 ? 23 : 19;
    const rightLineStep = safeRightLines.length <= 3 ? 31 : 25;
    const rightStartY =
        rightSignY + rightSignH / 2 - ((safeRightLines.length - 1) * rightLineStep) / 2;
    ctx.font = `900 ${rightFontSize}px 'Poppins', sans-serif`;
    safeRightLines.forEach((w, idx) => {
        ctx.fillText(String(w || ""), rightSignX + rightSignW / 2, rightStartY + idx * rightLineStep);
    });
    ctx.restore();
}

/**
 * Ekspor poster desain menu 1080 x 1350 px (4:5 Portrait) ke berkas .JPG berkualitas tinggi.
 */
export async function exportMenuPosterJpgBlob(payload, loadedImages = {}) {
    await ensurePosterFontsLoaded();
    const canvas = document.createElement("canvas");
    drawMenuPosterToCanvas(canvas, payload, loadedImages, { showEmptyPrompt: false });

    const blob = await new Promise((resolve) =>
        canvas.toBlob((b) => resolve(b), "image/jpeg", 0.94),
    );
    if (!blob) {
        throw new Error("Gagal menghasilkan berkas gambar JPG.");
    }
    return blob;
}
