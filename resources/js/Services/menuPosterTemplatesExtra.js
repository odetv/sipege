/**
 * Renderer Tambahan (Template 2 s/d Template 13) untuk Generator Desain Menu Harian (1080 x 1350 px / 4:5 Portrait).
 * Seluruh teks, jumlah PM, rincian penerima per jenjang, daftar kelompok, kandungan gizi, dan logo bersumber 100% dinamis.
 * Logo yang belum diisi dibiarkan kosong/clear tanpa placeholder palsu.
 */

const W = 1080;
const H = 1350;

function drawLines(ctx, lines, x, startY, lineH, align = "center") {
    ctx.textAlign = align;
    lines.forEach((ln, i) => ctx.fillText(ln, x, startY + i * lineH));
}

function resolveMenuItems(cfg) {
    if (Array.isArray(cfg.menuItems) && cfg.menuItems.length > 0) {
        return cfg.menuItems.map((s) => String(s || "").trim()).filter(Boolean);
    }
    const parts = String(cfg.menuText || "")
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean);
    return parts.length > 0 ? parts : [String(cfg.menuText || "-")];
}

function resolveAllGroups(cfg) {
    const raw = cfg.recipientSummary?.groupNames;
    if (Array.isArray(raw) && raw.length > 0) {
        return raw.map((s) => String(s || "").trim()).filter(Boolean);
    }
    return ["Belum ada data kelompok penerima"];
}

/**
 * Menggambar seluruh daftar nama penerima manfaat secara lengkap tanpa memotong
 * atau menyembunyikan kelompok dengan menyesuaikan jumlah kolom & ukuran font.
 */
function drawCompleteGroupList(ctx, groups, opts) {
    const {
        x,
        y,
        w,
        h,
        numbered = true,
        bullet = "• ",
        color = "#1E293B",
        fontWeight = 700,
        baseFontSize = 18,
        minFontSize = 9,
        maxCols = 4,
        colGap = 14,
    } = opts;

    const list = Array.isArray(groups) && groups.length > 0 ? groups : ["Belum ada data kelompok penerima"];
    const total = list.length;

    let chosenCols = 1;
    let chosenFont = baseFontSize;
    let chosenLineH = Math.round(baseFontSize * 1.35);
    let found = false;

    for (let fSize = baseFontSize; fSize >= minFontSize && !found; fSize--) {
        const lineH = Math.max(fSize + 3, Math.round(fSize * 1.28));
        const maxRowsInBox = Math.max(1, Math.floor(h / lineH));
        for (let cols = 1; cols <= maxCols; cols++) {
            const rowsNeeded = Math.ceil(total / cols);
            if (rowsNeeded <= maxRowsInBox) {
                chosenCols = cols;
                chosenFont = fSize;
                chosenLineH = lineH;
                found = true;
                break;
            }
        }
    }

    if (!found) {
        chosenCols = maxCols;
        chosenFont = minFontSize;
        chosenLineH = Math.max(minFontSize + 2, h / Math.ceil(total / chosenCols));
    }

    const rowsPerCol = Math.ceil(total / chosenCols);
    const colW = (w - (chosenCols - 1) * colGap) / chosenCols;

    ctx.save();
    ctx.fillStyle = color;
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.font = `${fontWeight} ${chosenFont}px 'Poppins', sans-serif`;

    list.forEach((gName, idx) => {
        const col = Math.floor(idx / rowsPerCol);
        const row = idx % rowsPerCol;
        const itemX = x + col * (colW + colGap);
        const itemY = y + row * chosenLineH + chosenLineH / 2;
        const prefix = numbered ? `${idx + 1}. ` : bullet;
        ctx.fillText(`${prefix}${gName}`, itemX, itemY, Math.max(40, colW - 4));
    });
    ctx.restore();
}

function drawStarburst(ctx, cx, cy, outerR, innerR, points, fill, stroke = null) {
    ctx.save();
    ctx.beginPath();
    for (let i = 0; i < points * 2; i++) {
        const r = i % 2 === 0 ? outerR : innerR;
        const ang = (i * Math.PI) / points - Math.PI / 2;
        const px = cx + Math.cos(ang) * r;
        const py = cy + Math.sin(ang) * r;
        if (i === 0) ctx.moveTo(px, py);
        else ctx.lineTo(px, py);
    }
    ctx.closePath();
    ctx.fillStyle = fill;
    ctx.fill();
    if (stroke) {
        ctx.strokeStyle = stroke;
        ctx.lineWidth = 3;
        ctx.stroke();
    }
    ctx.restore();
}

function drawCurvedArrow(ctx, x1, y1, cx, cy, x2, y2, color = "#FACC15", width = 4) {
    ctx.save();
    ctx.strokeStyle = color;
    ctx.lineWidth = width;
    ctx.lineCap = "round";
    ctx.beginPath();
    ctx.moveTo(x1, y1);
    ctx.quadraticCurveTo(cx, cy, x2, y2);
    ctx.stroke();

    const ang = Math.atan2(y2 - cy, x2 - cx);
    ctx.beginPath();
    ctx.moveTo(x2, y2);
    ctx.lineTo(x2 - 14 * Math.cos(ang - 0.55), y2 - 14 * Math.sin(ang - 0.55));
    ctx.moveTo(x2, y2);
    ctx.lineTo(x2 - 14 * Math.cos(ang + 0.55), y2 - 14 * Math.sin(ang + 0.55));
    ctx.stroke();
    ctx.restore();
}

function drawCheckeredStrip(ctx, y, h, size, colorA, colorB) {
    const cols = Math.ceil(W / size);
    const rows = Math.ceil(h / size);
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
            ctx.fillStyle = (r + c) % 2 === 0 ? colorA : colorB;
            ctx.fillRect(c * size, y + r * size, size, Math.min(size, h - r * size));
        }
    }
}

function drawDotGrid(ctx, x, y, cols, rows, gap, r, color) {
    ctx.save();
    ctx.fillStyle = color;
    for (let i = 0; i < rows; i++) {
        for (let j = 0; j < cols; j++) {
            ctx.beginPath();
            ctx.arc(x + j * gap, y + i * gap, r, 0, Math.PI * 2);
            ctx.fill();
        }
    }
    ctx.restore();
}

function drawCameraIcon(ctx, cx, cy, scale = 1, fill = "#FFFFFF", lensColor = "#1E3A8A") {
    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(scale, scale);
    ctx.fillStyle = fill;
    ctx.beginPath();
    ctx.roundRect(-14, -9, 28, 19, 4);
    ctx.fill();
    ctx.fillRect(-6, -13, 12, 5);
    ctx.fillStyle = lensColor;
    ctx.beginPath();
    ctx.arc(0, 1, 5.5, 0, Math.PI * 2);
    ctx.fill();
    ctx.restore();
}

function drawHeartIcon(ctx, cx, cy, scale = 1, fill = "#FFFFFF") {
    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(scale, scale);
    ctx.fillStyle = fill;
    ctx.beginPath();
    ctx.moveTo(0, 8);
    ctx.bezierCurveTo(-13, -1, -13, -11, -5, -11);
    ctx.bezierCurveTo(-1, -11, 0, -6, 0, -6);
    ctx.bezierCurveTo(0, -6, 1, -11, 5, -11);
    ctx.bezierCurveTo(13, -11, 13, -1, 0, 8);
    ctx.fill();
    ctx.restore();
}

function drawLeafVector(ctx, cx, cy, angle, scale = 1, color = "#22C55E", vein = "#15803D") {
    ctx.save();
    ctx.translate(cx, cy);
    ctx.rotate(angle);
    ctx.scale(scale, scale);
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.moveTo(0, 22);
    ctx.quadraticCurveTo(-18, 0, 0, -24);
    ctx.quadraticCurveTo(18, 0, 0, 22);
    ctx.fill();
    ctx.strokeStyle = vein;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(0, 20);
    ctx.lineTo(0, -18);
    ctx.stroke();
    ctx.restore();
}

function drawSchoolBuildingVector(ctx, x, y, w, h) {
    ctx.save();
    ctx.translate(x, y);
    // Sayap kiri & kanan
    ctx.fillStyle = "#FEF3C7";
    ctx.strokeStyle = "#1E293B";
    ctx.lineWidth = 3;
    ctx.fillRect(0, h * 0.42, w * 0.25, h * 0.58);
    ctx.strokeRect(0, h * 0.42, w * 0.25, h * 0.58);
    ctx.fillRect(w * 0.75, h * 0.42, w * 0.25, h * 0.58);
    ctx.strokeRect(w * 0.75, h * 0.42, w * 0.25, h * 0.58);

    // Atap sayap
    ctx.fillStyle = "#DC2626";
    ctx.fillRect(-6, h * 0.36, w * 0.28, h * 0.08);
    ctx.strokeRect(-6, h * 0.36, w * 0.28, h * 0.08);
    ctx.fillRect(w * 0.72 + 6, h * 0.36, w * 0.28, h * 0.08);
    ctx.strokeRect(w * 0.72 + 6, h * 0.36, w * 0.28, h * 0.08);

    // Badan utama
    ctx.fillStyle = "#FFFBEB";
    ctx.fillRect(w * 0.23, h * 0.30, w * 0.54, h * 0.70);
    ctx.strokeRect(w * 0.23, h * 0.30, w * 0.54, h * 0.70);

    // Atap segitiga utama
    ctx.fillStyle = "#DC2626";
    ctx.beginPath();
    ctx.moveTo(w * 0.18, h * 0.31);
    ctx.lineTo(w * 0.50, h * 0.05);
    ctx.lineTo(w * 0.82, h * 0.31);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();

    // Jam & Papan SCHOOL
    ctx.fillStyle = "#FFFFFF";
    ctx.beginPath();
    ctx.arc(w * 0.50, h * 0.20, 14, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#E2E8F0";
    ctx.fillRect(w * 0.37, h * 0.35, w * 0.26, 22);
    ctx.strokeRect(w * 0.37, h * 0.35, w * 0.26, 22);
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 13px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText("SCHOOL", w * 0.50, h * 0.35 + 11);

    // Jendela biru & pintu
    ctx.fillStyle = "#60A5FA";
    [
        [0.07, 0.52],
        [0.07, 0.72],
        [0.82, 0.52],
        [0.82, 0.72],
    ].forEach(([rx, ry]) => {
        ctx.fillRect(w * rx, h * ry, w * 0.11, h * 0.13);
        ctx.strokeRect(w * rx, h * ry, w * 0.11, h * 0.13);
    });
    ctx.fillStyle = "#92400E";
    ctx.fillRect(w * 0.43, h * 0.58, w * 0.14, h * 0.42);
    ctx.strokeRect(w * 0.43, h * 0.58, w * 0.14, h * 0.42);
    ctx.restore();
}

function drawDeliveryTruckVector(ctx, x, y, scale = 1) {
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(scale, scale);
    // Box muatan
    ctx.fillStyle = "#F8FAFC";
    ctx.strokeStyle = "#334155";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.roundRect(0, 18, 128, 72, 8);
    ctx.fill();
    ctx.stroke();
    // Garis aksen box
    ctx.fillStyle = "#16A34A";
    ctx.fillRect(8, 28, 112, 8);
    // Kabin
    ctx.fillStyle = "#E2E8F0";
    ctx.beginPath();
    ctx.moveTo(128, 30);
    ctx.lineTo(170, 30);
    ctx.lineTo(192, 56);
    ctx.lineTo(192, 90);
    ctx.lineTo(128, 90);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
    // Kaca
    ctx.fillStyle = "#93C5FD";
    ctx.beginPath();
    ctx.moveTo(136, 36);
    ctx.lineTo(166, 36);
    ctx.lineTo(182, 56);
    ctx.lineTo(136, 56);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
    // Roda
    [36, 158].forEach((wx) => {
        ctx.fillStyle = "#1E293B";
        ctx.beginPath();
        ctx.arc(wx, 92, 16, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = "#CBD5E1";
        ctx.beginPath();
        ctx.arc(wx, 92, 7, 0, Math.PI * 2);
        ctx.fill();
    });
    ctx.restore();
}

function drawProduceBanner(ctx, y) {
    ctx.save();
    // Garis lembut & ilustrasi buah-sayur sehat (mangkuk, brokoli, wortel, tomat, jeruk, bayam)
    ctx.fillStyle = "#EA580C"; // Wortel
    ctx.beginPath();
    ctx.moveTo(0, y + 66);
    ctx.lineTo(148, y + 88);
    ctx.lineTo(145, y + 98);
    ctx.lineTo(0, y + 104);
    ctx.closePath();
    ctx.fill();

    // Mangkuk hijau kiri
    ctx.fillStyle = "#65A30D";
    ctx.beginPath();
    ctx.arc(155, y + 26, 95, 0, Math.PI);
    ctx.fill();
    ctx.fillStyle = "#FEF9C3";
    ctx.beginPath();
    ctx.ellipse(155, y + 24, 92, 34, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = "#4D7C0F";
    ctx.lineWidth = 3;
    ctx.stroke();

    // Brokoli & tomat
    ctx.fillStyle = "#166534";
    [290, 316, 338].forEach((bx, idx) => {
        ctx.beginPath();
        ctx.arc(bx, y + 40 - (idx % 2) * 14, 24, 0, Math.PI * 2);
        ctx.fill();
    });
    ctx.fillStyle = "#DC2626";
    ctx.beginPath();
    ctx.arc(215, y + 78, 30, 0, Math.PI * 2);
    ctx.fill();

    // Piring hidangan utama tengah
    ctx.fillStyle = "#E2E8F0";
    ctx.beginPath();
    ctx.ellipse(515, y + 68, 130, 38, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = "#D97706";
    ctx.beginPath();
    ctx.ellipse(520, y + 54, 72, 24, -0.1, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = "#FEF08A";
    ctx.fillRect(398, y + 54, 76, 36);

    // Jeruk kanan & daun bayam
    ctx.fillStyle = "#F97316";
    ctx.beginPath();
    ctx.arc(800, y + 52, 42, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(858, y + 78, 34, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = "#FDE047";
    ctx.beginPath();
    ctx.arc(858, y + 78, 25, 0, Math.PI * 2);
    ctx.fill();

    drawLeafVector(ctx, 975, y + 50, 0.35, 2.1, "#16A34A", "#14532D");
    drawLeafVector(ctx, 1025, y + 70, 0.55, 1.9, "#22C55E", "#15803D");
    ctx.restore();
}

function getTierCounts(cfg) {
    const rs = cfg.recipientSummary || {};
    return {
        tkPaud: Number(rs.tkPaud || 0),
        sdMi: Number(rs.sdMi || 0),
        smpMts: Number(rs.smpMts || 0),
        smaMa: Number(rs.smaMa || 0),
        posyandu3B: Number(rs.posyandu3B || 0),
    };
}

/**
 * TEMPLATE 2: Biru Royal & Emas
 */
function drawTemplate2(ctx, cfg, imgs, h) {
    const g = ctx.createLinearGradient(0, 0, 0, H);
    g.addColorStop(0, "#1748A3");
    g.addColorStop(0.55, "#113D8D");
    g.addColorStop(1, "#0C2D6D");
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);

    // Aksen lingkaran halus di belakang
    ctx.fillStyle = "rgba(255,255,255,0.04)";
    ctx.beginPath();
    ctx.arc(880, 140, 260, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(160, 1180, 240, 0, Math.PI * 2);
    ctx.fill();

    // Header Kiri: Logo + Badan Gizi Nasional (sesuai aset logo yang tersedia)
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let lx = 38;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "rgba(255,255,255,0.94)";
            ctx.beginPath();
            ctx.arc(lx + 38, 66, 38, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(lx + 38, 66, 35, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, lx + 6, 34, 64, 64);
            ctx.restore();
            lx += 86;
        });
    }

    // Header Kanan: Nama SPPG, Yayasan, Ribbon Tanggal
    ctx.save();
    ctx.textAlign = "right";
    ctx.textBaseline = "middle";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), W - 38, 44);
    ctx.fillStyle = "#DBEAFE";
    ctx.font = "700 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), W - 38, 72);
    ctx.restore();

    // Pita miring tanggal biru terang
    ctx.save();
    ctx.fillStyle = "#1D6CE0";
    ctx.beginPath();
    ctx.moveTo(650, 92);
    ctx.lineTo(W - 36, 92);
    ctx.lineTo(W - 52, 130);
    ctx.lineTo(634, 130);
    ctx.closePath();
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 19px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(String(cfg.tanggalLabel || "-").toUpperCase(), 834, 111);
    ctx.restore();

    // Judul Besar Kuning
    ctx.save();
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.shadowColor = "rgba(0,0,0,0.35)";
    ctx.shadowBlur = 12;
    ctx.shadowOffsetY = 4;
    ctx.fillStyle = "#FACC15";
    ctx.font = "900 72px 'Poppins', sans-serif";
    ctx.fillText("Menu MBG Hari Ini", W / 2, 188);
    ctx.restore();

    // Panah melengkung dekoratif
    drawCurvedArrow(ctx, 84, 210, 32, 260, 82, 310, "#FACC15", 4);
    drawCurvedArrow(ctx, 996, 210, 1048, 260, 998, 310, "#FACC15", 4);

    // Dua Foto 4:3 (PK Kiri, PB Kanan sesuai layout 4e83204f)
    const pW = 450;
    const pH = Math.round((pW * 3) / 4); // 338
    const pkX = 68;
    const pbX = W - 68 - pW;
    const pY = 248;

    h.drawPhotoBox(ctx, imgs.photoPKImg, pkX, pY, pW, pH, {
        radius: 22,
        framePad: 6,
        frameColor: "#F8FAFC",
        emptyHint: `Foto ${cfg.pkTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });
    h.drawPhotoBox(ctx, imgs.photoPBImg, pbX, pY, pW, pH, {
        radius: 22,
        framePad: 6,
        frameColor: "#F8FAFC",
        emptyHint: `Foto ${cfg.pbTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });

    // Badge Starburst Porsi Kecil (kiri) & Porsi Besar (kanan)
    drawStarburst(ctx, 118, 616, 72, 54, 16, "#FACC15", "#FEF08A");
    ctx.save();
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(cfg.pkTitle, 118, 616);
    ctx.restore();

    drawStarburst(ctx, W - 118, 616, 72, 54, 16, "#FACC15", "#FEF08A");
    ctx.save();
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(cfg.pbTitle, W - 118, 616);
    ctx.restore();

    // Teks Menu Tengah
    ctx.save();
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillStyle = "#FACC15";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText("Menu:", W / 2, 622);
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 23px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, 640, 3);
    drawLines(ctx, mLines, W / 2, 654, 29, "center");
    ctx.restore();

    // Grid Kandungan Gizi 2 Baris x 5 Kolom (Row 1 PB Emas, Row 2 PK Navy-Emas)
    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 32px 'Poppins', sans-serif";
    ctx.fillText("Kandungan Gizi", W / 2, 742);
    ctx.restore();

    const cols = ["karbohidrat", "protein", "lemak", "serat", "energi"];
    const boxW = 166;
    const gap = 14;
    const startX = 116; // beri ruang badge PB/PK di kiri
    const pbY = 772;
    const pkY = 876;

    // Label Baris Kiri (PB & PK)
    [
        { y: pbY, tag: "PB", bg: "#FACC15", fg: "#0F172A" },
        { y: pkY, tag: "PK", bg: "#1E40AF", fg: "#FACC15" },
    ].forEach((b) => {
        ctx.save();
        ctx.fillStyle = b.bg;
        ctx.strokeStyle = "#FACC15";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, 46, b.y + 18, 54, 48, 12);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = b.fg;
        ctx.font = "900 20px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.tag, 73, b.y + 42);
        ctx.restore();
    });

    cols.forEach((key, idx) => {
        const field = (cfg.nutritionFields || []).find((f) => f.key === key) || {
            label: key,
            unit: "g",
        };
        const cx = startX + idx * (boxW + gap);

        // Baris PB (Kuning Penuh)
        ctx.save();
        ctx.fillStyle = "#FACC15";
        h.roundRectPath(ctx, cx, pbY, boxW, 88, 14);
        ctx.fill();
        ctx.fillStyle = "#1E293B";
        ctx.font = "700 17px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(field.label, cx + boxW / 2, pbY + 24);
        ctx.fillStyle = "#0F172A";
        ctx.font = "900 26px 'Poppins', sans-serif";
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPB?.[key])} ${field.unit}`, cx + boxW / 2, pbY + 60);
        ctx.restore();

        // Baris PK (Garis Emas)
        ctx.save();
        ctx.fillStyle = "rgba(15, 23, 42, 0.25)";
        ctx.strokeStyle = "#FACC15";
        ctx.lineWidth = 2.5;
        h.roundRectPath(ctx, cx, pkY, boxW, 88, 14);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#E2E8F0";
        ctx.font = "700 17px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(field.label, cx + boxW / 2, pkY + 24);
        ctx.fillStyle = "#FACC15";
        ctx.font = "900 26px 'Poppins', sans-serif";
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPK?.[key])} ${field.unit}`, cx + boxW / 2, pkY + 60);
        ctx.restore();
    });

    // Kartu Putih Penerima Manfaat Bawah
    const cardY = 1002;
    const cardH = 290;
    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    h.roundRectPath(ctx, 56, cardY, W - 112, cardH, 28);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Penerima Manfaat", W / 2, cardY + 34);

    const groups = resolveAllGroups(cfg);
    drawCompleteGroupList(ctx, groups, {
        x: 84,
        y: cardY + 58,
        w: 642,
        h: cardH - 72,
        numbered: true,
        color: "#1E293B",
        fontWeight: 700,
        baseFontSize: 18,
        minFontSize: 9,
        maxCols: 3,
    });

    // Starburst Total Penerima Manfaat
    drawStarburst(ctx, 848, cardY + 152, 102, 82, 16, "#FACC15", "#FEF08A");
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.font = "800 19px 'Poppins', sans-serif";
    ctx.fillText("Total Penerima", 848, cardY + 120);
    ctx.fillText("Manfaat", 848, cardY + 144);
    ctx.font = "900 42px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 848, cardY + 186);
    ctx.restore();
}

/**
 * TEMPLATE 3: Biru Modern Geometris
 */
function drawTemplate3(ctx, cfg, imgs, h) {
    const g = ctx.createLinearGradient(0, 0, W, H);
    g.addColorStop(0, "#2E54AA");
    g.addColorStop(0.5, "#23438E");
    g.addColorStop(1, "#1B3573");
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);

    // Garis geometris halus & dot matrix
    ctx.save();
    ctx.fillStyle = "rgba(255,255,255,0.05)";
    ctx.beginPath();
    ctx.moveTo(0, 420);
    ctx.lineTo(W, 200);
    ctx.lineTo(W, 740);
    ctx.lineTo(0, 960);
    ctx.closePath();
    ctx.fill();
    drawDotGrid(ctx, 44, 42, 6, 3, 14, 3, "rgba(255,255,255,0.45)");
    drawDotGrid(ctx, 886, 370, 6, 3, 14, 3, "rgba(255,255,255,0.45)");
    ctx.restore();

    // Logo kanan atas
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let rx = W - 44 - logos.length * 86 + 10;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(rx + 36, 62, 36, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(rx + 36, 62, 33, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, rx + 5, 31, 62, 62);
            ctx.restore();
            rx += 86;
        });
    }

    // Header kiri
    ctx.save();
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 80px 'Poppins', sans-serif";
    ctx.fillText("MENU MBG", 98, 146);
    ctx.fillStyle = "#E2E8F0";
    ctx.font = "800 22px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), 102, 212);
    ctx.font = "700 19px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), 102, 240);
    ctx.restore();

    // Pill tanggal kuning kiri
    ctx.save();
    ctx.fillStyle = "#FACC15";
    h.roundRectPath(ctx, 102, 272, 260, 44, 14);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 20px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(String(cfg.tanggalLabel || "-"), 232, 294);
    ctx.restore();

    // Card miring Total Porsi kuning
    ctx.save();
    ctx.translate(720, 335);
    ctx.rotate(-0.04);
    ctx.fillStyle = "#FACC15";
    h.roundRectPath(ctx, -145, -58, 290, 116, 20);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.font = "900 54px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 0, -10);
    ctx.font = "900 21px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.pmUnitLabel || "PORSI").toUpperCase(), 0, 34);
    ctx.restore();

    const drawStaggeredNutriCard = (x, y, w, hBox, title, akg) => {
        ctx.save();
        ctx.fillStyle = "rgba(18, 42, 99, 0.45)";
        ctx.strokeStyle = "rgba(147, 197, 253, 0.55)";
        ctx.lineWidth = 2.5;
        h.roundRectPath(ctx, x, y, w, hBox, 22);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "#16357C";
        h.roundRectPath(ctx, x, y, w, 62, 20);
        ctx.fill();
        ctx.fillStyle = "#FACC15";
        ctx.font = "900 28px 'Poppins', sans-serif";
        ctx.textAlign = "left";
        ctx.textBaseline = "middle";
        ctx.fillText(title, x + 28, y + 32);

        const order = ["karbohidrat", "serat", "protein", "lemak", "energi"];
        ctx.fillStyle = "#FFFFFF";
        order.forEach((k, idx) => {
            const f = (cfg.nutritionFields || []).find((it) => it.key === k) || { label: k, unit: "g" };
            const ry = y + 98 + idx * 48;
            ctx.font = "700 20px 'Poppins', sans-serif";
            ctx.fillText(f.label, x + 30, ry);
            ctx.fillText(":", x + 178, ry);
            ctx.font = "900 21px 'Poppins', sans-serif";
            ctx.fillText(`${h.formatNumberIndo(akg?.[k])} ${f.unit}`, x + 200, ry);
        });
        ctx.restore();
    };

    const pW = 468;
    const pH = Math.round((pW * 3) / 4); // 351

    // Row 1: Porsi Kecil (kiri) + Foto Porsi Kecil (kanan)
    drawStaggeredNutriCard(48, 410, 444, 330, cfg.pkTitle, cfg.akgPK);
    h.drawPhotoBox(ctx, imgs.photoPKImg, W - 48 - pW, 412, pW, pH, {
        radius: 22,
        framePad: 6,
        frameColor: "#FFFFFF",
        emptyHint: `Foto ${cfg.pkTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });

    // Row 2: Foto Porsi Besar (kiri) + Porsi Besar (kanan)
    h.drawPhotoBox(ctx, imgs.photoPBImg, 48, 800, pW, pH, {
        radius: 22,
        framePad: 6,
        frameColor: "#FFFFFF",
        emptyHint: `Foto ${cfg.pbTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });
    drawStaggeredNutriCard(W - 48 - 444, 802, 444, 330, cfg.pbTitle, cfg.akgPB);

    // Teks menu bawah
    ctx.save();
    ctx.fillStyle = "rgba(15, 23, 42, 0.35)";
    h.roundRectPath(ctx, 48, 1188, W - 96, 108, 22);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 23px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    const lines = h.wrapLines(ctx, cfg.menuText, W - 150, 2);
    drawLines(ctx, lines, W / 2, lines.length > 1 ? 1226 : 1242, 34, "center");
    ctx.restore();
}

/**
 * TEMPLATE 4: Krem Edukatif Oranye
 */
function drawTemplate4(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#FBF5E8";
    ctx.fillRect(0, 0, W, H);

    // Kotak grid halus latar
    ctx.save();
    ctx.strokeStyle = "rgba(217, 119, 6, 0.08)";
    ctx.lineWidth = 1.5;
    for (let x = 0; x < W; x += 64) {
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, H);
        ctx.stroke();
    }
    for (let y = 0; y < H; y += 64) {
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(W, y);
        ctx.stroke();
    }
    ctx.restore();

    // Header Logo Kiri
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let lx = 34;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(lx + 36, 58, 36, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(lx + 36, 58, 33, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, lx + 5, 27, 62, 62);
            ctx.restore();
            lx += 82;
        });
    }

    // Header Kanan: SPPG, Yayasan, Date badge
    ctx.save();
    ctx.textAlign = "right";
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), W - 36, 46);
    ctx.font = "700 18px 'Poppins', sans-serif";
    ctx.fillStyle = "#334155";
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), W - 36, 72);
    ctx.restore();

    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#EA580C";
    ctx.lineWidth = 2.5;
    h.roundRectPath(ctx, W - 310, 92, 274, 38, 12);
    ctx.fill();
    ctx.stroke();
    h.drawCalendarMiniIcon(ctx, W - 294, 102, 20, "#EA580C");
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 17px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(String(cfg.tanggalLabel || "-"), W - 156, 111);
    ctx.restore();

    // Judul Oranye Besar
    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#EA580C";
    ctx.font = "900 66px 'Poppins', sans-serif";
    ctx.fillText("TODAY'S MENU", W / 2, 186);
    ctx.fillText("MBG", W / 2, 250);
    ctx.restore();

    // Dua Foto 4:3 (PB kiri, PK kanan) + Corner Red Tags
    const pW = 468;
    const pH = Math.round((pW * 3) / 4); // 351
    h.drawPhotoBox(ctx, imgs.photoPBImg, 44, 290, pW, pH, {
        radius: 20,
        framePad: 5,
        frameColor: "#E2E8F0",
        emptyHint: `Foto ${cfg.pbTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });
    h.drawPhotoBox(ctx, imgs.photoPKImg, W - 44 - pW, 290, pW, pH, {
        radius: 20,
        framePad: 5,
        frameColor: "#E2E8F0",
        emptyHint: `Foto ${cfg.pkTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });

    const drawCornerRibbon = (cx, cy, rot, label) => {
        ctx.save();
        ctx.translate(cx, cy);
        ctx.rotate(rot);
        ctx.fillStyle = "#DC2626";
        ctx.strokeStyle = "#FFFFFF";
        ctx.lineWidth = 3;
        h.roundRectPath(ctx, -64, -32, 128, 64, 10);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 20px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(label, 0, 2);
        ctx.restore();
    };
    drawCornerRibbon(74, 645, -0.45, cfg.pbTitle);
    drawCornerRibbon(W - 74, 645, 0.45, cfg.pkTitle);

    // Teks Menu Tengah
    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText("Menu:", W / 2, 672);
    ctx.font = "800 22px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, 760, 2);
    drawLines(ctx, mLines, W / 2, 704, 28, "center");
    ctx.restore();

    // Tabel Gizi Hijau-Oranye
    const tblY = 766;
    ctx.save();
    ctx.fillStyle = "#065F46";
    h.roundRectPath(ctx, 98, tblY, W - 196, 38, 19);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 21px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(cfg.pbTitle.toUpperCase(), 268, tblY + 19);
    ctx.fillText(cfg.pkTitle.toUpperCase(), W - 268, tblY + 19);

    const rows = [
        ["energi", "Energi"],
        ["lemak", "Lemak"],
        ["protein", "Protein"],
        ["karbohidrat", "Karbohidrat"],
        ["serat", "Serat"],
    ];
    rows.forEach(([key, label], idx) => {
        const ry = tblY + 58 + idx * 38;
        const unit = (cfg.nutritionFields || []).find((f) => f.key === key)?.unit || "g";
        ctx.strokeStyle = "#065F46";
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(116, ry + 18);
        ctx.lineTo(W - 116, ry + 18);
        ctx.stroke();

        ctx.fillStyle = "#0F172A";
        ctx.font = "800 19px 'Poppins', sans-serif";
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPB?.[key])} ${unit}`, 268, ry);
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPK?.[key])} ${unit}`, W - 268, ry);

        ctx.fillStyle = "#F97316";
        h.roundRectPath(ctx, W / 2 - 116, ry - 14, 232, 28, 14);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "800 17px 'Poppins', sans-serif";
        ctx.fillText(label, W / 2, ry);
    });
    ctx.restore();

    // Penerima Manfaat Bawah + Starburst Total PM
    const pmY = 1020;
    ctx.save();
    ctx.fillStyle = "#F97316";
    h.roundRectPath(ctx, 210, pmY, 636, 260, 26);
    ctx.fill();
    ctx.fillStyle = "#FFF7E6";
    h.roundRectPath(ctx, 186, pmY + 28, 616, 250, 24);
    ctx.fill();

    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Penerima Manfaat", 494, pmY + 18);

    const groups = resolveAllGroups(cfg);
    drawCompleteGroupList(ctx, groups, {
        x: 222,
        y: pmY + 46,
        w: 556,
        h: 220,
        numbered: true,
        color: "#0F172A",
        fontWeight: 700,
        baseFontSize: 18,
        minFontSize: 9,
        maxCols: 3,
    });

    // Megafon sederhana kiri
    ctx.fillStyle = "#F97316";
    ctx.beginPath();
    ctx.moveTo(148, 1254);
    ctx.lineTo(234, 1180);
    ctx.lineTo(256, 1222);
    ctx.lineTo(156, 1268);
    ctx.closePath();
    ctx.fill();

    // Comic Starburst Total Penerima
    drawStarburst(ctx, 845, 1218, 92, 66, 14, "#FFFFFF", "#0F172A");
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.font = "800 17px 'Poppins', sans-serif";
    ctx.fillText("Total Penerima", 845, 1192);
    ctx.fillText("Manfaat", 845, 1214);
    ctx.font = "900 36px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 845, 1252);
    ctx.restore();

    drawCheckeredStrip(ctx, H - 36, 36, 18, "#F97316", "#FFF7E6");
}

/**
 * TEMPLATE 5: Hijau Editorial Minimalis
 */
function drawTemplate5(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#FAFAF7";
    ctx.fillRect(0, 0, W, H);

    // Header Hijau Hutan
    ctx.fillStyle = "#194331";
    ctx.fillRect(0, 0, W, 178);
    drawDotGrid(ctx, W - 110, 126, 6, 3, 14, 2.5, "rgba(255,255,255,0.45)");

    ctx.save();
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 56px 'Poppins', sans-serif";
    ctx.fillText("TODAY'S MENU", 38, 62);
    ctx.fillText("MBG", 38, 124);
    ctx.fillStyle = "#E2E8F0";
    ctx.font = "700 20px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), 196, 114);
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), 196, 142);
    ctx.restore();

    // Logo Kanan Atas
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let rx = W - 40 - logos.length * 82;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(rx + 34, 66, 34, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(rx + 34, 66, 31, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, rx + 5, 37, 58, 58);
            ctx.restore();
            rx += 82;
        });
    }

    // Info Date & Total PM + Menu Name
    ctx.save();
    ctx.fillStyle = "#194331";
    h.roundRectPath(ctx, 28, 194, 44, 44, 10);
    ctx.fill();
    h.drawCalendarMiniIcon(ctx, 40, 206, 20, "#FFFFFF");

    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("Tanggal:", 84, 210);
    ctx.fillStyle = "#D97706";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.tanggalLabel || "-"), 84, 234);

    ctx.fillStyle = "#194331";
    ctx.beginPath();
    ctx.arc(360, 218, 22, 0, Math.PI * 2);
    ctx.fill();
    h.drawUsersMiniIcon(ctx, 349, 207, 22, "#FFFFFF");
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText("Total PM", 394, 210);
    ctx.fillStyle = "#D97706";
    ctx.font = "900 32px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 394, 240);

    // Menu Strip
    ctx.fillStyle = "#194331";
    h.roundRectPath(ctx, 28, 266, 44, 48, 10);
    ctx.fill();
    h.drawUtensilsMiniIcon(ctx, 40, 279, 20, "#FFFFFF");
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText("Nama Menu:", 88, 280);
    ctx.fillStyle = "#B45309";
    ctx.font = "800 20px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, W - 120, 2);
    drawLines(ctx, mLines, 88, 304, 24, "left");
    ctx.restore();

    // Foto PB & PK side-by-side frame editorial
    const boxW = 496;
    const pW = 456;
    const pH = Math.round((pW * 3) / 4); // 342
    [
        { x: 32, title: cfg.pbTitle, img: imgs.photoPBImg, hint: `Foto ${cfg.pbTitle}` },
        { x: W - 32 - boxW, title: cfg.pkTitle, img: imgs.photoPKImg, hint: `Foto ${cfg.pkTitle}` },
    ].forEach((b) => {
        ctx.save();
        ctx.strokeStyle = "#D6D3CD";
        ctx.lineWidth = 2;
        ctx.fillStyle = "#FFFFFF";
        h.roundRectPath(ctx, b.x, 360, boxW, 470, 14);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "#194331";
        h.roundRectPath(ctx, b.x + (boxW - 260) / 2, 348, 260, 56, 10);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 24px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.title.toUpperCase(), b.x + boxW / 2, 376);

        h.drawPhotoBox(ctx, b.img, b.x + 20, 420, pW, pH, {
            radius: 14,
            framePad: 0,
            emptyHint: b.hint,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });

        ctx.fillStyle = "#F59E0B";
        ctx.beginPath();
        ctx.arc(b.x + 56, 796, 12, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = "#1E293B";
        ctx.textAlign = "left";
        ctx.font = "700 18px 'Poppins', sans-serif";
        ctx.fillText("Balanced • Nutritious • Wholesome", b.x + 78, 796);
        ctx.restore();
    });

    // Bar Kandungan Gizi Kiri & Kanan
    const drawEditorialNutri = (x, akg) => {
        ctx.save();
        ctx.fillStyle = "#194331";
        h.roundRectPath(ctx, x, 850, 496, 46, 8);
        ctx.fill();
        drawHeartIcon(ctx, x + 30, 873, 1.1, "#FFFFFF");
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 21px 'Poppins', sans-serif";
        ctx.textAlign = "left";
        ctx.textBaseline = "middle";
        ctx.fillText("KANDUNGAN GIZI", x + 54, 873);

        const cols = [
            { key: "karbohidrat", label: "KARBO" },
            { key: "protein", label: "PROTEIN" },
            { key: "lemak", label: "LEMAK" },
            { key: "serat", label: "SERAT" },
            { key: "energi", label: "ENERGI" },
        ];
        const cw = 98;
        cols.forEach((col, i) => {
            const cx = x + 3 + i * cw;
            const unit = (cfg.nutritionFields || []).find((f) => f.key === col.key)?.unit || "g";
            ctx.fillStyle = "#E7E5E4";
            ctx.beginPath();
            ctx.arc(cx + cw / 2, 932, 22, 0, Math.PI * 2);
            ctx.fill();
            h.drawNutritionIcon(ctx, col.key, cx + cw / 2, 932);

            ctx.fillStyle = "#1E293B";
            ctx.font = "800 13px 'Poppins', sans-serif";
            ctx.textAlign = "center";
            ctx.fillText(col.label, cx + cw / 2, 974);
            ctx.fillStyle = "#B45309";
            ctx.font = "800 18px 'Poppins', sans-serif";
            ctx.fillText(`${h.formatNumberIndo(akg?.[col.key])} ${unit}`, cx + cw / 2, 1004);
        });
        ctx.restore();
    };
    drawEditorialNutri(32, cfg.akgPB);
    drawEditorialNutri(W - 32 - 496, cfg.akgPK);

    // Penerima Manfaat Bawah Kiri (2 Kolom Dinamis)
    ctx.save();
    ctx.fillStyle = "#194331";
    h.roundRectPath(ctx, 28, 1054, 480, 46, 12);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillText("PENERIMA MANFAAT", 78, 1077);

    const groups = resolveAllGroups(cfg);
    drawCompleteGroupList(ctx, groups, {
        x: 34,
        y: 1110,
        w: 790,
        h: 170,
        numbered: true,
        color: "#B45309",
        fontWeight: 700,
        baseFontSize: 16,
        minFontSize: 9,
        maxCols: 4,
    });
    drawSchoolBuildingVector(ctx, 845, 1110, 170, 140);
    ctx.restore();

    // Footer bar oranye-emas
    ctx.save();
    ctx.fillStyle = "#F59E0B";
    ctx.fillRect(0, H - 56, W, 56);
    ctx.fillStyle = "#194331";
    ctx.font = "italic 800 23px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText("Good Food Today, Great Future Tomorrow.", W / 2, H - 28);
    ctx.restore();
}

/**
 * TEMPLATE 6: Hijau Fresh Modern
 */
function drawTemplate6(ctx, cfg, imgs, h) {
    const bg = ctx.createLinearGradient(0, 0, W, H);
    bg.addColorStop(0, "#E2E8F0");
    bg.addColorStop(0.5, "#F8FAFC");
    bg.addColorStop(1, "#EDF2F7");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Logo Kiri Atas
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let lx = 26;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(lx + 40, 56, 40, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(lx + 40, 56, 37, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, lx + 5, 21, 70, 70);
            ctx.restore();
            lx += 88;
        });
    }

    // Header SPPG & Title Tengah
    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), W / 2 + 30, 42);
    ctx.font = "700 18px 'Poppins', sans-serif";
    ctx.fillStyle = "#334155";
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), W / 2 + 30, 68);

    ctx.fillStyle = "#1E293B";
    ctx.font = "800 42px 'Poppins', sans-serif";
    ctx.fillText("Menu Hari Ini", W / 2, 134);
    ctx.fillStyle = "#172554";
    ctx.font = "900 84px 'Poppins', sans-serif";
    ctx.fillText("MBG", W / 2, 214);
    ctx.restore();

    // Pill Tanggal & Jumlah PM
    ctx.save();
    [
        { x: 40, w: 320, icon: "cal", title: "Tanggal", val: String(cfg.tanggalLabel || "-") },
        {
            x: 388,
            w: 326,
            icon: "pm",
            title: "Jumlah Penerima Manfaat",
            val: h.formatIntegerIndo(cfg.totalPenerima),
        },
    ].forEach((p) => {
        ctx.fillStyle = "rgba(255,255,255,0.7)";
        ctx.strokeStyle = "#CBD5E1";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, p.x, 272, p.w, 64, 32);
        ctx.fill();
        ctx.stroke();
        if (p.icon === "cal") h.drawCalendarMiniIcon(ctx, p.x + 22, 290, 26, "#0F172A");
        else h.drawUsersMiniIcon(ctx, p.x + 22, 290, 28, "#0F172A");
        ctx.fillStyle = "#0F172A";
        ctx.textAlign = "left";
        ctx.font = "700 16px 'Poppins', sans-serif";
        ctx.fillText(p.title, p.x + 62, 294);
        ctx.font = "900 20px 'Poppins', sans-serif";
        ctx.fillText(p.val, p.x + 62, 319);
    });
    ctx.restore();

    // Foto Porsi Besar & Porsi Kecil + Center Tagline
    const pW = 360;
    const pH = Math.round((pW * 3) / 4); // 270
    const leftX = 96;
    const rightX = W - 96 - pW;
    const topY = 412;

    const drawNavyCap = (cx, y, txt) => {
        ctx.save();
        ctx.fillStyle = "#0F1E3F";
        h.roundRectPath(ctx, cx - 96, y, 192, 48, 24);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 21px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(txt, cx, y + 24);
        ctx.restore();
    };
    drawNavyCap(leftX + pW / 2, topY - 38, cfg.pbTitle);
    drawNavyCap(rightX + pW / 2, topY - 38, cfg.pkTitle);

    h.drawPhotoBox(ctx, imgs.photoPBImg, leftX, topY, pW, pH, {
        radius: 18,
        framePad: 5,
        frameColor: "#FFFFFF",
        emptyHint: `Foto ${cfg.pbTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });
    h.drawPhotoBox(ctx, imgs.photoPKImg, rightX, topY, pW, pH, {
        radius: 18,
        framePad: 5,
        frameColor: "#FFFFFF",
        emptyHint: `Foto ${cfg.pkTitle}`,
        showEmptyPrompt: cfg.showEmptyPrompt,
    });

    // Tagline di tengah antara dua foto
    ctx.save();
    ctx.fillStyle = "#1E293B";
    ctx.textAlign = "center";
    ctx.font = "700 17px 'Poppins', sans-serif";
    ["Menu", "Seimbang", "Untuk", "Generasi", "Sehat &", "Berprestasi"].forEach((wLine, i) => {
        ctx.fillText(wLine, W / 2, topY + 56 + i * 24);
    });
    ctx.restore();

    // Strip bullet 5 item menu horizontal
    const mItems = resolveMenuItems(cfg).slice(0, 5);
    const chipW = (W - 96) / Math.max(1, mItems.length);
    mItems.forEach((item, idx) => {
        const cx = 48 + idx * chipW;
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#CBD5E1";
        ctx.lineWidth = 1.5;
        h.roundRectPath(ctx, cx + 4, 712, chipW - 8, 42, 21);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#0F172A";
        ctx.font = "700 15px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(`• ${item}`, cx + chipW / 2, 733, chipW - 18);
        ctx.restore();
    });

    // Bagian Bawah 2 Kolom
    // Kiri: Detail Menu + Penerima Manfaat
    ctx.save();
    ctx.fillStyle = "rgba(255,255,255,0.85)";
    ctx.strokeStyle = "#CBD5E1";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 48, 780, 444, 520, 22);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#0F1E3F";
    h.roundRectPath(ctx, 72, 800, 170, 36, 10);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 17px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText("Detail Menu", 157, 818);

    const slotNames = ["Menu 1", "Menu 2", "Menu 3", "Menu 4", "Menu 5"];
    mItems.forEach((it, i) => {
        const ry = 856 + i * 32;
        ctx.fillStyle = "#E2E8F0";
        h.roundRectPath(ctx, 72, ry - 12, 136, 26, 8);
        ctx.fill();
        ctx.fillStyle = "#0F172A";
        ctx.font = "700 14px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(slotNames[i] || `Item ${i + 1}`, 140, ry + 1);
        ctx.textAlign = "left";
        ctx.fillText(it, 222, ry + 1, 250);
    });

    ctx.fillStyle = "#0F1E3F";
    h.roundRectPath(ctx, 72, 1030, 240, 38, 19);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 17px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Penerima Manfaat", 192, 1049);

    const groups = resolveAllGroups(cfg);
    drawCompleteGroupList(ctx, groups, {
        x: 70,
        y: 1078,
        w: 404,
        h: 208,
        numbered: false,
        bullet: "• ",
        color: "#0F172A",
        fontWeight: 700,
        baseFontSize: 15,
        minFontSize: 9,
        maxCols: 3,
    });

    // Kanan: Kandungan Gizi Menu (Porsi Besar + Porsi Kecil)
    ctx.fillStyle = "rgba(255,255,255,0.85)";
    ctx.strokeStyle = "#CBD5E1";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 520, 780, 512, 520, 22);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Kandungan Gizi Menu", 776, 814);

    [
        { y: 840, title: cfg.pbTitle, akg: cfg.akgPB },
        { y: 1072, title: cfg.pkTitle, akg: cfg.akgPK },
    ].forEach((sec) => {
        ctx.fillStyle = "#0F1E3F";
        h.roundRectPath(ctx, 546, sec.y, 174, 34, 17);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "800 16px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(sec.title, 633, sec.y + 17);

        ctx.fillStyle = "#0F172A";
        ctx.font = "800 15px 'Poppins', sans-serif";
        ctx.fillText("Zat Gizi", 614, sec.y + 52);
        ctx.fillText("Kandungan", 790, sec.y + 52);
        ctx.fillText("Satuan", 940, sec.y + 52);

        const keys = ["karbohidrat", "protein", "lemak", "serat", "energi"];
        keys.forEach((k, i) => {
            const ry = sec.y + 82 + i * 28;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = i % 2 === 0 ? "#F8FAFC" : "#F1F5F9";
            ctx.fillRect(546, ry - 12, 460, 24);
            ctx.fillStyle = "#1E293B";
            ctx.font = "700 15px 'Poppins', sans-serif";
            ctx.fillText(field.label, 614, ry);
            ctx.font = "800 16px 'Poppins', sans-serif";
            ctx.fillText(h.formatNumberIndo(sec.akg?.[k]), 790, ry);
            ctx.font = "700 15px 'Poppins', sans-serif";
            ctx.fillText(field.unit, 940, ry);
        });
    });
    ctx.restore();
}

/**
 * TEMPLATE 7: Jurnal Biru & Kertas Kraf (MBG Daily Menu Report)
 */
function drawTemplate7(ctx, cfg, imgs, h) {
    const bg = ctx.createLinearGradient(0, 0, 0, H);
    bg.addColorStop(0, "#D3E2F4");
    bg.addColorStop(0.5, "#EDF3FA");
    bg.addColorStop(1, "#DCE7F5");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Pita sudut atas dekoratif
    ctx.save();
    ctx.fillStyle = "#F87171";
    ctx.translate(78, 36);
    ctx.rotate(-0.48);
    ctx.fillRect(-100, -18, 220, 38);
    ctx.restore();
    ctx.save();
    ctx.fillStyle = "#FACC15";
    ctx.translate(W - 78, 36);
    ctx.rotate(0.48);
    ctx.fillRect(-120, -18, 220, 38);
    ctx.restore();

    h.drawCircleLogos(ctx, imgs, 18, 72, 16);

    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#0F2952";
    ctx.font = "900 66px 'Poppins', sans-serif";
    ctx.fillText("MBG DAILY", W / 2, 148);
    ctx.fillText("MENU REPORT", W / 2, 214);

    // Pita kuning nama SPPG
    ctx.fillStyle = "#FACC15";
    ctx.beginPath();
    ctx.moveTo(156, 250);
    ctx.lineTo(W - 156, 250);
    ctx.lineTo(W - 178, 286);
    ctx.lineTo(W - 156, 322);
    ctx.lineTo(156, 322);
    ctx.lineTo(178, 286);
    ctx.closePath();
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 20px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || ""), W / 2, 276);
    ctx.font = "700 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || ""), W / 2, 302);

    // Bar Putih Tanggal & Penerima Manfaat
    ctx.fillStyle = "#FFFFFF";
    h.roundRectPath(ctx, 164, 338, W - 328, 62, 16);
    ctx.fill();
    h.drawCalendarMiniIcon(ctx, 188, 353, 28, "#DC2626");
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 19px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText(String(cfg.tanggalLabel || "-"), 232, 372);
    h.drawUsersMiniIcon(ctx, 562, 353, 30, "#DC2626");
    ctx.fillText("Penerima Manfaat :", 604, 362);
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 604, 388);
    ctx.restore();

    // 2 Kartu Putih Sobek (Porsi Besar Kiri & Porsi Kecil Kanan)
    const pW = 396;
    const pH = Math.round((pW * 3) / 4); // 297
    const cols = [
        {
            x: 42,
            w: 482,
            headerBg: "#EF4444",
            badgeBg: "#FDE68A",
            title: cfg.pbTitle.toUpperCase(),
            img: imgs.photoPBImg,
            akg: cfg.akgPB,
            accentText: "#DC2626",
        },
        {
            x: W - 42 - 482,
            w: 482,
            headerBg: "#2563EB",
            badgeBg: "#FED7AA",
            title: cfg.pkTitle.toUpperCase(),
            img: imgs.photoPKImg,
            akg: cfg.akgPK,
            accentText: "#1D4ED8",
        },
    ];

    cols.forEach((c) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.shadowColor = "rgba(15,23,42,0.12)";
        ctx.shadowBlur = 14;
        h.roundRectPath(ctx, c.x, 456, c.w, 656, 16);
        ctx.fill();
        ctx.shadowColor = "transparent";

        // Pita miring header
        ctx.save();
        ctx.translate(c.x + 150, 444);
        ctx.rotate(-0.04);
        ctx.fillStyle = c.headerBg;
        h.roundRectPath(ctx, -135, -24, 270, 48, 8);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 23px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(c.title, 0, 1);
        ctx.restore();

        h.drawPhotoBox(ctx, c.img, c.x + (c.w - pW) / 2, 492, pW, pH, {
            radius: 14,
            framePad: 4,
            frameColor: "#F1F5F9",
            emptyHint: `Foto ${c.title}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });

        ctx.textAlign = "left";
        ctx.fillStyle = c.accentText;
        ctx.font = "800 17px 'Poppins', sans-serif";
        ctx.fillText("Menu:", c.x + 36, 816);
        ctx.fillStyle = "#1E293B";
        ctx.font = "700 16px 'Poppins', sans-serif";
        const mLines = h.wrapLines(ctx, cfg.menuText, c.w - 72, 2);
        drawLines(ctx, mLines, c.x + 36, 838, 22, "left");

        ctx.fillStyle = c.headerBg;
        h.roundRectPath(ctx, c.x + 48, 882, 240, 34, 8);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "800 17px 'Poppins', sans-serif";
        ctx.fillText("Kandungan Gizi:", c.x + 64, 902);

        const keys = ["energi", "protein", "lemak", "karbohidrat", "serat"];
        keys.forEach((k, i) => {
            const ry = 944 + i * 33;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = c.headerBg;
            ctx.beginPath();
            ctx.arc(c.x + 62, ry, 11, 0, Math.PI * 2);
            ctx.strokeStyle = c.headerBg;
            ctx.lineWidth = 2;
            ctx.stroke();

            ctx.fillStyle = "#0F172A";
            ctx.font = "700 17px 'Poppins', sans-serif";
            ctx.textAlign = "left";
            ctx.fillText(field.label, c.x + 84, ry + 2);
            ctx.font = "800 17px 'Poppins', sans-serif";
            ctx.fillText(`[ ${h.formatNumberIndo(c.akg?.[k])} ${field.unit} ]`, c.x + 258, ry + 2);
        });
        ctx.restore();
    });

    // Bagian Bawah Jenjang Penerima Manfaat Dinamis
    const tiers = getTierCounts(cfg);
    ctx.save();
    ctx.fillStyle = "#D97706";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("Penerima Manfaat", 118, 1150);

    const pills = [
        { x: 46, y: 1170, label: "PAUD/TK", val: tiers.tkPaud },
        { x: 312, y: 1170, label: "SMP/MTs", val: tiers.smpMts },
        { x: 46, y: 1218, label: "SD/MI", val: tiers.sdMi },
        { x: 312, y: 1218, label: "SMA/MA", val: tiers.smaMa },
    ];
    if (tiers.posyandu3B > 0) {
        pills.push({ x: 580, y: 1194, label: "Posyandu/3B", val: tiers.posyandu3B });
    }
    pills.forEach((p) => {
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#FACC15";
        ctx.lineWidth = 3;
        h.roundRectPath(ctx, p.x, p.y, 246, 38, 12);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#B45309";
        ctx.font = "800 17px 'Poppins', sans-serif";
        ctx.textAlign = "left";
        ctx.fillText(p.label, p.x + 16, p.y + 20);
        ctx.textAlign = "right";
        ctx.fillText(h.formatIntegerIndo(p.val), p.x + 230, p.y + 20);
    });

    // Footer Ribbon
    ctx.fillStyle = "#FDE047";
    h.roundRectPath(ctx, 180, 1280, W - 360, 44, 14);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "900 21px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Good Food Today, Better Tomorrow.", W / 2, 1304);
    ctx.restore();
}

/**
 * TEMPLATE 8: Biru Kuning Sekolah
 */
function drawTemplate8(ctx, cfg, imgs, h) {
    const bg = ctx.createLinearGradient(0, 0, 0, H);
    bg.addColorStop(0, "#E0F2FE");
    bg.addColorStop(0.28, "#F8FAFC");
    bg.addColorStop(0.84, "#ECFCCB");
    bg.addColorStop(1, "#65A30D");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Rumput bawah melengkung
    ctx.fillStyle = "#84CC16";
    ctx.beginPath();
    ctx.moveTo(0, 1180);
    ctx.quadraticCurveTo(540, 1240, W, 1170);
    ctx.lineTo(W, H);
    ctx.lineTo(0, H);
    ctx.closePath();
    ctx.fill();

    // Header Logo Kiri & Kanan Atas (BGN di kiri, Yayasan/SLHS di kanan)
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos[0]) {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.beginPath();
        ctx.arc(64, 62, 42, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(64, 62, 39, 0, Math.PI * 2);
        ctx.clip();
        h.drawSharpContainImage(ctx, logos[0], 26, 24, 76, 76);
        ctx.restore();
    }
    logos.slice(1).forEach((img, i) => {
        const cx = W - 64 - i * 92;
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.beginPath();
        ctx.arc(cx, 62, 40, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(cx, 62, 37, 0, Math.PI * 2);
        ctx.clip();
        h.drawSharpContainImage(ctx, img, cx - 35, 27, 70, 70);
        ctx.restore();
    });

    // Banner Navy Melengkung Utama
    ctx.save();
    ctx.fillStyle = "#0B2447";
    ctx.strokeStyle = "#FFFFFF";
    ctx.lineWidth = 5;
    h.roundRectPath(ctx, 196, 10, W - 392, 186, 42);
    ctx.fill();
    ctx.stroke();

    ctx.textAlign = "center";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 54px 'Poppins', sans-serif";
    ctx.fillText("LAPORAN MENU", W / 2, 74);
    ctx.fillStyle = "#FACC15";
    ctx.font = "900 60px 'Poppins', sans-serif";
    ctx.fillText("MBG HARIAN", W / 2, 142);

    // Papan SPPG & Yayasan
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#0B2447";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 250, 194, W - 500, 64, 18);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || ""), W / 2, 218);
    ctx.font = "700 17px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || ""), W / 2, 242);
    ctx.restore();

    // 2 Baris Pill Data (Tanggal + Jumlah Penerima Manfaat)
    ctx.save();
    [
        { y: 274, icon: "cal", label: "Tanggal:", val: String(cfg.tanggalLabel || "-") },
        {
            y: 334,
            icon: "pm",
            label: "Jumlah Penerima Manfaat:",
            val: h.formatIntegerIndo(cfg.totalPenerima),
        },
    ].forEach((r) => {
        ctx.fillStyle = "#0B2447";
        ctx.beginPath();
        ctx.arc(88, r.y + 24, 24, 0, Math.PI * 2);
        ctx.fill();
        if (r.icon === "cal") h.drawCalendarMiniIcon(ctx, 76, r.y + 12, 24, "#FFFFFF");
        else h.drawUsersMiniIcon(ctx, 75, r.y + 11, 26, "#FFFFFF");

        ctx.fillStyle = "#0F172A";
        ctx.font = "800 21px 'Poppins', sans-serif";
        ctx.textAlign = "left";
        ctx.fillText(r.label, 126, r.y + 26);

        ctx.fillStyle = "#DBEAFE";
        h.roundRectPath(ctx, 434, r.y + 2, 344, 44, 14);
        ctx.fill();
        ctx.fillStyle = "#0F172A";
        ctx.textAlign = "center";
        ctx.fillText(r.val, 606, r.y + 26);
    });

    // Bar MENU HARI INI penuh
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#1D4ED8";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 32, 404, W - 64, 72, 36);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#FACC15";
    ctx.beginPath();
    ctx.arc(70, 440, 28, 0, Math.PI * 2);
    ctx.fill();
    h.drawUtensilsMiniIcon(ctx, 57, 427, 26, "#0B2447");

    ctx.fillStyle = "#0B2447";
    ctx.font = "900 28px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("MENU HARI INI:", 114, 440);
    ctx.fillStyle = "#0F172A";
    ctx.font = "700 19px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, 610, 2);
    drawLines(ctx, mLines, 412, mLines.length > 1 ? 426 : 440, 24, "left");
    ctx.restore();

    // Foto PB & PK Camera Headers
    const pW = 360;
    const pH = Math.round((pW * 3) / 4); // 270
    [
        { x: 96, bg: "#0B2447", label: cfg.pbTitle.toUpperCase(), img: imgs.photoPBImg },
        { x: W - 96 - pW, bg: "#0284C7", label: cfg.pkTitle.toUpperCase(), img: imgs.photoPKImg },
    ].forEach((b) => {
        ctx.save();
        ctx.fillStyle = b.bg;
        h.roundRectPath(ctx, b.x - 10, 502, pW + 20, 48, 16);
        ctx.fill();
        drawCameraIcon(ctx, b.x + 68, 526, 0.9, "#FFFFFF", b.bg);
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 22px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.label, b.x + pW / 2 + 16, 526);

        h.drawPhotoBox(ctx, b.img, b.x, 560, pW, pH, {
            radius: 18,
            framePad: 5,
            frameColor: "#FFFFFF",
            emptyHint: `Foto ${b.label}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Kiri: Kandungan Gizi
    ctx.save();
    ctx.fillStyle = "rgba(255,255,255,0.92)";
    ctx.strokeStyle = "#16A34A";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 34, 868, 488, 360, 24);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#16A34A";
    h.roundRectPath(ctx, 64, 876, 446, 46, 18);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("KANDUNGAN GIZI", 287, 902);

    [
        { x: 52, bg: "#0B2447", label: cfg.pbTitle.toUpperCase(), akg: cfg.akgPB },
        { x: 286, bg: "#0284C7", label: cfg.pkTitle.toUpperCase(), akg: cfg.akgPK },
    ].forEach((col) => {
        ctx.fillStyle = col.bg;
        h.roundRectPath(ctx, col.x, 936, 214, 42, 12);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 18px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(col.label, col.x + 107, 959);

        const keys = ["energi", "protein", "karbohidrat", "lemak", "serat"];
        keys.forEach((k, i) => {
            const ry = 1004 + i * 44;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = "#0F172A";
            ctx.font = "700 15px 'Poppins', sans-serif";
            ctx.textAlign = "left";
            ctx.fillText(`• ${field.label}:`, col.x + 8, ry);
            ctx.font = "800 15px 'Poppins', sans-serif";
            ctx.textAlign = "right";
            ctx.fillText(`[${h.formatNumberIndo(col.akg?.[k])} ${field.unit}]`, col.x + 206, ry);
        });
    });

    // Kanan: Penerima Manfaat 4 jenjang + anak sekolah ceria
    ctx.fillStyle = "#0B2447";
    h.roundRectPath(ctx, 560, 868, 480, 52, 14);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("PENERIMA MANFAAT", 800, 896);

    const tiers = getTierCounts(cfg);
    const tierBoxes = [
        { x: 560, y: 944, label: `TK/PAUD/RA : ${h.formatIntegerIndo(tiers.tkPaud)}` },
        { x: 814, y: 944, label: `SD/MI : ${h.formatIntegerIndo(tiers.sdMi)}` },
        { x: 560, y: 1018, label: `SMP/MTs : ${h.formatIntegerIndo(tiers.smpMts)}` },
        { x: 814, y: 1018, label: `SMA/MA : ${h.formatIntegerIndo(tiers.smaMa)}` },
    ];
    if (tiers.posyandu3B > 0) {
        tierBoxes.push({ x: 560, y: 1092, label: `3B/Posyandu : ${h.formatIntegerIndo(tiers.posyandu3B)}` });
    }
    tierBoxes.forEach((tb) => {
        ctx.fillStyle = "#E2E8F0";
        ctx.strokeStyle = "#1D4ED8";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, tb.x, tb.y, 226, 46, 10);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#0B2447";
        ctx.font = "800 17px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(tb.label, tb.x + 113, tb.y + 24);
    });

    // Karakter anak kanan bawah
    ctx.save();
    ctx.translate(822, 1218);
    ctx.scale(0.68, 0.68);
    h.drawKidCharacter(ctx, 0, 0, "boy");
    h.drawKidCharacter(ctx, 130, 0, "girl");
    ctx.restore();

    ctx.fillStyle = "#0F172A";
    ctx.font = "italic 800 24px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Sehat, lezat, penuh semangat!", 486, 1300);
    ctx.restore();
}

/**
 * TEMPLATE 9: Hijau Segar Buah & Sayur
 */
function drawTemplate9(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#F7FBF6";
    ctx.fillRect(0, 0, W, H);

    // Top wash hijau pastel lembut
    const topGrad = ctx.createLinearGradient(0, 0, 0, 440);
    topGrad.addColorStop(0, "#E2EFE0");
    topGrad.addColorStop(1, "#F7FBF6");
    ctx.fillStyle = topGrad;
    ctx.fillRect(0, 0, W, 440);

    h.drawCircleLogos(ctx, imgs, 18, 66, 14);

    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#14532D";
    ctx.font = "900 54px 'Poppins', sans-serif";
    ctx.fillText("LAPORAN", W / 2, 134);
    ctx.fillText("MENU HARIAN MBG", W / 2, 194);

    // Banner putih bergaris hijau SPPG & Yayasan
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#166534";
    ctx.lineWidth = 3;
    h.roundRectPath(ctx, 114, 224, W - 228, 72, 12);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#14532D";
    ctx.font = "800 20px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || "").toUpperCase(), W / 2, 248);
    ctx.font = "700 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || "").toUpperCase(), W / 2, 276);

    ctx.fillStyle = "#1E293B";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText("Sehat, Bergizi, Untuk Generasi Hebat", W / 2, 318);
    ctx.restore();

    drawProduceBanner(ctx, 340);

    // Blok Info Putih berbingkai Hijau
    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#4D7C0F";
    ctx.lineWidth = 2.5;
    h.roundRectPath(ctx, 42, 464, W - 84, 152, 28);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#14532D";
    ctx.textAlign = "left";
    ctx.font = "900 21px 'Poppins', sans-serif";
    ctx.fillText("Tanggal:", 98, 502);
    ctx.fillText("Jumlah PM:", 572, 502);
    ctx.fillText("Nama menu:", 98, 574);

    ctx.fillStyle = "#0F172A";
    ctx.font = "800 20px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.tanggalLabel || "-"), 204, 502);
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 748, 502);

    ctx.font = "700 19px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, W - 290, 2);
    drawLines(ctx, mLines, 244, mLines.length > 1 ? 556 : 574, 24, "left");
    ctx.restore();

    // Foto PB (Hijau) & PK (Oranye-Emas)
    const pW = 360;
    const pH = Math.round((pW * 3) / 4); // 270
    [
        { x: 96, color: "#15803D", title: cfg.pbTitle.toUpperCase(), img: imgs.photoPBImg },
        { x: W - 96 - pW, color: "#F59E0B", title: cfg.pkTitle.toUpperCase(), img: imgs.photoPKImg },
    ].forEach((b) => {
        ctx.save();
        ctx.strokeStyle = "#CBD5E1";
        ctx.lineWidth = 1.5;
        ctx.fillStyle = "#FFFFFF";
        h.roundRectPath(ctx, b.x - 42, 646, pW + 84, 306, 16);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = b.color;
        h.roundRectPath(ctx, b.x + 28, 628, pW - 56, 42, 21);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 21px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.title, b.x + pW / 2, 649);

        h.drawPhotoBox(ctx, b.img, b.x, 678, pW, pH, {
            radius: 14,
            framePad: 0,
            emptyHint: `Foto ${b.title}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Kiri: 2 Tabel Gizi berdampingan (Hijau & Amber)
    const drawMiniNutriCard = (x, title, color, akg) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = color;
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, x, 974, 250, 264, 14);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = color;
        h.roundRectPath(ctx, x, 974, 250, 34, 12);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "800 13px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(title, x + 125, 991);

        const keys = ["energi", "protein", "lemak", "karbohidrat", "serat"];
        keys.forEach((k, i) => {
            const ry = 1028 + i * 42;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = color;
            ctx.beginPath();
            ctx.arc(x + 22, ry, 13, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = "#0F172A";
            ctx.textAlign = "left";
            ctx.font = "800 15px 'Poppins', sans-serif";
            ctx.fillText(`${field.label}:`, x + 42, ry);
            ctx.textAlign = "right";
            ctx.fillText(`${h.formatNumberIndo(akg?.[k])} ${field.unit}`, x + 236, ry);
        });
        ctx.restore();
    };
    drawMiniNutriCard(24, `KANDUNGAN GIZI ${cfg.pbTitle.toUpperCase()}`, "#3F6212", cfg.akgPB);
    drawMiniNutriCard(284, `KANDUNGAN GIZI ${cfg.pkTitle.toUpperCase()}`, "#F59E0B", cfg.akgPK);

    // Kanan: Penerima Manfaat Amber
    ctx.save();
    ctx.fillStyle = "#FBBF24";
    h.roundRectPath(ctx, 560, 974, 480, 44, 22);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 20px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("PENERIMA MANFAAT", 800, 998);

    const tiers = getTierCounts(cfg);
    [
        { x: 564, y: 1034, text: `TK/PAUD/RA : ${h.formatIntegerIndo(tiers.tkPaud)}` },
        { x: 816, y: 1034, text: `SD/MI : ${h.formatIntegerIndo(tiers.sdMi)}` },
        { x: 564, y: 1094, text: `SMP/MTs : ${h.formatIntegerIndo(tiers.smpMts)}` },
        { x: 816, y: 1094, text: `SMA/MA : ${h.formatIntegerIndo(tiers.smaMa)}` },
    ].forEach((b) => {
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#F59E0B";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, b.x, b.y, 224, 42, 12);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#0F172A";
        ctx.font = "800 15px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(b.text, b.x + 112, b.y + 22);
    });
    if (tiers.posyandu3B > 0) {
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#F59E0B";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, 646, 1148, 300, 36, 12);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#0F172A";
        ctx.font = "800 15px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(`3B/Posyandu : ${h.formatIntegerIndo(tiers.posyandu3B)}`, 796, 1167);
    }

    // Tagline & anak kanan bawah
    ctx.fillStyle = "#0F172A";
    ctx.font = "italic 900 32px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Anak sehat,", 530, 1244);
    ctx.fillText("Indonesia Hebat", 530, 1286);

    ctx.save();
    ctx.translate(822, 1236);
    ctx.scale(0.62, 0.62);
    h.drawKidCharacter(ctx, 0, 0, "girl");
    h.drawKidCharacter(ctx, 130, 0, "boy");
    ctx.restore();
    ctx.restore();
}

/**
 * TEMPLATE 10: Teal Bersih & Ringkas
 */
function drawTemplate10(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#F1F5F4";
    ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = "#E2EAE7";
    ctx.fillRect(0, 0, W, 360);

    h.drawCircleLogos(ctx, imgs, 16, 62, 14);

    // Judul Teal Gelap + Ikon Piring Kiri
    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#F59E0B";
    ctx.lineWidth = 4;
    ctx.beginPath();
    ctx.arc(82, 126, 48, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();
    h.drawUtensilsMiniIcon(ctx, 62, 106, 40, "#0F766E");

    ctx.textAlign = "center";
    ctx.fillStyle = "#134E4A";
    ctx.font = "900 50px 'Poppins', sans-serif";
    ctx.fillText("LAPORAN MENU HARIAN MBG", 574, 118);

    ctx.fillStyle = "#6B9B7B";
    h.roundRectPath(ctx, 214, 150, W - 428, 66, 33);
    ctx.fill();
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "800 19px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || ""), W / 2, 174);
    ctx.font = "700 17px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaYayasan || ""), W / 2, 198);

    h.drawCalendarMiniIcon(ctx, 168, 232, 32, "#115E59");
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "left";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText("Tanggal:", 214, 240);
    ctx.fillText(String(cfg.tanggalLabel || "-"), 214, 264);
    ctx.restore();

    // Kartu Ringkasan Penerima Manfaat (5 Kotak Jenjang + Total PM)
    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#94A3B8";
    ctx.lineWidth = 1.5;
    h.roundRectPath(ctx, 32, 304, W - 64, 250, 20);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#6B9B7B";
    ctx.beginPath();
    ctx.arc(76, 306, 22, 0, Math.PI * 2);
    ctx.fill();
    h.drawUsersMiniIcon(ctx, 64, 294, 24, "#FFFFFF");
    ctx.fillStyle = "#115E59";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("RINGKASAN PENERIMA MANFAAT", 112, 312);

    const tiers = getTierCounts(cfg);
    const tiles = [
        { label: "TK:", val: tiers.tkPaud },
        { label: "SD:", val: tiers.sdMi },
        { label: "SMP:", val: tiers.smpMts },
        { label: "SMA:", val: tiers.smaMa },
        { label: "3B:", val: tiers.posyandu3B },
    ];
    tiles.forEach((t, i) => {
        const tx = 48 + i * 150;
        ctx.fillStyle = "#FAFDFC";
        ctx.strokeStyle = "#CBD5E1";
        ctx.lineWidth = 1.5;
        h.roundRectPath(ctx, tx, 342, 138, 192, 16);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#6B9B7B";
        ctx.beginPath();
        ctx.arc(tx + 69, 386, 28, 0, Math.PI * 2);
        ctx.fill();
        h.drawUsersMiniIcon(ctx, tx + 55, 372, 28, "#FFFFFF");

        ctx.fillStyle = "#0F172A";
        ctx.textAlign = "center";
        ctx.font = "900 21px 'Poppins', sans-serif";
        ctx.fillText(t.label, tx + 69, 446);
        ctx.font = "900 26px 'Poppins', sans-serif";
        ctx.fillText(h.formatIntegerIndo(t.val), tx + 69, 496);
    });

    // Total PM kanan
    ctx.fillStyle = "#FACC15";
    h.roundRectPath(ctx, 858, 342, 56, 56, 12);
    ctx.fill();
    ctx.fillStyle = "#134E4A";
    ctx.font = "900 21px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("Total", 826, 424);
    ctx.fillText("Penerima", 826, 448);
    ctx.fillText("Manfaat:", 826, 472);
    ctx.fillStyle = "#FEF3C7";
    h.roundRectPath(ctx, 822, 492, 194, 44, 12);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.font = "900 26px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 919, 515);

    // Strip Nama Menu
    ctx.fillStyle = "#F0FDFA";
    ctx.strokeStyle = "#CBD5E1";
    ctx.lineWidth = 1.5;
    h.roundRectPath(ctx, 32, 568, W - 64, 114, 18);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#0F766E";
    ctx.beginPath();
    ctx.arc(82, 600, 24, 0, Math.PI * 2);
    ctx.fill();
    h.drawUtensilsMiniIcon(ctx, 70, 588, 24, "#FFFFFF");
    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "left";
    ctx.font = "900 20px 'Poppins', sans-serif";
    ctx.fillText("NAMA MENU", 118, 606);
    ctx.font = "700 19px 'Poppins', sans-serif";
    const mLines = h.wrapLines(ctx, cfg.menuText, W - 140, 2);
    drawLines(ctx, mLines, 66, 638, 24, "left");
    ctx.restore();

    // Foto PB & PK side-by-side
    const pW = 360;
    const pH = Math.round((pW * 3) / 4); // 270
    [
        { x: 96, bg: "#134E4A", label: `MENU ${cfg.pbTitle.toUpperCase()}`, img: imgs.photoPBImg },
        { x: W - 96 - pW, bg: "#0F5156", label: `MENU ${cfg.pkTitle.toUpperCase()}`, img: imgs.photoPKImg },
    ].forEach((b) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#94A3B8";
        ctx.lineWidth = 1.5;
        h.roundRectPath(ctx, b.x - 42, 704, pW + 84, 300, 14);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = b.bg;
        h.roundRectPath(ctx, b.x + 18, 690, pW - 36, 36, 8);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "800 18px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.label, b.x + pW / 2, 708);

        h.drawPhotoBox(ctx, b.img, b.x, 732, pW, pH, {
            radius: 12,
            framePad: 0,
            emptyHint: `Foto ${b.label}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Tabel Gizi Penuh Bawah
    const tY = 1022;
    ctx.save();
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#CBD5E1";
    ctx.lineWidth = 1.5;
    h.roundRectPath(ctx, 32, tY, W - 64, 272, 16);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#0F766E";
    h.roundRectPath(ctx, 412, tY + 6, 316, 40, 6);
    ctx.fill();
    ctx.fillStyle = "#84A98C";
    h.roundRectPath(ctx, 730, tY + 6, 312, 40, 6);
    ctx.fill();

    ctx.fillStyle = "#134E4A";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("KANDUNGAN GIZI", 112, tY + 32);
    ctx.fillStyle = "#FFFFFF";
    ctx.textAlign = "center";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText(cfg.pbTitle, 570, tY + 32);
    ctx.fillText(cfg.pkTitle, 886, tY + 32);

    const keys = ["energi", "protein", "karbohidrat", "lemak", "serat"];
    keys.forEach((k, i) => {
        const ry = tY + 76 + i * 40;
        const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
        ctx.strokeStyle = "#E2E8F0";
        ctx.beginPath();
        ctx.moveTo(46, ry + 20);
        ctx.lineTo(W - 46, ry + 20);
        ctx.stroke();
        ctx.fillStyle = "#0F766E";
        ctx.beginPath();
        ctx.arc(82, ry, 13, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = "#1E293B";
        ctx.textAlign = "left";
        ctx.font = "800 20px 'Poppins', sans-serif";
        ctx.fillText(field.label, 126, ry + 4);
        ctx.textAlign = "center";
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPB?.[k])} ${field.unit}`, 570, ry + 4);
        ctx.fillText(`${h.formatNumberIndo(cfg.akgPK?.[k])} ${field.unit}`, 886, ry + 4);
    });

    ctx.fillStyle = "#134E4A";
    ctx.font = "800 17px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText(String(cfg.namaSppg || ""), W / 2, H - 22);
    ctx.restore();
}

/**
 * TEMPLATE 11: Hijau Alam & Sekolah
 */
function drawTemplate11(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#FAFAF7";
    ctx.fillRect(0, 0, W, H);

    // Gelombang hijau hutan atas
    ctx.save();
    ctx.fillStyle = "#0D5C36";
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, 244);
    ctx.quadraticCurveTo(640, 168, 0, 146);
    ctx.closePath();
    ctx.fill();
    ctx.fillStyle = "#65A30D";
    ctx.beginPath();
    ctx.moveTo(0, 146);
    ctx.quadraticCurveTo(640, 168, W, 244);
    ctx.lineTo(W, 272);
    ctx.quadraticCurveTo(620, 196, 0, 160);
    ctx.closePath();
    ctx.fill();
    ctx.restore();

    // Judul Putih Kiri Atas + MBG Oranye
    ctx.save();
    ctx.textAlign = "left";
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 54px 'Poppins', sans-serif";
    ctx.fillText("LAPORAN", 136, 62);
    ctx.fillText("MENU HARIAN", 32, 124);
    ctx.fillStyle = "#F59E0B";
    ctx.fillText("MBG", 436, 124);
    ctx.restore();

    // Logo Kanan Atas
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let rx = W - 36 - logos.length * 80;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(rx + 32, 54, 32, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(rx + 32, 54, 29, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, rx + 5, 27, 54, 54);
            ctx.restore();
            rx += 80;
        });
    }

    // Stacked Green Pills: SPPG, Yayasan, Tanggal, Nama Menu
    ctx.save();
    [
        { y: 186, bg: "#0D5C36", fg: "#FFFFFF", text: String(cfg.namaSppg || "") },
        { y: 244, bg: "#0D5C36", fg: "#FFFFFF", text: String(cfg.namaYayasan || "") },
    ].forEach((p, idx) => {
        ctx.fillStyle = "#FFFFFF";
        ctx.beginPath();
        ctx.arc(52, p.y + 22, 22, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = "#0D5C36";
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.fillStyle = p.bg;
        h.roundRectPath(ctx, 84, p.y, 496, 44, 22);
        ctx.fill();
        ctx.fillStyle = p.fg;
        ctx.textAlign = "left";
        ctx.font = "800 20px 'Poppins', sans-serif";
        ctx.fillText(p.text, 108, p.y + 28, 456);
    });

    // Tanggal Strip
    h.drawCalendarMiniIcon(ctx, 38, 304, 28, "#0D5C36");
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#0D5C36";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 84, 300, 496, 38, 19);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText(`Tanggal: ${cfg.tanggalLabel || "-"}`, 104, 324);

    // Nama Menu Full-Width Pill
    ctx.fillStyle = "#0D5C36";
    ctx.beginPath();
    ctx.arc(52, 376, 22, 0, Math.PI * 2);
    ctx.fill();
    h.drawUtensilsMiniIcon(ctx, 40, 364, 24, "#FFFFFF");
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#0D5C36";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 84, 352, W - 116, 52, 26);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText(`Nama Menu: ${cfg.menuText || "-"}`, 104, 384, W - 160);
    ctx.restore();

    // Foto Porsi Besar & Porsi Kecil side-by-side
    const pW = 396;
    const pH = Math.round((pW * 3) / 4); // 297
    [
        { x: 64, headBg: "#14532D", label: cfg.pbTitle.toUpperCase(), img: imgs.photoPBImg },
        { x: W - 64 - pW, headBg: "#3F6212", label: cfg.pkTitle.toUpperCase(), img: imgs.photoPKImg },
    ].forEach((b) => {
        ctx.save();
        ctx.fillStyle = b.headBg;
        h.roundRectPath(ctx, b.x + 18, 424, pW - 36, 46, 14);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 22px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.label, b.x + pW / 2, 447);

        h.drawPhotoBox(ctx, b.img, b.x, 476, pW, pH, {
            radius: 16,
            framePad: 5,
            frameColor: "#CBD5E1",
            emptyHint: `Foto ${b.label}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Kartu Gizi PB & PK side-by-side
    [
        { x: 40, headBg: "#14532D", title: `KANDUNGAN GIZI ${cfg.pbTitle.toUpperCase()}`, akg: cfg.akgPB },
        {
            x: W - 40 - 486,
            headBg: "#65A30D",
            title: `KANDUNGAN GIZI ${cfg.pkTitle.toUpperCase()}`,
            akg: cfg.akgPK,
        },
    ].forEach((c) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#84CC16";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, c.x, 804, 486, 286, 18);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = c.headBg;
        h.roundRectPath(ctx, c.x, 804, 486, 42, 16);
        ctx.fill();
        ctx.fillStyle = "#FFFFFF";
        ctx.font = "900 18px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(c.title, c.x + 243, 825);

        const keys = ["energi", "protein", "lemak", "karbohidrat", "serat"];
        keys.forEach((k, i) => {
            const ry = 874 + i * 42;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = "#14532D";
            ctx.beginPath();
            ctx.arc(c.x + 30, ry, 14, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = "#0F172A";
            ctx.textAlign = "left";
            ctx.font = "800 19px 'Poppins', sans-serif";
            ctx.fillText(field.label, c.x + 56, ry + 2);
            ctx.textAlign = "right";
            ctx.fillText(`${h.formatNumberIndo(c.akg?.[k])}  ${field.unit}`, c.x + 462, ry + 2);
        });
        ctx.restore();
    });

    // Total PM Pill + Truk & Gedung Sekolah di Rumput Hijau
    ctx.save();
    ctx.fillStyle = "#65A30D";
    ctx.beginPath();
    ctx.moveTo(0, 1266);
    ctx.quadraticCurveTo(360, 1296, W, 1280);
    ctx.lineTo(W, H);
    ctx.lineTo(0, H);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = "#0D5C36";
    h.roundRectPath(ctx, 372, 1118, 336, 56, 28);
    ctx.fill();
    ctx.fillStyle = "#FDE047";
    ctx.beginPath();
    ctx.arc(400, 1146, 24, 0, Math.PI * 2);
    ctx.fill();
    h.drawUsersMiniIcon(ctx, 388, 1134, 24, "#0D5C36");
    ctx.fillStyle = "#FFFFFF";
    ctx.font = "900 22px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(`TOTAL PM : ${h.formatIntegerIndo(cfg.totalPenerima)}`, 558, 1147);

    drawDeliveryTruckVector(ctx, 42, 1188, 1.08);
    drawSchoolBuildingVector(ctx, 736, 1144, 286, 186);
    ctx.restore();
}

/**
 * TEMPLATE 12: Pink Blush Estetik
 */
function drawTemplate12(ctx, cfg, imgs, h) {
    ctx.fillStyle = "#FFF8FA";
    ctx.fillRect(0, 0, W, H);

    // Sudut pastel pink melengkung
    ctx.save();
    ctx.fillStyle = "#FCE7F3";
    ctx.beginPath();
    ctx.arc(40, 40, 190, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(W - 30, 140, 160, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(60, H - 40, 180, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(W - 40, H - 50, 190, 0, Math.PI * 2);
    ctx.fill();
    drawLeafVector(ctx, 960, 160, 0.35, 1.8, "#F472B6", "#BE185D");
    drawLeafVector(ctx, 88, 1250, -0.45, 1.9, "#F472B6", "#BE185D");
    ctx.restore();

    h.drawCircleLogos(ctx, imgs, 18, 66, 14);

    // Judul Maroon Serif
    ctx.save();
    ctx.textAlign = "center";
    ctx.fillStyle = "#6B1136";
    ctx.font = "900 56px 'Playfair Display', 'Poppins', serif";
    ctx.fillText("TODAY'S MENU MBG", W / 2, 144);
    ctx.font = "800 26px 'Playfair Display', 'Poppins', serif";
    ctx.fillText("(MAKANAN BERGIZI GRATIS)", W / 2, 186);

    // Pill SPPG & Yayasan Soft Blush
    [
        { y: 224, text: String(cfg.namaSppg || "") },
        { y: 286, text: String(cfg.namaYayasan || "") },
    ].forEach((row) => {
        ctx.fillStyle = "#FDF2F8";
        h.roundRectPath(ctx, 108, row.y, W - 216, 48, 24);
        ctx.fill();
        ctx.fillStyle = "#EC4899";
        ctx.beginPath();
        ctx.arc(132, row.y + 24, 24, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = "#4A1525";
        ctx.textAlign = "left";
        ctx.font = "800 22px 'Poppins', sans-serif";
        ctx.fillText(row.text, 174, row.y + 30, W - 296);
    });

    // Kotak Info Tanggal & Nama Menu
    ctx.fillStyle = "#FFFFFF";
    ctx.strokeStyle = "#FBCFE8";
    ctx.lineWidth = 2.5;
    h.roundRectPath(ctx, 56, 356, W - 112, 118, 24);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#6B1136";
    ctx.font = "800 21px 'Poppins', sans-serif";
    ctx.fillText(`Tanggal: ${cfg.tanggalLabel || "-"}`, 92, 394);
    const mLines = h.wrapLines(ctx, `Nama Menu: ${cfg.menuText || "-"}`, W - 190, 2);
    drawLines(ctx, mLines, 92, 430, 26, "left");
    ctx.restore();

    // Kiri: Kandungan Gizi PK (atas) & PB (bawah) | Kanan: Foto PK (atas) & PB (bawah)
    [
        { y: 504, title: `KANDUNGAN GIZI ${cfg.pkTitle.toUpperCase()}`, akg: cfg.akgPK },
        { y: 842, title: `KANDUNGAN GIZI ${cfg.pbTitle.toUpperCase()}`, akg: cfg.akgPB },
    ].forEach((card) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#FBCFE8";
        ctx.lineWidth = 2;
        h.roundRectPath(ctx, 56, card.y, 484, 320, 22);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "#FBCFE8";
        h.roundRectPath(ctx, 92, card.y + 14, 412, 36, 18);
        ctx.fill();
        ctx.fillStyle = "#6B1136";
        ctx.font = "900 18px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(card.title, 298, card.y + 32);

        const keys = ["energi", "protein", "karbohidrat", "lemak", "serat"];
        keys.forEach((k, i) => {
            const ry = card.y + 82 + i * 48;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.strokeStyle = "#FCE7F3";
            ctx.beginPath();
            ctx.moveTo(86, ry + 18);
            ctx.lineTo(510, ry + 18);
            ctx.stroke();

            ctx.fillStyle = "#6B1136";
            ctx.textAlign = "left";
            ctx.font = "800 19px 'Poppins', sans-serif";
            ctx.fillText(`${field.label}:`, 92, ry);
            ctx.textAlign = "center";
            ctx.fillText(h.formatNumberIndo(card.akg?.[k]), 316, ry);
            ctx.textAlign = "right";
            ctx.fillText(field.unit, 474, ry);
        });
        ctx.restore();
    });

    const pW = 360;
    const pH = Math.round((pW * 3) / 4); // 270
    [
        { y: 504, title: cfg.pkTitle.toUpperCase(), img: imgs.photoPKImg },
        { y: 842, title: cfg.pbTitle.toUpperCase(), img: imgs.photoPBImg },
    ].forEach((ph) => {
        ctx.save();
        ctx.fillStyle = "#FCE7F3";
        h.roundRectPath(ctx, 594, ph.y, pW, 38, 19);
        ctx.fill();
        ctx.fillStyle = "#EC4899";
        ctx.beginPath();
        ctx.arc(624, ph.y + 19, 24, 0, Math.PI * 2);
        ctx.fill();
        drawCameraIcon(ctx, 624, ph.y + 19, 0.85, "#FFFFFF", "#EC4899");
        ctx.fillStyle = "#6B1136";
        ctx.font = "900 22px 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(ph.title, 788, ph.y + 20);

        h.drawPhotoBox(ctx, ph.img, 594, ph.y + 46, pW, pH, {
            radius: 18,
            framePad: 4,
            frameColor: "#FBCFE8",
            emptyHint: `Foto ${ph.title}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Footer Capsule Bar Jumlah Penerima Manfaat
    ctx.save();
    ctx.fillStyle = "#FCE7F3";
    h.roundRectPath(ctx, 134, 1200, W - 268, 72, 36);
    ctx.fill();
    ctx.fillStyle = "#EC4899";
    ctx.beginPath();
    ctx.arc(174, 1236, 36, 0, Math.PI * 2);
    ctx.fill();
    h.drawUsersMiniIcon(ctx, 154, 1216, 40, "#FFFFFF");
    ctx.fillStyle = "#6B1136";
    ctx.font = "900 27px 'Poppins', sans-serif";
    ctx.textAlign = "left";
    ctx.fillText("JUMLAH PENERIMA MANFAAT:", 236, 1244);
    ctx.font = "900 34px 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 824, 1245);
    ctx.restore();
}

/**
 * TEMPLATE 13: Ceria Anak Sekolah
 */
function drawTemplate13(ctx, cfg, imgs, h) {
    const bg = ctx.createLinearGradient(0, 0, 0, H);
    bg.addColorStop(0, "#FEF3C7");
    bg.addColorStop(0.28, "#FFFBEB");
    bg.addColorStop(0.76, "#E0F2FE");
    bg.addColorStop(1, "#DCFCE7");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Rumput hijau bawah
    ctx.fillStyle = "#65A30D";
    ctx.beginPath();
    ctx.moveTo(0, 1220);
    ctx.quadraticCurveTo(540, 1280, W, 1212);
    ctx.lineTo(W, H);
    ctx.lineTo(0, H);
    ctx.closePath();
    ctx.fill();

    // Logo Kanan Atas
    const logos = [imgs.logoLeftImg, imgs.logoRightImg, imgs.logoExtraImg].filter(Boolean);
    if (logos.length > 0) {
        let rx = W - 24 - logos.length * 76;
        logos.forEach((img) => {
            ctx.save();
            ctx.fillStyle = "#FFFFFF";
            ctx.beginPath();
            ctx.arc(rx + 32, 50, 32, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(rx + 32, 50, 29, 0, Math.PI * 2);
            ctx.clip();
            h.drawSharpContainImage(ctx, img, rx + 5, 23, 54, 54);
            ctx.restore();
            rx += 76;
        });
    }

    // Karakter Anak Mengapit Judul
    ctx.save();
    ctx.translate(106, 224);
    ctx.scale(0.86, 0.86);
    h.drawKidCharacter(ctx, 0, 0, "boy");
    ctx.restore();
    ctx.save();
    ctx.translate(906, 224);
    ctx.scale(0.86, 0.86);
    h.drawKidCharacter(ctx, 0, 0, "girl");
    ctx.restore();

    // Judul Coklat Outline Putih
    ctx.save();
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    [
        { text: "LAPORAN", y: 70, size: 42 },
        { text: "MENU HARIAN", y: 122, size: 50 },
        { text: "MBG", y: 174, size: 46 },
    ].forEach((t) => {
        ctx.font = `700 ${t.size}px 'Fredoka', 'Poppins', sans-serif`;
        ctx.strokeStyle = "#FFFFFF";
        ctx.lineWidth = 10;
        ctx.lineJoin = "round";
        ctx.strokeText(t.text, W / 2, t.y);
        ctx.fillStyle = "#5C3414";
        ctx.fillText(t.text, W / 2, t.y);
    });

    // Pill Putih SPPG & Yayasan + Pill Tanggal Pink
    ctx.fillStyle = "#FFF1F2";
    h.roundRectPath(ctx, 292, 204, 496, 60, 30);
    ctx.fill();
    ctx.fillStyle = "#5C3414";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.namaSppg || ""), W / 2, 224);
    ctx.fillText(String(cfg.namaYayasan || ""), W / 2, 248);

    ctx.fillStyle = "#FCE7F3";
    h.roundRectPath(ctx, 412, 286, 300, 40, 20);
    ctx.fill();
    h.drawCalendarMiniIcon(ctx, 376, 290, 32, "#5C3414");
    ctx.fillStyle = "#0F172A";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillText(String(cfg.tanggalLabel || "-"), 562, 307);
    ctx.restore();

    // Side-by-side Porsi Besar & Porsi Kecil Cloud Banners + Photos
    const pW = 416;
    const pH = Math.round((pW * 3) / 4); // 312
    [
        { x: 34, label: cfg.pbTitle, img: imgs.photoPBImg },
        { x: W - 34 - pW, label: cfg.pkTitle, img: imgs.photoPKImg },
    ].forEach((b) => {
        ctx.save();
        ctx.fillStyle = "#FFFFFF";
        ctx.strokeStyle = "#FDE68A";
        ctx.lineWidth = 3;
        h.roundRectPath(ctx, b.x + 28, 354, pW - 56, 56, 24);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#0F172A";
        ctx.font = "700 28px 'Fredoka', 'Poppins', sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText(b.label, b.x + pW / 2, 383);

        h.drawPhotoBox(ctx, b.img, b.x, 424, pW, pH, {
            radius: 22,
            framePad: 5,
            frameColor: "#FFFFFF",
            emptyHint: `Foto ${b.label}`,
            showEmptyPrompt: cfg.showEmptyPrompt,
        });
        ctx.restore();
    });

    // Kiri: Today's Menu Bullets
    ctx.save();
    ctx.fillStyle = "#FFF7ED";
    ctx.strokeStyle = "#FBCFE8";
    ctx.lineWidth = 3;
    h.roundRectPath(ctx, 26, 796, 360, 286, 28);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = "#FCE7F3";
    h.roundRectPath(ctx, 44, 764, 324, 64, 32);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "700 28px 'Fredoka', 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Today's Menu", 206, 804);

    const items = resolveMenuItems(cfg).slice(0, 6);
    ctx.textAlign = "left";
    ctx.font = "800 18px 'Poppins', sans-serif";
    ctx.fillStyle = "#1E293B";
    items.forEach((it, idx) => {
        ctx.fillText(`•  ${it}`, 48, 862 + idx * 34, 314);
    });

    // Kanan: Cloud Card Kandungan Gizi 2 Kolom (PK & PB)
    ctx.fillStyle = "#FEFDFB";
    ctx.strokeStyle = "#E2E8F0";
    ctx.lineWidth = 2;
    h.roundRectPath(ctx, 412, 748, 634, 344, 32);
    ctx.fill();
    ctx.stroke();

    ctx.setLineDash([6, 6]);
    ctx.strokeStyle = "#CBD5E1";
    ctx.beginPath();
    ctx.moveTo(729, 770);
    ctx.lineTo(729, 1074);
    ctx.stroke();
    ctx.setLineDash([]);

    [
        { x: 434, label: cfg.pkTitle, akg: cfg.akgPK },
        { x: 750, label: cfg.pbTitle, akg: cfg.akgPB },
    ].forEach((c) => {
        ctx.fillStyle = "#0F172A";
        ctx.font = "700 24px 'Fredoka', 'Poppins', sans-serif";
        ctx.textAlign = "left";
        ctx.fillText(c.label, c.x + 12, 788);

        const keys = ["energi", "protein", "lemak", "karbohidrat", "serat"];
        keys.forEach((k, i) => {
            const ry = 842 + i * 48;
            const field = (cfg.nutritionFields || []).find((f) => f.key === k) || { label: k, unit: "g" };
            ctx.fillStyle = "#F8FAFC";
            ctx.beginPath();
            ctx.arc(c.x + 16, ry, 14, 0, Math.PI * 2);
            ctx.fill();
            h.drawNutritionIcon(ctx, k, c.x + 16, ry);
            ctx.fillStyle = "#0F172A";
            ctx.font = "800 17px 'Poppins', sans-serif";
            ctx.textAlign = "left";
            ctx.fillText(`${field.label}:`, c.x + 36, ry + 2);
            ctx.textAlign = "right";
            ctx.fillText(`${h.formatNumberIndo(c.akg?.[k])} ${field.unit}`, c.x + 286, ry + 2);
        });
    });

    ctx.fillStyle = "#FCE7F3";
    h.roundRectPath(ctx, 560, 1068, 356, 60, 30);
    ctx.fill();
    ctx.fillStyle = "#0F172A";
    ctx.font = "700 28px 'Fredoka', 'Poppins', sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("Kandungan Gizi", 738, 1106);

    // Kapsul Bawah Jumlah Penerima Manfaat
    ctx.fillStyle = "#FEF3C7";
    ctx.strokeStyle = "#FDE047";
    ctx.lineWidth = 4;
    h.roundRectPath(ctx, 186, 1170, 708, 134, 67);
    ctx.fill();
    ctx.stroke();

    ctx.save();
    ctx.translate(290, 1244);
    ctx.scale(0.55, 0.55);
    h.drawKidCharacter(ctx, 0, 0, "boy");
    h.drawKidCharacter(ctx, 120, 0, "girl");
    ctx.restore();

    ctx.fillStyle = "#0F172A";
    ctx.textAlign = "center";
    ctx.font = "800 22px 'Poppins', sans-serif";
    ctx.fillText("Jumlah Penerima Manfaat", 624, 1204);
    ctx.font = "900 54px 'Poppins', sans-serif";
    ctx.fillText(h.formatIntegerIndo(cfg.totalPenerima), 624, 1266);
    ctx.restore();
}

const TEMPLATE_MAP = {
    template_2: drawTemplate2,
    template_3: drawTemplate3,
    template_4: drawTemplate4,
    template_5: drawTemplate5,
    template_6: drawTemplate6,
    template_7: drawTemplate7,
    template_8: drawTemplate8,
    template_9: drawTemplate9,
    template_10: drawTemplate10,
    template_11: drawTemplate11,
    template_12: drawTemplate12,
    template_13: drawTemplate13,
};

export function renderExtraPosterTemplate(ctx, templateId, cfg, loadedImages, helpers) {
    const fn = TEMPLATE_MAP[templateId];
    if (!fn) return false;
    fn(ctx, cfg, loadedImages || {}, helpers);
    return true;
}
