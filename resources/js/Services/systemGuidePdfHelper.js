/**
 * Helper pembuat dokumen PDF A4 Portrait yang rapi untuk kategori Panduan Sistem SIPEGE.
 * Menggunakan sanitasi karakter WinAnsi agar seluruh teks, daftar, dan kotak langkah
 * tercetak presisi tanpa huruf rusak maupun terpotong di tepi halaman.
 */

export function sanitizePdfText(value) {
    if (value === null || value === undefined) return "";
    return String(value)
        .replace(/[\u2018\u2019]/g, "'")
        .replace(/[\u201C\u201D]/g, '"')
        .replace(/[\u2013\u2014]/g, "-")
        .replace(/\u2192/g, "->")
        .replace(/\u2190/g, "<-")
        .replace(/\u00D7/g, "x")
        .replace(/\u2264/g, "<=")
        .replace(/\u2265/g, ">=")
        .replace(/\u2022/g, "-")
        .replace(/[^\x20-\x7E\u00A0-\u00FF\n]/g, "")
        .replace(/[ \t]+/g, " ")
        .trim();
}

export async function generateSystemGuidePdf(doc) {
    const { jsPDF } = await import("jspdf");
    const pdf = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const pageW = pdf.internal.pageSize.getWidth(); // 210 mm
    const pageH = pdf.internal.pageSize.getHeight(); // 297 mm
    const marginX = 15;
    const topStartY = 18;
    const bottomLimitY = pageH - 18;
    const contentW = pageW - marginX * 2; // 180 mm
    const lineH = 4.6;

    let y = 14;

    const addNewPage = () => {
        pdf.addPage();
        y = topStartY;
    };

    const ensureSpace = (neededHeight) => {
        if (y + neededHeight > bottomLimitY) {
            addNewPage();
        }
    };

    // ─── 1. HEADER BANNER DOKUMEN ───────────────────────────────────────────
    const codeText = sanitizePdfText(doc.code || "SYS");
    const catText = sanitizePdfText(doc.category || "Panduan Sistem");
    const titleText = sanitizePdfText(doc.title || doc.short_title || "Panduan Sistem SIPEGE");
    const menuPathText = sanitizePdfText(doc.menu_path ? `Lokasi Menu: ${doc.menu_path}` : "");

    pdf.setFont("helvetica", "bold");
    pdf.setFontSize(13.5);
    const titleLines = pdf.splitTextToSize(titleText, contentW - 10);

    pdf.setFont("helvetica", "normal");
    pdf.setFontSize(8.5);
    const menuLines = menuPathText ? pdf.splitTextToSize(menuPathText, contentW - 10) : [];

    const bannerH = 12 + titleLines.length * 5.6 + (menuLines.length ? menuLines.length * 4.2 + 2 : 0) + 5;

    // Banner background (deep indigo/violet slate)
    pdf.setFillColor(49, 46, 129);
    pdf.roundedRect(marginX, y, contentW, bannerH, 3, 3, "F");

    // Top badges inside banner
    pdf.setFillColor(109, 40, 217);
    pdf.roundedRect(marginX + 5, y + 4.5, 22, 5.5, 1.5, 1.5, "F");
    pdf.setFont("helvetica", "bold");
    pdf.setFontSize(8);
    pdf.setTextColor(255, 255, 255);
    pdf.text(codeText, marginX + 16, y + 8.3, { align: "center" });

    pdf.setFont("helvetica", "bold");
    pdf.setFontSize(8.5);
    pdf.setTextColor(199, 210, 254);
    pdf.text(catText.toUpperCase(), marginX + 30, y + 8.3);

    // Title
    let curY = y + 15.5;
    pdf.setFont("helvetica", "bold");
    pdf.setFontSize(13.5);
    pdf.setTextColor(255, 255, 255);
    pdf.text(titleLines, marginX + 5, curY);
    curY += titleLines.length * 5.6;

    if (menuLines.length > 0) {
        curY += 1;
        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(8.5);
        pdf.setTextColor(224, 231, 255);
        pdf.text(menuLines, marginX + 5, curY);
    }

    y += bannerH + 5;

    // ─── 2. RINGKASAN FITUR ─────────────────────────────────────────────────
    if (doc.overview) {
        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9.5);
        const ovLines = pdf.splitTextToSize(sanitizePdfText(doc.overview), contentW - 10);
        const ovH = ovLines.length * lineH + 8;
        ensureSpace(ovH + 4);

        pdf.setFillColor(248, 250, 252);
        pdf.setDrawColor(226, 232, 240);
        pdf.roundedRect(marginX, y, contentW, ovH, 2.5, 2.5, "FD");

        pdf.setTextColor(51, 65, 85);
        pdf.text(ovLines, marginX + 5, y + 5.8);
        y += ovH + 4.5;
    }

    // ─── 3. HAK AKSES & PRASYARAT ───────────────────────────────────────────
    const roleText = sanitizePdfText(doc.role_access || "Semua Pengguna");
    const prereqs = Array.isArray(doc.prerequisites) ? doc.prerequisites : [];

    pdf.setFont("helvetica", "normal");
    pdf.setFontSize(9);
    const roleLines = pdf.splitTextToSize(roleText, contentW - 10);

    const prereqWrapped = [];
    prereqs.forEach((p) => {
        const lines = pdf.splitTextToSize(`- ${sanitizePdfText(p)}`, contentW - 10);
        prereqWrapped.push(...lines);
    });

    const roleBoxH = 9 + roleLines.length * 4.4;
    ensureSpace(roleBoxH + 4);
    pdf.setFillColor(245, 243, 255);
    pdf.setDrawColor(221, 214, 254);
    pdf.roundedRect(marginX, y, contentW, roleBoxH, 2, 2, "FD");
    pdf.setFont("helvetica", "bold");
    pdf.setFontSize(8);
    pdf.setTextColor(91, 33, 182);
    pdf.text("HAK AKSES PENGGUNA", marginX + 5, y + 5);
    pdf.setFont("helvetica", "normal");
    pdf.setFontSize(9);
    pdf.setTextColor(30, 27, 75);
    pdf.text(roleLines, marginX + 5, y + 9.5);
    y += roleBoxH + 3.5;

    if (prereqWrapped.length > 0) {
        const preBoxH = 9 + prereqWrapped.length * 4.4;
        ensureSpace(preBoxH + 4);
        pdf.setFillColor(248, 250, 252);
        pdf.setDrawColor(226, 232, 240);
        pdf.roundedRect(marginX, y, contentW, preBoxH, 2, 2, "FD");
        pdf.setFont("helvetica", "bold");
        pdf.setFontSize(8);
        pdf.setTextColor(71, 85, 105);
        pdf.text("PRASYARAT SEBELUM PENGISIAN", marginX + 5, y + 5);
        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9);
        pdf.setTextColor(51, 65, 85);
        pdf.text(prereqWrapped, marginX + 5, y + 9.5);
        y += preBoxH + 5.5;
    }

    // ─── 4. LANGKAH-LANGKAH DETAIL PENGGUNAAN & PENGISIAN ───────────────────
    const steps = Array.isArray(doc.steps) ? doc.steps : [];
    if (steps.length > 0) {
        ensureSpace(16);
        pdf.setFont("helvetica", "bold");
        pdf.setFontSize(11);
        pdf.setTextColor(15, 23, 42);
        pdf.text(`TATA CARA & LANGKAH PENGISIAN (${steps.length} LANGKAH)`, marginX, y + 4);
        y += 8;

        steps.forEach((step, idx) => {
            const innerW = contentW - 18; // ruang setelah badge nomor di kiri
            pdf.setFont("helvetica", "bold");
            pdf.setFontSize(10);
            const stLines = pdf.splitTextToSize(sanitizePdfText(step.title || ""), innerW);

            pdf.setFont("helvetica", "normal");
            pdf.setFontSize(9.2);
            const dtLines = pdf.splitTextToSize(sanitizePdfText(step.detail || ""), innerW);

            const subSteps = Array.isArray(step.sub_steps) ? step.sub_steps : [];
            const subStepLinesList = [];
            subSteps.forEach((sub, sIdx) => {
                const letter = String.fromCharCode(97 + (sIdx % 26));
                const lines = pdf.splitTextToSize(`${letter}. ${sanitizePdfText(sub)}`, innerW - 5);
                subStepLinesList.push(...lines);
            });

            const fields = Array.isArray(step.fields) ? step.fields : [];
            const fieldsStr = fields.length > 0
                ? sanitizePdfText(`Komponen / Kolom Terkait: ${fields.join(" | ")}`)
                : "";
            pdf.setFont("helvetica", "bold");
            pdf.setFontSize(8.2);
            const fieldLines = fieldsStr ? pdf.splitTextToSize(fieldsStr, innerW - 4) : [];

            const cardH =
                6 +
                stLines.length * 4.8 +
                1.5 +
                dtLines.length * 4.4 +
                (subStepLinesList.length > 0 ? 2.5 + subStepLinesList.length * 4.3 : 0) +
                (fieldLines.length > 0 ? 3 + fieldLines.length * 4.0 + 3 : 0) +
                4;

            ensureSpace(cardH + 3);

            // Card box
            pdf.setFillColor(255, 255, 255);
            pdf.setDrawColor(203, 213, 225);
            pdf.roundedRect(marginX, y, contentW, cardH, 2.5, 2.5, "FD");

            // Step number pill
            pdf.setFillColor(109, 40, 217);
            pdf.roundedRect(marginX + 4, y + 4, 7.5, 7.5, 1.8, 1.8, "F");
            pdf.setFont("helvetica", "bold");
            pdf.setFontSize(9.5);
            pdf.setTextColor(255, 255, 255);
            pdf.text(String(idx + 1), marginX + 7.75, y + 9.1, { align: "center" });

            // Title
            let sy = y + 7.5;
            pdf.setFont("helvetica", "bold");
            pdf.setFontSize(10);
            pdf.setTextColor(15, 23, 42);
            pdf.text(stLines, marginX + 14.5, sy);
            sy += stLines.length * 4.8 + 1;

            // Detail
            pdf.setFont("helvetica", "normal");
            pdf.setFontSize(9.2);
            pdf.setTextColor(51, 65, 85);
            pdf.text(dtLines, marginX + 14.5, sy);
            sy += dtLines.length * 4.4;

            // Sub-steps
            if (subStepLinesList.length > 0) {
                sy += 2;
                pdf.setFont("helvetica", "normal");
                pdf.setFontSize(8.9);
                pdf.setTextColor(30, 41, 59);
                pdf.text(subStepLinesList, marginX + 17.5, sy);
                sy += subStepLinesList.length * 4.3;
            }

            // Fields box inside step
            if (fieldLines.length > 0) {
                sy += 2.5;
                const fBoxH = fieldLines.length * 4.0 + 3.5;
                pdf.setFillColor(241, 245, 249);
                pdf.setDrawColor(226, 232, 240);
                pdf.roundedRect(marginX + 14.5, sy, innerW, fBoxH, 1.5, 1.5, "FD");
                pdf.setFont("helvetica", "bold");
                pdf.setFontSize(8.2);
                pdf.setTextColor(71, 85, 105);
                pdf.text(fieldLines, marginX + 16.5, sy + 4.3);
            }

            y += cardH + 3.5;
        });
    }

    // ─── 5. KETENTUAN PENTING & VALIDASI ────────────────────────────────────
    const rules = Array.isArray(doc.rules) ? doc.rules : [];
    if (rules.length > 0) {
        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9);
        const rLinesAll = [];
        rules.forEach((r) => {
            const lines = pdf.splitTextToSize(`- ${sanitizePdfText(r)}`, contentW - 10);
            rLinesAll.push(...lines);
        });
        const rulesH = 11 + rLinesAll.length * 4.5 + 3;
        ensureSpace(rulesH + 4);

        pdf.setFillColor(255, 251, 235);
        pdf.setDrawColor(253, 230, 138);
        pdf.roundedRect(marginX, y, contentW, rulesH, 2.5, 2.5, "FD");

        pdf.setFont("helvetica", "bold");
        pdf.setFontSize(9.5);
        pdf.setTextColor(146, 64, 14);
        pdf.text("KETENTUAN PENTING & VALIDASI SISTEM", marginX + 5, y + 6.2);

        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9);
        pdf.setTextColor(120, 53, 15);
        pdf.text(rLinesAll, marginX + 5, y + 11.5);
        y += rulesH + 4;
    }

    // ─── 6. OUTPUT FITUR ────────────────────────────────────────────────────
    if (doc.outputs) {
        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9.2);
        const outLines = pdf.splitTextToSize(sanitizePdfText(doc.outputs), contentW - 10);
        const outH = 11 + outLines.length * 4.5 + 3;
        ensureSpace(outH + 4);

        pdf.setFillColor(236, 253, 245);
        pdf.setDrawColor(167, 243, 208);
        pdf.roundedRect(marginX, y, contentW, outH, 2.5, 2.5, "FD");

        pdf.setFont("helvetica", "bold");
        pdf.setFontSize(9.5);
        pdf.setTextColor(6, 95, 70);
        pdf.text("HASIL / OUTPUT YANG DIHASILKAN", marginX + 5, y + 6.2);

        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(9.2);
        pdf.setTextColor(6, 78, 59);
        pdf.text(outLines, marginX + 5, y + 11.5);
        y += outH + 4;
    }

    // ─── 7. RUNNING FOOTER & NOMOR HALAMAN DI SETIAP HALAMAN ────────────────
    const totalPages = pdf.getNumberOfPages();
    for (let i = 1; i <= totalPages; i++) {
        pdf.setPage(i);
        pdf.setDrawColor(226, 232, 240);
        pdf.line(marginX, pageH - 13, pageW - marginX, pageH - 13);

        pdf.setFont("helvetica", "normal");
        pdf.setFontSize(8);
        pdf.setTextColor(100, 116, 139);
        pdf.text(
            sanitizePdfText(`SIPEGE - Panduan Sistem Resmi (${codeText})`),
            marginX,
            pageH - 8.5,
        );
        pdf.text(
            `Halaman ${i} dari ${totalPages}`,
            pageW - marginX,
            pageH - 8.5,
            { align: "right" },
        );
    }

    const safeName = sanitizePdfText(doc.filename || `${codeText} - Panduan Sistem.pdf`)
        .replace(/[\\/:*?"<>|]/g, "-");
    pdf.save(safeName);
}
