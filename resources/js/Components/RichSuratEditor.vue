<script setup>
import { ref, watch, onMounted, nextTick, computed } from "vue";
import {
    Bold,
    Italic,
    Underline,
    Strikethrough,
    Subscript,
    Superscript,
    AlignLeft,
    AlignCenter,
    AlignRight,
    AlignJustify,
    List,
    ListOrdered,
    IndentIncrease,
    IndentDecrease,
    Undo2,
    Redo2,
    Table,
    RemoveFormatting,
    Maximize2,
    Minimize2,
    Highlighter,
    Palette,
    Search,
    ImagePlus,
    FileSignature,
    X,
    Check,
    Copy,
    Scissors,
    ClipboardPaste,
    ZoomIn,
    ZoomOut,
    Printer,
    Calendar,
    Hash,
    Omega,
    Split,
    Minus,
    Trash2,
    ArrowUpToLine,
    ArrowDownToLine,
    ArrowLeftToLine,
    ArrowRightToLine,
    PaintBucket,
    FileText,
    Ruler,
} from "lucide-vue-next";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { getResolvedLogoUrl } from "@/Services/unitLogoResolver";

const props = defineProps({
    modelValue: { type: String, default: "" },
    kopConfig: { type: Object, default: null },
    unitSppg: { type: Object, default: null },
    pejabatSppg: { type: Object, default: () => ({}) },
    showKop: { type: Boolean, default: true },
    marginMm: { type: Number, default: 20 },
    paperSize: { type: String, default: "a4" }, // 'a4' | 'f4'
    pageNumberMode: { type: String, default: "none" }, // 'none' | 'bottom_center' | 'bottom_right'
    kopOverride: { type: Object, default: null },
    placeholder: {
        type: String,
        default: "Mulai mengetik dokumen surat seperti di Microsoft Word...",
    },
});

const emit = defineEmits([
    "update:modelValue",
    "update:showKop",
    "update:marginMm",
    "update:paperSize",
    "update:pageNumberMode",
    "update:kopOverride",
    "downloadPdf",
]);

const editorRef = ref(null);
const ribbonTab = ref("home"); // 'home' | 'insert' | 'layout' | 'view'
const isFullscreen = ref(false);
const showRuler = ref(true);
const zoomPercent = ref(100);

// Popovers & Bars
const showFindBar = ref(false);
const showTableGrid = ref(false);
const showSymbolGrid = ref(false);
const showColorPalette = ref(false);
const showHighlightPalette = ref(false);
const showKopEditorModal = ref(false);

// Visual 8x6 table grid state
const hoverTableRow = ref(3);
const hoverTableCol = ref(4);
const tableBorderMode = ref(true);

// Contextual selection tracking
const activeTableCell = ref(null);
const activeImageEl = ref(null);
const activeLineHeight = ref("1.5");
const findQuery = ref("");
const replaceQuery = ref("");
const findFeedback = ref("");
const wordCount = ref(0);
const charCount = ref(0);

// Local Kop Override draft
const localKopDraft = ref({
    nama_instansi_1: "",
    nama_instansi_2: "",
    alamat_lengkap: "",
    kontak: "",
});

let skipNextPropWatch = false;

const activeKop = computed(() => getActiveKopConfig(props.kopConfig || props.unitSppg));
const displayKop = computed(() => ({
    nama_instansi_1:
        props.kopOverride?.nama_instansi_1 ||
        activeKop.value?.nama_instansi_1 ||
        props.unitSppg?.nama ||
        "SATUAN PELAYANAN PEMENUHAN GIZI",
    nama_instansi_2:
        props.kopOverride?.nama_instansi_2 !== undefined
            ? props.kopOverride.nama_instansi_2
            : activeKop.value?.nama_instansi_2 || "",
    alamat_lengkap:
        props.kopOverride?.alamat_lengkap !== undefined
            ? props.kopOverride.alamat_lengkap
            : activeKop.value?.alamat_lengkap || "",
    kontak:
        props.kopOverride?.kontak !== undefined
            ? props.kopOverride.kontak
            : defaultKontakLine.value,
}));

const defaultKontakLine = computed(() => {
    const c = activeKop.value || {};
    const parts = [];
    if (c.email) parts.push(`E-mail: ${c.email}`);
    if (c.telepon) parts.push(`Telp: ${c.telepon}`);
    if (c.whatsapp && c.whatsapp !== c.telepon) parts.push(`WA: ${c.whatsapp}`);
    if (c.website) parts.push(`Web: ${c.website}`);
    return parts.join(" | ");
});

const logoKiriUrl = computed(
    () => activeKop.value?.logo_kiri_url || getResolvedLogoUrl("kop_kiri"),
);
const logoKananUrl = computed(
    () => activeKop.value?.logo_kanan_url || getResolvedLogoUrl("kop_kanan"),
);
const showLogoKiri = computed(() =>
    ["dual", "kiri"].includes(activeKop.value?.layout_logo || "dual"),
);
const showLogoKanan = computed(
    () => (activeKop.value?.layout_logo || "dual") === "dual",
);

const textSwatches = [
    "#0f172a",
    "#334155",
    "#1d4ed8",
    "#0369a1",
    "#047857",
    "#b91c1c",
    "#b45309",
    "#7e22ce",
];
const highlightSwatches = [
    "transparent",
    "#fef08a",
    "#bbf7d0",
    "#bae6fd",
    "#fbcfe8",
    "#fed7aa",
    "#e2e8f0",
];
const cellBgSwatches = [
    { label: "Polos", val: "transparent" },
    { label: "Abu Muda", val: "#f1f5f9" },
    { label: "Biru Muda", val: "#e0f2fe" },
    { label: "Hijau Muda", val: "#dcfce7" },
    { label: "Kuning Muda", val: "#fef9c3" },
    { label: "Gelap", val: "#0f172a" },
];
const specialSymbols = [
    "°", "±", "×", "÷", "≤", "≥", "≠", "≈", "✓", "+", "-", "*",
    "•", "o", "#", ">", "<", "=", "~", "(c)", "(r)", "(tm)", "§", "¶",
    "Rp", "1/2", "1/4", "3/4", "^2", "^3", "EUR", "GBP",
];

const paperWidthPx = computed(() => (props.paperSize === "f4" ? 813 : 794));
const paperHeightPx = computed(() => (props.paperSize === "f4" ? 1247 : 1123));
const rulerMarks = computed(() => {
    const paperW = props.paperSize === "f4" ? 215 : 210;
    const printableCm = Math.max(8, Math.floor((paperW - Number(props.marginMm || 20) * 2) / 10));
    return Array.from({ length: printableCm + 1 }, (_, i) => i);
});

function sanitizeHtml(rawHtml) {
    if (!rawHtml) return "";
    const parser = new DOMParser();
    const doc = parser.parseFromString(String(rawHtml), "text/html");
    doc.querySelectorAll("script, style, iframe, object, embed, link, meta").forEach((el) => el.remove());
    doc.body.querySelectorAll("*").forEach((el) => {
        Array.from(el.attributes).forEach((attr) => {
            const name = attr.name.toLowerCase();
            if (name.startsWith("on") || name === "srcdoc") {
                el.removeAttribute(attr.name);
            }
        });
    });
    return doc.body.innerHTML;
}

function updateStats() {
    if (!editorRef.value) return;
    const text = (editorRef.value.innerText || "").replace(/\s+/g, " ").trim();
    charCount.value = text.length;
    wordCount.value = text ? text.split(" ").filter(Boolean).length : 0;
}

function setEditorHtml(html) {
    if (!editorRef.value) return;
    const clean = sanitizeHtml(html);
    if (editorRef.value.innerHTML !== clean) {
        editorRef.value.innerHTML = clean;
        updateStats();
    }
}

onMounted(() => {
    setEditorHtml(props.modelValue);
    updateStats();
});

watch(
    () => props.modelValue,
    (newVal) => {
        if (skipNextPropWatch) {
            skipNextPropWatch = false;
            return;
        }
        nextTick(() => setEditorHtml(newVal));
    },
);

function emitCurrentHtml() {
    if (!editorRef.value) return;
    updateStats();
    skipNextPropWatch = true;
    emit("update:modelValue", editorRef.value.innerHTML);
}

function execCmd(command, value = null) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    document.execCommand(command, false, value);
    emitCurrentHtml();
}

function handleEditorClick(e) {
    const img = e.target?.closest?.("img");
    if (img && editorRef.value?.contains(img)) {
        activeImageEl.value = img;
    } else {
        activeImageEl.value = null;
    }
    trackActiveSelection();
}

function trackActiveSelection() {
    const sel = window.getSelection();
    if (!sel || !sel.anchorNode || !editorRef.value?.contains(sel.anchorNode)) {
        activeTableCell.value = null;
        return;
    }
    const el = sel.anchorNode.nodeType === Node.ELEMENT_NODE ? sel.anchorNode : sel.anchorNode.parentElement;
    activeTableCell.value = el?.closest("td, th") || null;
}

function handleKeyDown(e) {
    // Tab key inside table moves to next cell or indents inside paragraph
    if (e.key === "Tab") {
        if (activeTableCell.value) {
            e.preventDefault();
            const table = activeTableCell.value.closest("table");
            const cells = Array.from(table?.querySelectorAll("td, th") || []);
            const idx = cells.indexOf(activeTableCell.value);
            const target = e.shiftKey ? cells[idx - 1] : cells[idx + 1];
            if (target) {
                const range = document.createRange();
                range.selectNodeContents(target);
                range.collapse(false);
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
                activeTableCell.value = target;
            }
        } else {
            e.preventDefault();
            execCmd(e.shiftKey ? "outdent" : "indent");
        }
    }
}

function applyBlockStyle(tag) {
    if (!tag) return;
    execCmd("formatBlock", tag);
}

function applyWordPresetStyle(preset) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    if (preset === "normal") {
        execCmd("formatBlock", "P");
        applyInlineStyleToSelection("fontSize", "11pt");
    } else if (preset === "title") {
        execCmd("formatBlock", "H1");
        execCmd("justifyCenter");
    } else if (preset === "subtitle") {
        execCmd("formatBlock", "H2");
    } else if (preset === "heading") {
        execCmd("formatBlock", "H3");
    } else if (preset === "quote") {
        execCmd("formatBlock", "BLOCKQUOTE");
    }
}

function applyInlineStyleToSelection(styleKey, styleVal) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    const sel = window.getSelection();
    if (!sel || sel.rangeCount === 0) return;

    const range = sel.getRangeAt(0);
    if (range.collapsed) {
        const block = (sel.anchorNode?.nodeType === 1 ? sel.anchorNode : sel.anchorNode?.parentElement)?.closest("p, div, li, h1, h2, h3, td, th");
        if (block && editorRef.value.contains(block)) {
            block.style[styleKey] = styleVal;
            emitCurrentHtml();
        }
        return;
    }

    const span = document.createElement("span");
    span.style[styleKey] = styleVal;
    try {
        span.appendChild(range.extractContents());
        range.insertNode(span);
        sel.removeAllRanges();
        const newRange = document.createRange();
        newRange.selectNodeContents(span);
        sel.addRange(newRange);
    } catch {
        // Fallback
    }
    emitCurrentHtml();
}

function handleFontFamilyChange(e) {
    const val = e.target.value;
    if (!val) return;
    applyInlineStyleToSelection("fontFamily", val);
    e.target.value = "";
}

function handleFontSizeChange(e) {
    const val = e.target.value;
    if (!val) return;
    applyInlineStyleToSelection("fontSize", val);
    e.target.value = "";
}

function bumpFontSize(delta) {
    const sel = window.getSelection();
    const node = sel?.anchorNode;
    const el = node?.nodeType === 1 ? node : node?.parentElement;
    const curPx = el ? parseFloat(window.getComputedStyle(el).fontSize || "14") : 14;
    const curPt = Math.round(curPx * 0.75);
    const nextPt = Math.min(28, Math.max(8, curPt + delta));
    applyInlineStyleToSelection("fontSize", `${nextPt}pt`);
}

function applyLineHeight(lh) {
    activeLineHeight.value = lh;
    if (!editorRef.value) return;
    const sel = window.getSelection();
    const node = sel?.anchorNode;
    const block = (node?.nodeType === 1 ? node : node?.parentElement)?.closest("p, div, li, td, th");
    if (block && editorRef.value.contains(block)) {
        block.style.lineHeight = lh;
        emitCurrentHtml();
    } else {
        editorRef.value.style.lineHeight = lh;
    }
}

function toggleOrderedListType(typeChar) {
    execCmd("insertOrderedList");
    nextTick(() => {
        const sel = window.getSelection();
        const ol = (sel?.anchorNode?.nodeType === 1 ? sel.anchorNode : sel?.anchorNode?.parentElement)?.closest("ol");
        if (ol) {
            ol.setAttribute("type", typeChar);
            emitCurrentHtml();
        }
    });
}

function applyTextColor(hex) {
    execCmd("foreColor", hex);
    showColorPalette.value = false;
}

function applyHighlightColor(hex) {
    execCmd("hiliteColor", hex);
    showHighlightPalette.value = false;
}

function applyTextCase(mode) {
    const sel = window.getSelection();
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) return;
    const txt = sel.toString();
    let out = txt;
    if (mode === "upper") out = txt.toUpperCase();
    else if (mode === "lower") out = txt.toLowerCase();
    else if (mode === "title") out = txt.toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase());
    document.execCommand("insertText", false, out);
    emitCurrentHtml();
}

function insertTableFromGrid(rows, cols) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    const bordered = tableBorderMode.value;
    const borderAttr = bordered
        ? 'border="1" style="width:100%;border-collapse:collapse;margin:8px 0;"'
        : 'style="width:100%;border-collapse:collapse;margin:6px 0;"';
    const cellStyle = bordered
        ? 'style="border:1px solid #475569;padding:5px 8px;vertical-align:top;"'
        : 'style="padding:3px 6px;vertical-align:top;"';

    let htmlRows = "";
    for (let r = 0; r < rows; r++) {
        const isHead = bordered && r === 0;
        let cells = "";
        for (let c = 0; c < cols; c++) {
            cells += isHead
                ? `<th ${cellStyle}>Kolom ${c + 1}</th>`
                : `<td ${cellStyle}>&nbsp;</td>`;
        }
        htmlRows += `<tr${isHead ? ' style="background:#f1f5f9;font-weight:bold;"' : ""}>${cells}</tr>`;
    }

    document.execCommand("insertHTML", false, `<table ${borderAttr}><tbody>${htmlRows}</tbody></table><p><br></p>`);
    showTableGrid.value = false;
    emitCurrentHtml();
}

function modifyActiveTable(action, extra = null) {
    const cell = activeTableCell.value;
    if (!cell) return;
    const row = cell.closest("tr");
    const table = cell.closest("table");
    if (!row || !table) return;

    const colIndex = Array.from(row.children).indexOf(cell);
    const isBordered = table.getAttribute("border") === "1" || String(table.outerHTML).includes("border:1px solid");
    const cellStyle = isBordered
        ? "border:1px solid #475569;padding:5px 8px;vertical-align:top;"
        : "padding:3px 6px;vertical-align:top;";

    if (action === "addRowBelow" || action === "addRowAbove") {
        const newRow = document.createElement("tr");
        for (let i = 0; i < row.children.length; i++) {
            const td = document.createElement("td");
            td.setAttribute("style", cellStyle);
            td.innerHTML = "&nbsp;";
            newRow.appendChild(td);
        }
        if (action === "addRowBelow") row.after(newRow);
        else row.before(newRow);
    } else if (action === "deleteRow") {
        if (table.querySelectorAll("tr").length <= 1) table.remove();
        else row.remove();
        activeTableCell.value = null;
    } else if (action === "addColRight" || action === "addColLeft") {
        table.querySelectorAll("tr").forEach((tr, rIdx) => {
            const targetCell = tr.children[colIndex] || tr.lastElementChild;
            const newCell = document.createElement(isBordered && rIdx === 0 && tr.querySelector("th") ? "th" : "td");
            newCell.setAttribute("style", cellStyle);
            newCell.innerHTML = "&nbsp;";
            if (targetCell) {
                if (action === "addColRight") targetCell.after(newCell);
                else targetCell.before(newCell);
            }
        });
    } else if (action === "deleteCol") {
        if (row.children.length <= 1) {
            table.remove();
        } else {
            table.querySelectorAll("tr").forEach((tr) => {
                if (tr.children[colIndex]) tr.children[colIndex].remove();
            });
        }
        activeTableCell.value = null;
    } else if (action === "toggleBorder") {
        const nextBorder = !isBordered;
        if (nextBorder) {
            table.setAttribute("border", "1");
            table.style.borderCollapse = "collapse";
        } else {
            table.removeAttribute("border");
        }
        table.querySelectorAll("td, th").forEach((c) => {
            c.style.border = nextBorder ? "1px solid #475569" : "none";
            c.style.padding = nextBorder ? "5px 8px" : "3px 6px";
        });
    } else if (action === "shadeCell" && extra) {
        cell.style.backgroundColor = extra === "transparent" ? "" : extra;
        if (extra === "#0f172a") cell.style.color = "#ffffff";
        else if (cell.style.color === "rgb(255, 255, 255)") cell.style.color = "";
    } else if (action === "alignCell" && extra) {
        cell.style.textAlign = extra;
    } else if (action === "deleteTable") {
        table.remove();
        activeTableCell.value = null;
    }

    emitCurrentHtml();
}

function modifyActiveImage(action, val = null) {
    const img = activeImageEl.value;
    if (!img) return;
    if (action === "width") {
        img.style.width = `${val}px`;
        img.style.maxWidth = "100%";
        img.style.height = "auto";
    } else if (action === "align") {
        const p = img.closest("p, div");
        if (p && editorRef.value?.contains(p)) p.style.textAlign = val;
    } else if (action === "delete") {
        img.remove();
        activeImageEl.value = null;
    }
    emitCurrentHtml();
}

function insertQuickBlock(type) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    const namaUnit = displayKop.value.nama_unit || props.unitSppg?.nama || "SPPG";
    const kota = activeKop.value?.kabupaten || props.unitSppg?.kabupaten || "Lokasi";
    const kepala = props.pejabatSppg?.kepala_sppg || "Kepala SPPG";
    const nipKepala = String(props.pejabatSppg?.kepala_sppg_nip || "").trim();
    const nipLineHtml = nipKepala ? `<div>NIP. ${nipKepala}</div>` : "";

    let html = "";
    if (type === "metadata") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin:4px 0 10px 0;">
                <tbody>
                    <tr><td style="width:92px;padding:1px 0;">Nomor</td><td style="width:14px;padding:1px 0;">:</td><td style="padding:1px 0;">...</td></tr>
                    <tr><td style="width:92px;padding:1px 0;">Sifat</td><td style="width:14px;padding:1px 0;">:</td><td style="padding:1px 0;">Biasa</td></tr>
                    <tr><td style="width:92px;padding:1px 0;">Lampiran</td><td style="width:14px;padding:1px 0;">:</td><td style="padding:1px 0;">-</td></tr>
                    <tr><td style="width:92px;padding:1px 0;">Hal</td><td style="width:14px;padding:1px 0;">:</td><td style="padding:1px 0;"><strong>...</strong></td></tr>
                </tbody>
            </table><p><br></p>
        `;
    } else if (type === "kepada") {
        html = `<p>Kepada Yth.<br><strong>Bapak/Ibu Penerima Surat</strong><br>Di - Tempat</p><p><br></p>`;
    } else if (type === "rincian") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin:6px 0 8px 16px;">
                <tbody>
                    <tr><td style="width:140px;padding:2px 4px;">Hari / Tanggal</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;"><strong>...</strong></td></tr>
                    <tr><td style="width:140px;padding:2px 4px;">Waktu</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;">09.00 WITA - Selesai</td></tr>
                    <tr><td style="width:140px;padding:2px 4px;">Tempat</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;">Kantor ${namaUnit}</td></tr>
                </tbody>
            </table><p><br></p>
        `;
    } else if (type === "ttd_tunggal") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin-top:10px;">
                <tbody>
                    <tr>
                        <td style="width:52%;"></td>
                        <td style="width:48%;text-align:center;vertical-align:top;">
                            <div>${kota}, .........................</div>
                            <div><strong>Kepala SPPG,</strong></div>
                            <div style="height:48px;"></div>
                            <div><strong><u>( ${kepala} )</u></strong></div>
                            ${nipLineHtml}
                        </td>
                    </tr>
                </tbody>
            </table><p><br></p>
        `;
    } else if (type === "ttd_ganda") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin-top:10px;">
                <tbody>
                    <tr>
                        <td style="width:50%;text-align:center;vertical-align:top;">
                            <div>Mengetahui,</div>
                            <div><strong>Kepala SPPG,</strong></div>
                            <div style="height:48px;"></div>
                            <div><strong><u>( ${kepala} )</u></strong></div>
                            ${nipLineHtml}
                        </td>
                        <td style="width:50%;text-align:center;vertical-align:top;">
                            <div>${kota}, .........................</div>
                            <div><strong>Pembuat / Petugas,</strong></div>
                            <div style="height:48px;"></div>
                            <div><strong><u>( ...................................... )</u></strong></div>
                        </td>
                    </tr>
                </tbody>
            </table><p><br></p>
        `;
    } else if (type === "tembusan") {
        html = `<p><strong>Tembusan disampaikan kepada Yth.:</strong></p><ol><li>Arsip</li></ol>`;
    } else if (type === "kotak_info") {
        html = `<blockquote style="border-left:3px solid #3b82f6;background:#eff6ff;padding:8px 12px;margin:8px 0;"><strong>Catatan Penting:</strong><br>Tuliskan informasi khusus di sini.</blockquote><p><br></p>`;
    } else if (type === "hr") {
        html = `<hr style="border:none;border-top:1px solid #64748b;margin:10px 0;"><p><br></p>`;
    } else if (type === "page_break") {
        html = `<div data-page-break="true" contenteditable="false" style="border-top:2px dashed #6366f1;margin:14px 0;padding-top:2px;text-align:center;font-size:10px;color:#4f46e5;font-family:sans-serif;">--- Batas Halaman Baru (PDF Page Break) ---</div><p><br></p>`;
    } else if (type === "today_date") {
        const months = ["Januari","Februari","Maret","April","Mei","Juni","Juli","Agustus","September","Oktober","November","Desember"];
        const now = new Date();
        html = `${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;
    }

    if (html) {
        document.execCommand("insertHTML", false, html);
        emitCurrentHtml();
    }
}

function insertSymbol(sym) {
    execCmd("insertText", sym);
    showSymbolGrid.value = false;
}

function handleInsertImage(event) {
    const file = event.target?.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = new Image();
        img.onload = () => {
            const maxW = 540;
            const scale = img.width > maxW ? maxW / img.width : 1;
            const canvas = document.createElement("canvas");
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
            const dataUrl = canvas.toDataURL("image/png");
            editorRef.value?.focus();
            document.execCommand(
                "insertHTML",
                false,
                `<p><img src="${dataUrl}" style="width:220px;max-width:100%;height:auto;display:inline-block;" /></p>`,
            );
            emitCurrentHtml();
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
    event.target.value = "";
}

async function copySelection() {
    const sel = window.getSelection();
    if (!sel || sel.isCollapsed) return;
    try {
        await navigator.clipboard.writeText(sel.toString());
    } catch {
        document.execCommand("copy");
    }
}

async function pastePlainText() {
    try {
        const txt = await navigator.clipboard.readText();
        if (txt) {
            editorRef.value?.focus();
            document.execCommand("insertText", false, txt);
            emitCurrentHtml();
        }
    } catch {
        // Browser membutuhkan Ctrl+V bila izin clipboard ditolak
    }
}

function selectAllContent() {
    if (!editorRef.value) return;
    editorRef.value.focus();
    const range = document.createRange();
    range.selectNodeContents(editorRef.value);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
}

function runReplaceAll() {
    if (!editorRef.value || !findQuery.value) return;
    const needle = findQuery.value;
    let count = 0;
    const walker = document.createTreeWalker(editorRef.value, NodeFilter.SHOW_TEXT, null);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);

    nodes.forEach((n) => {
        if (n.nodeValue && n.nodeValue.includes(needle)) {
            count += n.nodeValue.split(needle).length - 1;
            n.nodeValue = n.nodeValue.split(needle).join(replaceQuery.value ?? "");
        }
    });

    findFeedback.value = count > 0 ? `${count} teks diganti` : "Teks tidak ditemukan";
    if (count > 0) emitCurrentHtml();
}

function handlePaste(e) {
    const html = e.clipboardData?.getData("text/html");
    const text = e.clipboardData?.getData("text/plain");
    if (html) {
        e.preventDefault();
        document.execCommand("insertHTML", false, sanitizeHtml(html));
        emitCurrentHtml();
    } else if (text) {
        e.preventDefault();
        document.execCommand("insertText", false, text);
        emitCurrentHtml();
    }
}

function openKopEditor() {
    localKopDraft.value = {
        nama_instansi_1: displayKop.value.nama_instansi_1,
        nama_instansi_2: displayKop.value.nama_instansi_2,
        alamat_lengkap: displayKop.value.alamat_lengkap,
        kontak: displayKop.value.kontak,
    };
    showKopEditorModal.value = true;
}

function saveKopOverride() {
    emit("update:kopOverride", { ...localKopDraft.value });
    showKopEditorModal.value = false;
}

function resetKopOverride() {
    emit("update:kopOverride", null);
    showKopEditorModal.value = false;
}

function toggleFullscreen() {
    emitCurrentHtml();
    isFullscreen.value = !isFullscreen.value;
    nextTick(() => {
        setEditorHtml(props.modelValue);
    });
}

function syncMetaField(metaKey, newVal) {
    if (!editorRef.value) return false;
    const nodes = editorRef.value.querySelectorAll(`[data-meta="${metaKey}"]`);
    if (!nodes.length) return false;
    nodes.forEach((n) => {
        n.textContent = newVal;
    });
    emitCurrentHtml();
    return true;
}

function insertHtmlSnippet(htmlSnippet) {
    if (!editorRef.value) return;
    editorRef.value.focus();
    document.execCommand("insertHTML", false, htmlSnippet);
    emitCurrentHtml();
}

defineExpose({
    syncMetaField,
    insertHtmlSnippet,
});
</script>

<template>
    <Teleport to="body" :disabled="!isFullscreen">
        <div
            :class="[
                'flex flex-col bg-slate-100 overflow-hidden transition-all',
                isFullscreen
                    ? 'fixed inset-0 z-[10010] rounded-none border-0 shadow-none'
                    : 'rounded-2xl border border-slate-300 shadow-sm',
            ]"
        >
        <!-- WORD-STYLE RIBBON NAVIGATION TABS -->
        <div class="bg-[#1e3a8a] text-white px-2.5 pt-1.5 flex items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex items-center gap-0.5 overflow-x-auto">
                <button
                    v-for="tab in [
                        { id: 'home', label: 'Beranda' },
                        { id: 'insert', label: 'Sisipkan' },
                        { id: 'layout', label: 'Tata Letak' },
                        { id: 'view', label: 'Tampilan' },
                    ]"
                    :key="tab.id"
                    type="button"
                    @click="
                        ribbonTab = tab.id;
                        showTableGrid = false;
                        showSymbolGrid = false;
                        showColorPalette = false;
                        showHighlightPalette = false;
                    "
                    :class="[
                        'px-3.5 py-1.5 text-xs font-bold rounded-t-lg transition-colors whitespace-nowrap cursor-pointer',
                        ribbonTab === tab.id
                            ? 'bg-white text-slate-900'
                            : 'text-blue-100 hover:bg-white/15',
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div class="flex items-center gap-1 pb-1 shrink-0">
                <button
                    type="button"
                    aria-label="Urungkan"
                    @click="execCmd('undo')"
                    title="Urungkan (Ctrl+Z)"
                    class="p-1.5 rounded-lg text-blue-100 hover:bg-white/15 cursor-pointer"
                >
                    <Undo2 class="w-3.5 h-3.5" />
                </button>
                <button
                    type="button"
                    aria-label="Ulangi"
                    @click="execCmd('redo')"
                    title="Ulangi (Ctrl+Y)"
                    class="p-1.5 rounded-lg text-blue-100 hover:bg-white/15 cursor-pointer"
                >
                    <Redo2 class="w-3.5 h-3.5" />
                </button>
                <button
                    type="button"
                    @click="toggleFullscreen"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-[11px] font-bold cursor-pointer"
                >
                    <Minimize2 v-if="isFullscreen" class="w-3.5 h-3.5" />
                    <Maximize2 v-else class="w-3.5 h-3.5" />
                    <span class="hidden sm:inline">{{ isFullscreen ? "Tutup Penuh" : "Layar Penuh" }}</span>
                </button>
            </div>
        </div>

        <!-- WORD RIBBON TOOLBAR PANEL -->
        <div class="relative bg-white border-b border-slate-200 px-2.5 py-2 shrink-0">
            <!-- TAB 1: BERANDA (HOME) -->
            <div v-if="ribbonTab === 'home'" class="flex flex-wrap items-center gap-1.5">
                <!-- Clipboard -->
                <div class="flex items-center gap-0.5 pr-2 border-r border-slate-200">
                    <button type="button" aria-label="Salin teks terpilih" @click="copySelection" title="Salin Teks Terpilih" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Copy class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Potong teks" @click="execCmd('cut')" title="Potong (Cut)" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Scissors class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Tempel teks bersih" @click="pastePlainText" title="Tempel Teks Bersih" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <ClipboardPaste class="w-3.5 h-3.5" />
                    </button>
                </div>

                <!-- Font Group -->
                <div class="flex flex-wrap items-center gap-1 pr-2 border-r border-slate-200">
                    <select aria-label="Jenis Font" @change="handleFontFamilyChange" title="Jenis Font" class="h-7 py-0 pl-2 pr-5 rounded-lg border-slate-200 text-[11px] font-semibold text-slate-700 bg-slate-50">
                        <option value="">Font</option>
                        <option value="'Times New Roman', Times, serif">Times New Roman</option>
                        <option value="Arial, Helvetica, sans-serif">Arial / Sans</option>
                        <option value="Georgia, serif">Georgia</option>
                        <option value="'Courier New', Courier, monospace">Courier New</option>
                    </select>

                    <select aria-label="Ukuran Huruf" @change="handleFontSizeChange" title="Ukuran Huruf" class="h-7 py-0 pl-2 pr-5 rounded-lg border-slate-200 text-[11px] font-semibold text-slate-700 bg-slate-50">
                        <option value="">Pt</option>
                        <option value="8pt">8 pt</option>
                        <option value="9pt">9 pt</option>
                        <option value="10pt">10 pt</option>
                        <option value="11pt">11 pt</option>
                        <option value="12pt">12 pt</option>
                        <option value="14pt">14 pt</option>
                        <option value="16pt">16 pt</option>
                        <option value="18pt">18 pt</option>
                        <option value="22pt">22 pt</option>
                    </select>

                    <button type="button" @click="bumpFontSize(1)" title="Perbesar Huruf" class="px-1.5 py-1 rounded-lg text-[11px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">
                        A+
                    </button>
                    <button type="button" @click="bumpFontSize(-1)" title="Perkecil Huruf" class="px-1.5 py-1 rounded-lg text-[11px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">
                        A-
                    </button>

                    <button type="button" aria-label="Tebal" @click="execCmd('bold')" title="Tebal (Ctrl+B)" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Bold class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Miring" @click="execCmd('italic')" title="Miring (Ctrl+I)" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Italic class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Garis bawah" @click="execCmd('underline')" title="Garis Bawah (Ctrl+U)" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Underline class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Coret" @click="execCmd('strikeThrough')" title="Coret" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Strikethrough class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Subscript" @click="execCmd('subscript')" title="Subscript" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Subscript class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Superscript" @click="execCmd('superscript')" title="Superscript" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Superscript class="w-3.5 h-3.5" />
                    </button>

                    <!-- Text Color -->
                    <div class="relative">
                        <button
                            type="button"
                            aria-label="Warna huruf"
                            @click="showColorPalette = !showColorPalette; showHighlightPalette = false;"
                            title="Warna Huruf"
                            class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <Palette class="w-3.5 h-3.5" />
                        </button>
                        <div
                            v-if="showColorPalette"
                            class="absolute left-0 top-9 z-30 p-2 rounded-xl bg-white border border-slate-200 shadow-lg flex items-center gap-1"
                        >
                            <button
                                v-for="c in textSwatches"
                                :key="c"
                                type="button"
                                :aria-label="'Pilih warna ' + c"
                                @click="applyTextColor(c)"
                                :style="{ backgroundColor: c }"
                                class="w-5 h-5 rounded-md border border-slate-300 cursor-pointer"
                            ></button>
                            <input type="color" aria-label="Pilih warna kustom" @input="applyTextColor($event.target.value)" class="w-6 h-6 p-0 border-0 cursor-pointer" />
                        </div>
                    </div>

                    <!-- Highlight Color -->
                    <div class="relative">
                        <button
                            type="button"
                            aria-label="Warna latar teks"
                            @click="showHighlightPalette = !showHighlightPalette; showColorPalette = false;"
                            title="Stabilo / Warna Latar Teks"
                            class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <Highlighter class="w-3.5 h-3.5" />
                        </button>
                        <div
                            v-if="showHighlightPalette"
                            class="absolute left-0 top-9 z-30 p-2 rounded-xl bg-white border border-slate-200 shadow-lg flex items-center gap-1"
                        >
                            <button
                                v-for="c in highlightSwatches"
                                :key="c"
                                type="button"
                                :aria-label="'Stabilo ' + c"
                                @click="applyHighlightColor(c)"
                                :style="{ backgroundColor: c === 'transparent' ? '#fff' : c }"
                                class="w-5 h-5 rounded border border-slate-300 text-[9px] flex items-center justify-center cursor-pointer"
                            >
                                {{ c === "transparent" ? "×" : "" }}
                            </button>
                        </div>
                    </div>

                    <button type="button" @click="applyTextCase('upper')" title="HURUF BESAR" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">AA</button>
                    <button type="button" @click="applyTextCase('lower')" title="huruf kecil" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">aa</button>
                    <button type="button" @click="applyTextCase('title')" title="Kapital Awal Kata" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">Aa</button>
                    <button type="button" aria-label="Bersihkan format" @click="execCmd('removeFormat')" title="Bersihkan Format" class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer">
                        <RemoveFormatting class="w-3.5 h-3.5" />
                    </button>
                </div>

                <!-- Paragraph Group -->
                <div class="flex flex-wrap items-center gap-0.5 pr-2 border-r border-slate-200">
                    <button type="button" aria-label="Rata kiri" @click="execCmd('justifyLeft')" title="Rata Kiri" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><AlignLeft class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata tengah" @click="execCmd('justifyCenter')" title="Rata Tengah" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><AlignCenter class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata kanan" @click="execCmd('justifyRight')" title="Rata Kanan" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><AlignRight class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata kanan kiri" @click="execCmd('justifyFull')" title="Rata Kanan-Kiri" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><AlignJustify class="w-3.5 h-3.5" /></button>

                    <button type="button" aria-label="Daftar poin" @click="execCmd('insertUnorderedList')" title="Bullet List" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><List class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Daftar nomor" @click="toggleOrderedListType('1')" title="Nomor 1, 2, 3" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><ListOrdered class="w-3.5 h-3.5" /></button>
                    <button type="button" @click="toggleOrderedListType('a')" title="Huruf a, b, c" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">a)</button>
                    <button type="button" aria-label="Tambah indentasi" @click="execCmd('indent')" title="Tambah Indent" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><IndentIncrease class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Kurangi indentasi" @click="execCmd('outdent')" title="Kurangi Indent" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><IndentDecrease class="w-3.5 h-3.5" /></button>

                    <select aria-label="Spasi Baris" :value="activeLineHeight" @change="applyLineHeight($event.target.value)" title="Spasi Baris" class="h-7 py-0 pl-1.5 pr-5 rounded-lg border-slate-200 text-[11px] font-semibold text-slate-700 bg-slate-50 ml-0.5">
                        <option value="1.15">1.15</option>
                        <option value="1.5">1.5</option>
                        <option value="1.75">1.75</option>
                        <option value="2.0">2.0</option>
                    </select>
                </div>

                <!-- Styles Gallery + Find/Select -->
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" @click="applyWordPresetStyle('normal')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-medium hover:bg-slate-100 cursor-pointer">Normal</button>
                    <button type="button" @click="applyWordPresetStyle('title')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold hover:bg-slate-100 cursor-pointer">Judul Tengah</button>
                    <button type="button" @click="applyWordPresetStyle('heading')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">Subjudul</button>
                    <button type="button" @click="applyWordPresetStyle('quote')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] italic hover:bg-slate-100 cursor-pointer">Kutipan</button>

                    <button
                        type="button"
                        @click="showFindBar = !showFindBar"
                        :class="[
                            'inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[11px] font-semibold cursor-pointer',
                            showFindBar ? 'bg-amber-100 border-amber-300 text-amber-900' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100',
                        ]"
                    >
                        <Search class="w-3 h-3" /> Cari/Ganti
                    </button>
                    <button type="button" @click="selectAllContent" class="px-2 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                        Pilih Semua
                    </button>
                </div>
            </div>

            <!-- TAB 2: SISIPKAN (INSERT) -->
            <div v-else-if="ribbonTab === 'insert'" class="flex flex-wrap items-center gap-1.5">
                <!-- Visual Grid Picker Tabel seperti MS Word -->
                <div class="relative pr-2 border-r border-slate-200">
                    <button
                        type="button"
                        @click="showTableGrid = !showTableGrid; showSymbolGrid = false;"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-800 hover:bg-indigo-100 cursor-pointer"
                    >
                        <Table class="w-4 h-4" />
                        Sisipkan Tabel ({{ hoverTableRow }}×{{ hoverTableCol }})
                    </button>

                    <div
                        v-if="showTableGrid"
                        class="absolute left-0 top-10 z-30 p-3 rounded-xl bg-white border border-slate-200 shadow-lg w-64 space-y-2.5"
                    >
                        <div class="flex items-center justify-between text-xs font-bold text-slate-800">
                            <span>Tabel {{ hoverTableRow }} Baris × {{ hoverTableCol }} Kolom</span>
                            <button type="button" aria-label="Tutup pemilih tabel" @click="showTableGrid = false" class="text-slate-600 hover:text-slate-800 cursor-pointer">
                                <X class="w-3.5 h-3.5" />
                            </button>
                        </div>
                        <div class="grid grid-cols-8 gap-1">
                            <template v-for="r in 6" :key="r">
                                <button
                                    v-for="c in 8"
                                    :key="`${r}-${c}`"
                                    type="button"
                                    @mouseenter="hoverTableRow = r; hoverTableCol = c;"
                                    @click="insertTableFromGrid(r, c)"
                                    :class="[
                                        'w-6 h-5 rounded-xs border transition-colors cursor-pointer',
                                        r <= hoverTableRow && c <= hoverTableCol
                                            ? 'bg-indigo-500 border-indigo-600'
                                            : 'bg-slate-50 border-slate-300',
                                    ]"
                                ></button>
                            </template>
                        </div>
                        <label class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-700 cursor-pointer">
                            <input v-model="tableBorderMode" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                            Dengan Garis Tabel (Border)
                        </label>
                    </div>
                </div>

                <!-- Sisip Blok Resmi Surat -->
                <div class="flex flex-wrap items-center gap-1 pr-2 border-r border-slate-200 text-xs">
                    <button type="button" @click="insertQuickBlock('metadata')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Nomor & Hal</button>
                    <button type="button" @click="insertQuickBlock('kepada')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Kepada Yth.</button>
                    <button type="button" @click="insertQuickBlock('rincian')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Blok Jadwal</button>
                    <button type="button" @click="insertQuickBlock('ttd_tunggal')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ TTD Tunggal</button>
                    <button type="button" @click="insertQuickBlock('ttd_ganda')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ TTD 2 Pihak</button>
                    <button type="button" @click="insertQuickBlock('tembusan')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Tembusan</button>
                    <button type="button" @click="insertQuickBlock('kotak_info')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Kotak Info</button>
                </div>

                <!-- Media, Simbol & Halaman -->
                <div class="flex flex-wrap items-center gap-1 text-xs">
                    <label class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-sky-200 bg-sky-50 text-sky-800 font-bold hover:bg-sky-100 cursor-pointer">
                        <ImagePlus class="w-3.5 h-3.5" />
                        Gambar / TTD / Stempel
                        <input type="file" accept="image/*" class="hidden" @change="handleInsertImage" />
                    </label>

                    <div class="relative">
                        <button
                            type="button"
                            @click="showSymbolGrid = !showSymbolGrid; showTableGrid = false;"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <Omega class="w-3.5 h-3.5" /> Simbol
                        </button>
                        <div
                            v-if="showSymbolGrid"
                            class="absolute right-0 sm:left-0 top-10 z-30 p-2.5 rounded-xl bg-white border border-slate-200 shadow-lg w-64 grid grid-cols-8 gap-1"
                        >
                            <button
                                v-for="sym in specialSymbols"
                                :key="sym"
                                type="button"
                                @click="insertSymbol(sym)"
                                class="h-7 rounded border border-slate-200 hover:bg-indigo-50 text-xs font-bold cursor-pointer"
                            >
                                {{ sym }}
                            </button>
                        </div>
                    </div>

                    <button type="button" @click="insertQuickBlock('today_date')" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Calendar class="w-3.5 h-3.5" /> Tanggal
                    </button>
                    <button type="button" @click="insertQuickBlock('hr')" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Minus class="w-3.5 h-3.5" /> Garis
                    </button>
                    <button type="button" @click="insertQuickBlock('page_break')" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 font-bold hover:bg-indigo-100 cursor-pointer">
                        <Split class="w-3.5 h-3.5" /> Halaman Baru
                    </button>
                </div>
            </div>

            <!-- TAB 3: TATA LETAK (LAYOUT) -->
            <div v-else-if="ribbonTab === 'layout'" class="flex flex-wrap items-center gap-3 text-xs">
                <div class="flex items-center gap-1.5 pr-3 border-r border-slate-200">
                    <span class="font-bold text-slate-600">Ukuran Kertas:</span>
                    <select
                        :value="paperSize"
                        @change="emit('update:paperSize', $event.target.value)"
                        class="h-8 rounded-lg border-slate-300 text-xs font-semibold"
                    >
                        <option value="a4">A4 (210 × 297 mm)</option>
                        <option value="f4">F4 / Folio (215 × 330 mm)</option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 pr-3 border-r border-slate-200">
                    <span class="font-bold text-slate-600">Margin:</span>
                    <select
                        :value="marginMm"
                        @change="emit('update:marginMm', Number($event.target.value))"
                        class="h-8 rounded-lg border-slate-300 text-xs font-semibold"
                    >
                        <option :value="15">Sempit (15 mm)</option>
                        <option :value="20">Standar Word (20 mm)</option>
                        <option :value="22">Sedang (22 mm)</option>
                        <option :value="25">Lebar (25 mm)</option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 pr-3 border-r border-slate-200">
                    <span class="font-bold text-slate-600">Nomor Halaman PDF:</span>
                    <select
                        :value="pageNumberMode"
                        @change="emit('update:pageNumberMode', $event.target.value)"
                        class="h-8 rounded-lg border-slate-300 text-xs font-semibold"
                    >
                        <option value="none">Tanpa Nomor Halaman</option>
                        <option value="bottom_center">Bawah Tengah (Hal. 1)</option>
                        <option value="bottom_right">Bawah Kanan (Hal. 1 / 2)</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                        <input
                            type="checkbox"
                            :checked="showKop"
                            @change="emit('update:showKop', $event.target.checked)"
                            class="rounded border-slate-300 text-primary"
                        />
                        Tampilkan Kop SPPG
                    </label>
                    <button
                        v-if="showKop"
                        type="button"
                        @click="openKopEditor"
                        class="px-2.5 py-1.5 rounded-lg bg-slate-900 text-white text-[11px] font-bold hover:bg-slate-800 cursor-pointer"
                    >
                        Ubah Teks Kop Surat Ini
                    </button>
                </div>
            </div>

            <!-- TAB 4: TAMPILAN (VIEW) -->
            <div v-else class="flex flex-wrap items-center gap-2 text-xs">
                <button
                    type="button"
                    @click="showRuler = !showRuler"
                    :class="[
                        'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border font-semibold cursor-pointer',
                        showRuler ? 'bg-indigo-50 border-indigo-200 text-indigo-800' : 'bg-white border-slate-200 text-slate-700',
                    ]"
                >
                    <Ruler class="w-3.5 h-3.5" />
                    Penggaris (Ruler)
                </button>

                <div class="flex items-center gap-1 px-2 border-x border-slate-200">
                    <button type="button" @click="zoomPercent = Math.max(75, zoomPercent - 10)" aria-label="Perkecil zoom kertas" class="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"><ZoomOut class="w-3.5 h-3.5" /></button>
                    <span class="font-bold tabular-nums w-12 text-center">{{ zoomPercent }}%</span>
                    <button type="button" @click="zoomPercent = Math.min(130, zoomPercent + 10)" aria-label="Perbesar zoom kertas" class="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"><ZoomIn class="w-3.5 h-3.5" /></button>
                    <button type="button" @click="zoomPercent = 100" class="px-2 py-1 rounded-lg bg-slate-100 text-[11px] font-semibold cursor-pointer">100%</button>
                </div>

                <button
                    type="button"
                    @click="emit('downloadPdf')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-primary text-white font-bold hover:bg-primary/90 cursor-pointer"
                >
                    <Printer class="w-3.5 h-3.5" />
                    Cetak / Unduh PDF
                </button>
            </div>

            <!-- BAR KONTEKSTUAL TABEL (MUNCUL OTOMATIS SAAT KLIK TABEL) -->
            <div
                v-if="activeTableCell"
                class="mt-2 pt-2 border-t border-indigo-200 bg-indigo-50/70 -mx-2.5 px-2.5 py-1.5 flex flex-wrap items-center gap-1 text-[11px]"
            >
                <span class="font-bold text-indigo-900 mr-1">Alat Tabel:</span>
                <button type="button" @click="modifyActiveTable('addRowAbove')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Baris Atas</button>
                <button type="button" @click="modifyActiveTable('addRowBelow')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Baris Bawah</button>
                <button type="button" @click="modifyActiveTable('addColRight')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Kolom Kanan</button>
                <button type="button" @click="modifyActiveTable('toggleBorder')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">Garis Tabel</button>
                <button type="button" @click="modifyActiveTable('alignCell', 'left')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 hover:bg-indigo-100 cursor-pointer">Kiri</button>
                <button type="button" @click="modifyActiveTable('alignCell', 'center')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 hover:bg-indigo-100 cursor-pointer">Tengah</button>
                <button type="button" @click="modifyActiveTable('alignCell', 'right')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 hover:bg-indigo-100 cursor-pointer">Kanan</button>
                <span class="text-indigo-800 font-semibold ml-1">Warna Sel:</span>
                <button
                    v-for="sw in cellBgSwatches"
                    :key="sw.val"
                    type="button"
                    @click="modifyActiveTable('shadeCell', sw.val)"
                    :title="sw.label"
                    :style="{ backgroundColor: sw.val === 'transparent' ? '#ffffff' : sw.val }"
                    class="w-4 h-4 rounded-xs border border-slate-400 cursor-pointer"
                ></button>
                <button type="button" @click="modifyActiveTable('deleteRow')" class="px-2 py-0.5 rounded bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 cursor-pointer">Hapus Baris</button>
                <button type="button" @click="modifyActiveTable('deleteCol')" class="px-2 py-0.5 rounded bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 cursor-pointer">Hapus Kolom</button>
                <button type="button" @click="modifyActiveTable('deleteTable')" class="px-2 py-0.5 rounded bg-rose-600 text-white hover:bg-rose-700 cursor-pointer">Hapus Tabel</button>
            </div>

            <!-- BAR KONTEKSTUAL GAMBAR (MUNCUL OTOMATIS SAAT KLIK GAMBAR) -->
            <div
                v-if="activeImageEl"
                class="mt-2 pt-2 border-t border-sky-200 bg-sky-50 -mx-2.5 px-2.5 py-1.5 flex flex-wrap items-center gap-1.5 text-[11px]"
            >
                <span class="font-bold text-sky-900 mr-1">Format Gambar:</span>
                <button type="button" @click="modifyActiveImage('width', 120)" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Kecil (120px)</button>
                <button type="button" @click="modifyActiveImage('width', 240)" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Sedang (240px)</button>
                <button type="button" @click="modifyActiveImage('width', 420)" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Besar (420px)</button>
                <button type="button" @click="modifyActiveImage('align', 'left')" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Rata Kiri</button>
                <button type="button" @click="modifyActiveImage('align', 'center')" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Rata Tengah</button>
                <button type="button" @click="modifyActiveImage('align', 'right')" class="px-2 py-0.5 rounded bg-white border border-sky-200 hover:bg-sky-100 cursor-pointer">Rata Kanan</button>
                <button type="button" @click="modifyActiveImage('delete')" class="px-2 py-0.5 rounded bg-rose-600 text-white hover:bg-rose-700 cursor-pointer">Hapus Gambar</button>
            </div>

            <!-- BAR CARI & GANTI -->
            <div
                v-if="showFindBar"
                class="mt-2 pt-2 border-t border-amber-200 bg-amber-50 -mx-2.5 px-3 py-1.5 flex flex-wrap items-center gap-2 text-xs"
            >
                <input v-model="findQuery" type="text" placeholder="Cari kata..." class="h-7 rounded-lg border-slate-300 text-xs w-36 sm:w-44" />
                <input v-model="replaceQuery" type="text" placeholder="Ganti dengan..." class="h-7 rounded-lg border-slate-300 text-xs w-36 sm:w-44" />
                <button type="button" @click="runReplaceAll" class="px-3 py-1 rounded-lg bg-slate-900 text-white font-bold cursor-pointer">Ganti Semua</button>
                <span v-if="findFeedback" class="text-[11px] font-semibold text-amber-900">{{ findFeedback }}</span>
                <button type="button" @click="showFindBar = false" aria-label="Tutup bar cari dan ganti" class="ml-auto p-1 text-slate-600 hover:text-slate-800 cursor-pointer"><X class="w-3.5 h-3.5" /></button>
            </div>
        </div>

        <!-- WORD WORKSPACE CANVAS + RULER -->
        <div
            :class="[
                'overflow-auto p-3 sm:p-6 bg-[#e2e8f0]',
                isFullscreen ? 'flex-1' : 'max-h-[560px]',
            ]"
        >
            <div
                class="mx-auto origin-top transition-transform"
                :style="{
                    width: `${paperWidthPx}px`,
                    maxWidth: '100%',
                    '--margin-mm': String(marginMm),
                    '--paper-height-px': `${paperHeightPx}px`,
                    transform: zoomPercent !== 100 ? `scale(${zoomPercent / 100})` : undefined,
                }"
            >
                <!-- Visual Word Horizontal Ruler (1:1 cm scale on desktop) -->
                <div
                    v-if="showRuler"
                    class="hidden md:flex items-center justify-between surat-paper-ruler bg-slate-50 border border-b-0 border-slate-300 h-5 text-[9px] font-mono text-slate-500 select-none"
                >
                    <span v-for="cm in rulerMarks" :key="cm" class="border-l border-slate-300 pl-0.5 leading-none">
                        {{ cm }}
                    </span>
                </div>

                <!-- White Printable Sheet (1:1 PDF margin & A4/F4 scale) -->
                <div
                    class="surat-paper-sheet bg-white shadow-md border border-slate-300 text-slate-900"
                    :style="{
                        fontFamily: `'Times New Roman', Times, serif`,
                    }"
                >
                    <!-- Live Kop SPPG Resmi (dapat diklik untuk ubah cepat) -->
                    <div
                        v-if="showKop"
                        @dblclick="openKopEditor"
                        title="Klik dua kali untuk mengubah teks Kop khusus surat ini"
                        class="pb-2.5 mb-5 border-b-[3px] border-double border-slate-900 cursor-pointer hover:bg-slate-50/60 transition-colors rounded-xs"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div v-if="showLogoKiri" class="w-12 h-12 md:w-[68px] md:h-[68px] shrink-0 flex items-center justify-center">
                                <img :src="logoKiriUrl" alt="Logo Kiri" width="68" height="68" class="max-w-full max-h-full object-contain" />
                            </div>
                            <div class="flex-1 text-center leading-tight min-w-0">
                                <div class="text-xs md:text-[16px] font-bold uppercase tracking-wide text-slate-900">
                                    {{ displayKop.nama_instansi_1 }}
                                </div>
                                <div v-if="displayKop.nama_instansi_2" class="text-[11px] md:text-[14px] font-bold uppercase text-slate-800 mt-0.5">
                                    {{ displayKop.nama_instansi_2 }}
                                </div>
                                <div v-if="displayKop.alamat_lengkap" class="text-[10px] md:text-[11.3px] text-slate-700 mt-0.5">
                                    {{ displayKop.alamat_lengkap }}
                                </div>
                                <div v-if="displayKop.kontak" class="text-[9.5px] md:text-[10.7px] italic text-slate-600 mt-0.5">
                                    {{ displayKop.kontak }}
                                </div>
                            </div>
                            <div v-if="showLogoKanan" class="w-12 h-12 md:w-[64px] md:h-[64px] shrink-0 flex items-center justify-center">
                                <img :src="logoKananUrl" alt="Logo Kanan" width="64" height="64" class="max-w-full max-h-full object-contain" />
                            </div>
                        </div>
                    </div>

                    <!-- Editable Body -->
                    <div
                        ref="editorRef"
                        contenteditable="true"
                        :data-placeholder="placeholder"
                        @input="emitCurrentHtml"
                        @blur="emitCurrentHtml"
                        @click="handleEditorClick"
                        @keydown="handleKeyDown"
                        @keyup="trackActiveSelection"
                        @paste="handlePaste"
                        class="rich-surat-content min-h-[380px] focus-visible:outline-none text-[13.5px] md:text-[14.4px] leading-[1.42] text-slate-900"
                    ></div>
                </div>
            </div>
        </div>

        <!-- WORD STATUS BAR -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 bg-[#f8fafc] border-t border-slate-200 text-[11px] text-slate-600 shrink-0 select-none">
            <div class="flex items-center gap-3">
                <span class="font-bold tabular-nums">{{ wordCount }} Kata</span>
                <span class="tabular-nums">{{ charCount }} Karakter</span>
                <span class="hidden sm:inline text-slate-600">Bahasa Indonesia</span>
            </div>
            <div class="flex items-center gap-3">
                <span>Kertas: <strong>{{ paperSize.toUpperCase() }}</strong> / Margin <strong>{{ marginMm }}mm</strong></span>
                <span class="font-semibold">{{ zoomPercent }}%</span>
            </div>
        </div>

        <!-- MODAL UBAH TEKS KOP KHUSUS SURAT INI -->
        <Teleport to="body">
            <div
                v-if="showKopEditorModal"
                role="dialog"
                aria-modal="true"
                aria-label="Sesuaikan Teks Kop Khusus Surat Ini"
                tabindex="-1"
                @keydown.esc="showKopEditorModal = false"
                class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-900/65"
            >
            <div class="w-full max-w-lg bg-white rounded-xl shadow-lg border border-slate-200 p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h4 class="text-sm font-bold text-slate-900">Sesuaikan Teks Kop Khusus Surat Ini</h4>
                    <button type="button" aria-label="Tutup editor kop surat" @click="showKopEditorModal = false" class="p-1 text-slate-600 hover:text-slate-800 cursor-pointer"><X class="w-4 h-4" /></button>
                </div>
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Baris Instansi Utama (Nama SPPG)</label>
                        <input v-model="localKopDraft.nama_instansi_1" type="text" class="w-full rounded-xl border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Baris Instansi Pendukung / Yayasan</label>
                        <input v-model="localKopDraft.nama_instansi_2" type="text" class="w-full rounded-xl border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Alamat Lengkap</label>
                        <textarea v-model="localKopDraft.alamat_lengkap" rows="2" class="w-full rounded-xl border-slate-300 text-xs"></textarea>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Baris Kontak (E-mail / Telp / Web)</label>
                        <input v-model="localKopDraft.kontak" type="text" class="w-full rounded-xl border-slate-300 text-xs" />
                    </div>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                    <button type="button" @click="resetKopOverride" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">
                        Kembalikan Default SPPG
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="showKopEditorModal = false" class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs font-bold cursor-pointer">Batal</button>
                        <button type="button" @click="saveKopOverride" class="px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold cursor-pointer">Terapkan Kop</button>
                    </div>
                </div>
            </div>
            </div>
        </Teleport>
        </div>
    </Teleport>
</template>

<style scoped>
.surat-paper-ruler {
    padding-left: calc(var(--margin-mm) * 3.7795px);
    padding-right: calc(var(--margin-mm) * 3.7795px);
}
.surat-paper-sheet {
    padding: 20px calc(var(--margin-mm) * 1.25px) 28px;
    min-height: 520px;
}
@media (min-width: 768px) {
    .surat-paper-sheet {
        padding-top: 45px;
        padding-bottom: 68px;
        padding-left: calc(var(--margin-mm) * 3.7795px);
        padding-right: calc(var(--margin-mm) * 3.7795px);
        min-height: var(--paper-height-px);
    }
}
.rich-surat-content:empty::before {
    content: attr(data-placeholder);
    color: #94a3b8;
    font-style: italic;
    pointer-events: none;
}
.rich-surat-content :deep(h1) {
    font-size: 18px;
    font-weight: 700;
    margin: 6px 0;
}
.rich-surat-content :deep(h2) {
    font-size: 16px;
    font-weight: 700;
    margin: 6px 0;
}
.rich-surat-content :deep(h3) {
    font-size: 14.5px;
    font-weight: 700;
    margin: 4px 0;
}
.rich-surat-content :deep(blockquote) {
    border-left: 3px solid #3b82f6;
    padding: 6px 12px;
    margin: 6px 0;
    background: #f8fafc;
    color: #334155;
}
.rich-surat-content :deep(p) {
    margin: 4px 0;
}
.rich-surat-content :deep(ul) {
    list-style-type: disc;
    padding-left: 24px;
    margin: 6px 0;
}
.rich-surat-content :deep(ol) {
    padding-left: 24px;
    margin: 6px 0;
}
.rich-surat-content :deep(ol:not([type="a"]):not([type="A"]):not([type="i"]):not([type="I"])) {
    list-style-type: decimal;
}
.rich-surat-content :deep(ol[type="a"]) {
    list-style-type: lower-alpha;
}
.rich-surat-content :deep(ol[type="A"]) {
    list-style-type: upper-alpha;
}
.rich-surat-content :deep(ol[type="i"]) {
    list-style-type: lower-roman;
}
.rich-surat-content :deep(table) {
    width: 100%;
    border-collapse: collapse;
    margin: 6px 0;
}
.rich-surat-content :deep(td),
.rich-surat-content :deep(th) {
    word-break: break-word;
    min-width: 24px;
}
.rich-surat-content :deep(img) {
    cursor: pointer;
    border-radius: 2px;
}
.rich-surat-content :deep(img:hover) {
    outline: 2px solid #3b82f6;
}
</style>
