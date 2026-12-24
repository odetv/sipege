<script setup>
import { ref, watch, onBeforeUnmount, computed } from "vue";
import { useEditor, EditorContent, Mark, Node, Extension, mergeAttributes } from "@tiptap/vue-3";
import StarterKit from "@tiptap/starter-kit";
import Underline from "@tiptap/extension-underline";
import TextAlign from "@tiptap/extension-text-align";
import { TextStyle, Color, FontFamily, FontSize, LineHeight } from "@tiptap/extension-text-style";
import Highlight from "@tiptap/extension-highlight";
import Subscript from "@tiptap/extension-subscript";
import Superscript from "@tiptap/extension-superscript";
import Link from "@tiptap/extension-link";
import Image from "@tiptap/extension-image";
import Placeholder from "@tiptap/extension-placeholder";
import CharacterCount from "@tiptap/extension-character-count";
import { Table, TableRow, TableHeader, TableCell } from "@tiptap/extension-table";
import {
    Bold,
    Italic,
    Underline as UnderlineIcon,
    Strikethrough,
    Subscript as SubscriptIcon,
    Superscript as SuperscriptIcon,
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
    Table as TableIcon,
    RemoveFormatting,
    Maximize2,
    Minimize2,
    Highlighter,
    Palette,
    Search,
    ImagePlus,
    X,
    Copy,
    Scissors,
    ClipboardPaste,
    ZoomIn,
    ZoomOut,
    Printer,
    Calendar,
    Omega,
    Split,
    Minus,
    Ruler,
    Link2,
    Unlink,
    TableCellsMerge,
    TableCellsSplit,
} from "lucide-vue-next";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { getResolvedLogoUrl } from "@/Services/unitLogoResolver";
import { escapeHtml, sanitizeRichHtml } from "@/Services/htmlSanitizer";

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

// ── Ekstensi Tiptap Kustom untuk Surat Resmi ─────────────────────────────────
const MetaSpanMark = Mark.create({
    name: "metaSpan",
    inclusive: false,
    addAttributes() {
        return {
            "data-meta": {
                default: null,
                parseHTML: (el) => el.getAttribute("data-meta"),
                renderHTML: (attrs) => (attrs["data-meta"] ? { "data-meta": attrs["data-meta"] } : {}),
            },
        };
    },
    parseHTML() {
        return [{ tag: "span[data-meta]" }];
    },
    renderHTML({ HTMLAttributes }) {
        return ["span", mergeAttributes(HTMLAttributes), 0];
    },
});

const PageBreakNode = Node.create({
    name: "pageBreak",
    group: "block",
    atom: true,
    selectable: true,
    addAttributes() {
        return {
            "data-page-break": { default: "true" },
        };
    },
    parseHTML() {
        return [{ tag: 'div[data-page-break="true"]' }];
    },
    renderHTML() {
        return [
            "div",
            {
                "data-page-break": "true",
                contenteditable: "false",
                style: "border-top:2px dashed #6366f1;margin:14px 0;padding-top:2px;text-align:center;font-size:10px;color:#4f46e5;font-family:sans-serif;",
            },
            "--- Batas Halaman Baru (PDF Page Break) ---",
        ];
    },
});

const SuratFormattingExtras = Extension.create({
    name: "suratFormattingExtras",
    addGlobalAttributes() {
        return [
            {
                types: ["orderedList"],
                attributes: {
                    type: {
                        default: null,
                        parseHTML: (el) => el.getAttribute("type"),
                        renderHTML: (attrs) => (attrs.type ? { type: attrs.type } : {}),
                    },
                },
            },
            {
                types: ["paragraph", "heading"],
                attributes: {
                    indentLevel: {
                        default: 0,
                        parseHTML: (el) => {
                            const ml = parseInt(el.style?.marginLeft || "0", 10);
                            return ml > 0 ? Math.min(8, Math.round(ml / 24)) : 0;
                        },
                        renderHTML: (attrs) => {
                            const lvl = Number(attrs.indentLevel || 0);
                            return lvl > 0 ? { style: `margin-left: ${lvl * 24}px;` } : {};
                        },
                    },
                },
            },
        ];
    },
    addCommands() {
        return {
            indent:
                () =>
                ({ state, tr, dispatch }) => {
                    const { selection } = state;
                    let changed = false;
                    state.doc.nodesBetween(selection.from, selection.to, (node, pos) => {
                        if (node.type.name === "paragraph" || node.type.name === "heading") {
                            const next = Math.min(8, Number(node.attrs.indentLevel || 0) + 1);
                            if (next !== node.attrs.indentLevel) {
                                tr.setNodeMarkup(pos, undefined, { ...node.attrs, indentLevel: next });
                                changed = true;
                            }
                        }
                    });
                    if (changed && dispatch) dispatch(tr);
                    return changed;
                },
            outdent:
                () =>
                ({ state, tr, dispatch }) => {
                    const { selection } = state;
                    let changed = false;
                    state.doc.nodesBetween(selection.from, selection.to, (node, pos) => {
                        if (node.type.name === "paragraph" || node.type.name === "heading") {
                            const next = Math.max(0, Number(node.attrs.indentLevel || 0) - 1);
                            if (next !== node.attrs.indentLevel) {
                                tr.setNodeMarkup(pos, undefined, { ...node.attrs, indentLevel: next });
                                changed = true;
                            }
                        }
                    });
                    if (changed && dispatch) dispatch(tr);
                    return changed;
                },
        };
    },
    addKeyboardShortcuts() {
        return {
            Tab: () => {
                if (this.editor.isActive("table")) return false;
                if (this.editor.isActive("bulletList") || this.editor.isActive("orderedList")) {
                    return this.editor.commands.sinkListItem("listItem");
                }
                return this.editor.commands.indent();
            },
            "Shift-Tab": () => {
                if (this.editor.isActive("table")) return false;
                if (this.editor.isActive("bulletList") || this.editor.isActive("orderedList")) {
                    return this.editor.commands.liftListItem("listItem");
                }
                return this.editor.commands.outdent();
            },
        };
    },
});

const SuratTable = Table.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            border: {
                default: null,
                parseHTML: (el) => el.getAttribute("border"),
                renderHTML: (attrs) => (attrs.border ? { border: attrs.border } : {}),
            },
            style: {
                default: "width:100%;border-collapse:collapse;margin:6px 0;",
                parseHTML: (el) => el.getAttribute("style") || "width:100%;border-collapse:collapse;margin:6px 0;",
                renderHTML: (attrs) => (attrs.style ? { style: attrs.style } : {}),
            },
        };
    },
});

const cellStyleAttributes = () => ({
    style: {
        default: null,
        parseHTML: (el) => el.getAttribute("style"),
        renderHTML: (attrs) => {
            const parts = [];
            if (attrs.style) parts.push(attrs.style);
            if (attrs.backgroundColor && !String(attrs.style || "").includes("background")) {
                parts.push(`background-color: ${attrs.backgroundColor}`);
            }
            if (attrs.textAlign && !String(attrs.style || "").includes("text-align")) {
                parts.push(`text-align: ${attrs.textAlign}`);
            }
            return parts.length ? { style: parts.join("; ") } : {};
        },
    },
    backgroundColor: {
        default: null,
        parseHTML: (el) => el.style?.backgroundColor || null,
        renderHTML: () => ({}),
    },
    textAlign: {
        default: null,
        parseHTML: (el) => el.style?.textAlign || null,
        renderHTML: () => ({}),
    },
    width: {
        default: null,
        parseHTML: (el) => el.getAttribute("width") || el.style?.width || null,
        renderHTML: (attrs) => (attrs.width ? { width: attrs.width } : {}),
    },
});

const SuratTableCell = TableCell.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            ...cellStyleAttributes(),
        };
    },
});

const SuratTableHeader = TableHeader.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            ...cellStyleAttributes(),
        };
    },
});

const SuratImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            style: {
                default: "width:220px;max-width:100%;height:auto;display:inline-block;",
                parseHTML: (el) => el.getAttribute("style"),
                renderHTML: (attrs) => (attrs.style ? { style: attrs.style } : {}),
            },
        };
    },
});

// ── State UI Ribbon & Popover ────────────────────────────────────────────────
const ribbonTab = ref("home"); // 'home' | 'insert' | 'layout' | 'view'
const isFullscreen = ref(false);
const showRuler = ref(true);
const zoomPercent = ref(100);

const showFindBar = ref(false);
const showLinkBar = ref(false);
const linkUrlInput = ref("");
const showTableGrid = ref(false);
const showSymbolGrid = ref(false);
const showColorPalette = ref(false);
const showHighlightPalette = ref(false);
const showKopEditorModal = ref(false);

const hoverTableRow = ref(3);
const hoverTableCol = ref(4);
const tableBorderMode = ref(true);

const activeLineHeight = ref("1.5");
const findQuery = ref("");
const replaceQuery = ref("");
const findFeedback = ref("");

const localKopDraft = ref({
    nama_instansi_1: "",
    nama_instansi_2: "",
    alamat_lengkap: "",
    kontak: "",
});

let skipNextPropWatch = false;

const editor = useEditor({
    content: sanitizeRichHtml(props.modelValue || ""),
    extensions: [
        StarterKit.configure({
            link: false,
            underline: false,
        }),
        Underline,
        TextStyle,
        Color,
        FontFamily,
        FontSize,
        LineHeight,
        Highlight.configure({ multicolor: true }),
        Subscript,
        Superscript,
        TextAlign.configure({
            types: ["heading", "paragraph", "tableCell", "tableHeader"],
        }),
        Link.configure({
            openOnClick: false,
            autolink: true,
            HTMLAttributes: {
                rel: "noopener noreferrer",
                target: "_blank",
            },
        }),
        SuratImage.configure({
            inline: true,
            allowBase64: true,
        }),
        SuratTable.configure({
            resizable: true,
            allowTableNodeSelection: true,
        }),
        TableRow,
        SuratTableHeader,
        SuratTableCell,
        MetaSpanMark,
        PageBreakNode,
        SuratFormattingExtras,
        Placeholder.configure({
            placeholder: props.placeholder,
        }),
        CharacterCount,
    ],
    editorProps: {
        attributes: {
            class: "rich-surat-content tiptap-surat-doc min-h-[380px] focus:outline-none text-[14.4px] leading-[1.42] text-slate-900",
        },
        transformPastedHTML(html) {
            return sanitizeRichHtml(html);
        },
    },
    onUpdate({ editor: ed }) {
        skipNextPropWatch = true;
        emit("update:modelValue", ed.getHTML());
    },
});

onBeforeUnmount(() => {
    editor.value?.destroy();
});

watch(
    () => props.modelValue,
    (newVal) => {
        if (skipNextPropWatch) {
            skipNextPropWatch = false;
            return;
        }
        const ed = editor.value;
        if (!ed) return;
        const clean = sanitizeRichHtml(newVal || "");
        if (ed.getHTML() !== clean) {
            ed.commands.setContent(clean, { emitUpdate: false });
        }
    },
);

const wordCount = computed(() => editor.value?.storage?.characterCount?.words() ?? 0);
const charCount = computed(() => editor.value?.storage?.characterCount?.characters() ?? 0);
const isInTable = computed(() => Boolean(editor.value?.isActive("table")));
const isImageSelected = computed(() => Boolean(editor.value?.isActive("image")));

const activeKop = computed(() => getActiveKopConfig(props.kopConfig || props.unitSppg));
const defaultKontakLine = computed(() => {
    const c = activeKop.value || {};
    const parts = [];
    if (c.email) parts.push(`E-mail: ${c.email}`);
    if (c.telepon) parts.push(`Telp: ${c.telepon}`);
    if (c.whatsapp && c.whatsapp !== c.telepon) parts.push(`WA: ${c.whatsapp}`);
    if (c.website) parts.push(`Web: ${c.website}`);
    return parts.join(" | ");
});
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

const logoKiriUrl = computed(() => activeKop.value?.logo_kiri_url || getResolvedLogoUrl("kop_kiri"));
const logoKananUrl = computed(() => activeKop.value?.logo_kanan_url || getResolvedLogoUrl("kop_kanan"));
const showLogoKiri = computed(() => ["dual", "kiri"].includes(activeKop.value?.layout_logo || "dual"));
const showLogoKanan = computed(() => (activeKop.value?.layout_logo || "dual") === "dual");

const textSwatches = [
    "#0f172a", "#334155", "#1d4ed8", "#0369a1",
    "#047857", "#b91c1c", "#b45309", "#7e22ce",
];
const highlightSwatches = [
    "transparent", "#fef08a", "#bbf7d0", "#bae6fd",
    "#fbcfe8", "#fed7aa", "#e2e8f0",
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
    "•", "o", "#", ">", "<", "=", "~", "©", "®", "™", "§", "¶",
    "Rp", "½", "¼", "¾", "²", "³", "€", "£",
];

const paperWidthPx = computed(() => (props.paperSize === "f4" ? 813 : 794));
const paperHeightPx = computed(() => (props.paperSize === "f4" ? 1247 : 1123));
const rulerMarks = computed(() => {
    const paperW = props.paperSize === "f4" ? 215 : 210;
    const printableCm = Math.max(8, Math.floor((paperW - Number(props.marginMm || 20) * 2) / 10));
    return Array.from({ length: printableCm + 1 }, (_, i) => i);
});

// ── Aksi Editor Tiptap ───────────────────────────────────────────────────────
function handleFontFamilyChange(e) {
    const val = e.target.value;
    if (!val || !editor.value) return;
    editor.value.chain().focus().setFontFamily(val).run();
    e.target.value = "";
}

function handleFontSizeChange(e) {
    const val = e.target.value;
    if (!val || !editor.value) return;
    editor.value.chain().focus().setFontSize(val).run();
    e.target.value = "";
}

function bumpFontSize(delta) {
    if (!editor.value) return;
    const curRaw = editor.value.getAttributes("textStyle")?.fontSize || "11pt";
    const curPt = parseInt(String(curRaw), 10) || 11;
    const nextPt = Math.min(28, Math.max(8, curPt + delta));
    editor.value.chain().focus().setFontSize(`${nextPt}pt`).run();
}

function applyLineHeight(lh) {
    activeLineHeight.value = lh;
    if (!editor.value) return;
    editor.value.chain().focus().setLineHeight(lh).run();
}

function toggleOrderedListType(typeChar) {
    if (!editor.value) return;
    if (editor.value.isActive("orderedList")) {
        const curType = editor.value.getAttributes("orderedList")?.type || "1";
        if (curType === typeChar) {
            editor.value.chain().focus().toggleOrderedList().run();
            return;
        }
        editor.value.chain().focus().updateAttributes("orderedList", { type: typeChar }).run();
        return;
    }
    editor.value.chain().focus().toggleOrderedList().updateAttributes("orderedList", { type: typeChar }).run();
}

function applyTextColor(hex) {
    editor.value?.chain().focus().setColor(hex).run();
    showColorPalette.value = false;
}

function applyHighlightColor(hex) {
    if (hex === "transparent") {
        editor.value?.chain().focus().unsetHighlight().run();
    } else {
        editor.value?.chain().focus().setHighlight({ color: hex }).run();
    }
    showHighlightPalette.value = false;
}

function applyWordPresetStyle(preset) {
    const ed = editor.value;
    if (!ed) return;
    const chain = ed.chain().focus();
    if (preset === "normal") {
        chain.setParagraph().setFontSize("11pt").run();
    } else if (preset === "title") {
        chain.setHeading({ level: 1 }).setTextAlign("center").run();
    } else if (preset === "heading") {
        chain.setHeading({ level: 3 }).run();
    } else if (preset === "quote") {
        chain.toggleBlockquote().run();
    }
}

function applyTextCase(mode) {
    const ed = editor.value;
    if (!ed) return;
    const { from, to, empty } = ed.state.selection;
    if (empty) return;
    const txt = ed.state.doc.textBetween(from, to, "\n");
    let out = txt;
    if (mode === "upper") out = txt.toUpperCase();
    else if (mode === "lower") out = txt.toLowerCase();
    else if (mode === "title") out = txt.toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase());
    ed.chain().focus().insertContentAt({ from, to }, out).run();
}

function openLinkBar() {
    if (!editor.value) return;
    linkUrlInput.value = editor.value.getAttributes("link")?.href || "https://";
    showLinkBar.value = !showLinkBar.value;
}

function applyLinkUrl() {
    if (!editor.value) return;
    const raw = String(linkUrlInput.value || "").trim();
    if (!raw) {
        editor.value.chain().focus().unsetLink().run();
        showLinkBar.value = false;
        return;
    }
    if (!/^(https?:\/\/|mailto:|\/|#)/i.test(raw)) {
        return;
    }
    editor.value.chain().focus().setLink({ href: raw }).run();
    showLinkBar.value = false;
}

function insertTableFromGrid(rows, cols) {
    const ed = editor.value;
    if (!ed) return;
    ed.chain().focus().insertTable({ rows, cols, withHeaderRow: tableBorderMode.value }).run();
    showTableGrid.value = false;
}

function modifyActiveTable(action, extra = null) {
    const ed = editor.value;
    if (!ed) return;
    const chain = ed.chain().focus();
    if (action === "addRowAbove") chain.addRowBefore().run();
    else if (action === "addRowBelow") chain.addRowAfter().run();
    else if (action === "addColLeft") chain.addColumnBefore().run();
    else if (action === "addColRight") chain.addColumnAfter().run();
    else if (action === "deleteRow") chain.deleteRow().run();
    else if (action === "deleteCol") chain.deleteColumn().run();
    else if (action === "mergeCells") chain.mergeCells().run();
    else if (action === "splitCell") chain.splitCell().run();
    else if (action === "deleteTable") chain.deleteTable().run();
    else if (action === "alignCell" && extra) chain.setTextAlign(extra).run();
    else if (action === "shadeCell" && extra) {
        const bg = extra === "transparent" ? null : extra;
        ed.chain()
            .focus()
            .updateAttributes("tableCell", { backgroundColor: bg })
            .updateAttributes("tableHeader", { backgroundColor: bg })
            .run();
    } else if (action === "toggleBorder") {
        const currentBorder = ed.getAttributes("table")?.border;
        const nextBorder = currentBorder === "1" ? null : "1";
        const nextStyle = nextBorder
            ? "width:100%;border-collapse:collapse;margin:8px 0;border:1px solid #475569;"
            : "width:100%;border-collapse:collapse;margin:6px 0;";
        ed.chain().focus().updateAttributes("table", { border: nextBorder, style: nextStyle }).run();
    }
}

function modifyActiveImage(action, val = null) {
    const ed = editor.value;
    if (!ed) return;
    if (action === "width") {
        ed.chain()
            .focus()
            .updateAttributes("image", { style: `width:${val}px;max-width:100%;height:auto;display:inline-block;` })
            .run();
    } else if (action === "align") {
        ed.chain().focus().setTextAlign(val).run();
    } else if (action === "delete") {
        ed.chain().focus().deleteSelection().run();
    }
}

function insertQuickBlock(type) {
    const ed = editor.value;
    if (!ed) return;
    const namaUnit = escapeHtml(displayKop.value.nama_unit || props.unitSppg?.nama || "SPPG");
    const kota = escapeHtml(activeKop.value?.kabupaten || props.unitSppg?.kabupaten || "Lokasi");
    const kepala = escapeHtml(props.pejabatSppg?.kepala_sppg || "Kepala SPPG");
    const nipKepala = escapeHtml(String(props.pejabatSppg?.kepala_sppg_nip || "").trim());
    const nipLineHtml = nipKepala ? `<p>NIP. ${nipKepala}</p>` : "";

    if (type === "page_break") {
        ed.chain().focus().insertContent({ type: "pageBreak" }).run();
        return;
    }
    if (type === "hr") {
        ed.chain().focus().setHorizontalRule().run();
        return;
    }
    if (type === "today_date") {
        const months = ["Januari","Februari","Maret","April","Mei","Juni","Juli","Agustus","September","Oktober","November","Desember"];
        const now = new Date();
        ed.chain().focus().insertContent(`${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`).run();
        return;
    }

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
            </table><p></p>
        `;
    } else if (type === "kepada") {
        html = `<p>Kepada Yth.<br><strong>Bapak/Ibu Penerima Surat</strong><br>Di - Tempat</p><p></p>`;
    } else if (type === "rincian") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin:6px 0 8px 16px;">
                <tbody>
                    <tr><td style="width:140px;padding:2px 4px;">Hari / Tanggal</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;"><strong>...</strong></td></tr>
                    <tr><td style="width:140px;padding:2px 4px;">Waktu</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;">09.00 WITA - Selesai</td></tr>
                    <tr><td style="width:140px;padding:2px 4px;">Tempat</td><td style="width:14px;padding:2px 4px;">:</td><td style="padding:2px 4px;">Kantor ${namaUnit}</td></tr>
                </tbody>
            </table><p></p>
        `;
    } else if (type === "ttd_tunggal") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin-top:10px;">
                <tbody>
                    <tr>
                        <td style="width:52%;"></td>
                        <td style="width:48%;text-align:center;">
                            <p>${kota}, .........................</p>
                            <p><strong>Kepala SPPG,</strong></p>
                            <p><br><br></p>
                            <p><strong><u>( ${kepala} )</u></strong></p>
                            ${nipLineHtml}
                        </td>
                    </tr>
                </tbody>
            </table><p></p>
        `;
    } else if (type === "ttd_ganda") {
        html = `
            <table style="width:100%;border-collapse:collapse;margin-top:10px;">
                <tbody>
                    <tr>
                        <td style="width:50%;text-align:center;">
                            <p>Mengetahui,</p>
                            <p><strong>Kepala SPPG,</strong></p>
                            <p><br><br></p>
                            <p><strong><u>( ${kepala} )</u></strong></p>
                            ${nipLineHtml}
                        </td>
                        <td style="width:50%;text-align:center;">
                            <p>${kota}, .........................</p>
                            <p><strong>Pembuat / Petugas,</strong></p>
                            <p><br><br></p>
                            <p><strong><u>( ...................................... )</u></strong></p>
                        </td>
                    </tr>
                </tbody>
            </table><p></p>
        `;
    } else if (type === "tembusan") {
        html = `<p><strong>Tembusan disampaikan kepada Yth.:</strong></p><ol><li>Arsip</li></ol>`;
    } else if (type === "kotak_info") {
        html = `<blockquote><p><strong>Catatan Penting:</strong><br>Tuliskan informasi khusus di sini.</p></blockquote><p></p>`;
    }

    if (html) {
        ed.chain().focus().insertContent(html).run();
    }
}

function insertSymbol(sym) {
    editor.value?.chain().focus().insertContent(sym).run();
    showSymbolGrid.value = false;
}

function handleInsertImage(event) {
    const file = event.target?.files?.[0];
    if (!file || !editor.value) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = new window.Image();
        img.onload = () => {
            const maxW = 540;
            const scale = img.width > maxW ? maxW / img.width : 1;
            const canvas = document.createElement("canvas");
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
            const dataUrl = canvas.toDataURL("image/png");
            editor.value?.chain().focus().setImage({ src: dataUrl }).run();
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
    event.target.value = "";
}

async function copySelection() {
    const ed = editor.value;
    if (!ed) return;
    const { from, to, empty } = ed.state.selection;
    if (empty) return;
    const txt = ed.state.doc.textBetween(from, to, "\n");
    try {
        await navigator.clipboard.writeText(txt);
    } catch {
        // Abaikan jika browser menolak akses clipboard
    }
}

async function cutSelection() {
    await copySelection();
    editor.value?.chain().focus().deleteSelection().run();
}

async function pastePlainText() {
    try {
        const txt = await navigator.clipboard.readText();
        if (txt) {
            editor.value?.chain().focus().insertContent(txt).run();
        }
    } catch {
        // Browser membutuhkan Ctrl+V bila izin clipboard ditolak
    }
}

function selectAllContent() {
    editor.value?.chain().focus().selectAll().run();
}

function runReplaceAll() {
    const ed = editor.value;
    if (!ed || !findQuery.value) return;
    const needle = findQuery.value;
    const replacement = replaceQuery.value ?? "";
    const { tr, doc } = ed.state;
    let count = 0;

    const replacements = [];
    doc.descendants((node, pos) => {
        if (!node.isText || !node.text) return;
        let idx = node.text.indexOf(needle);
        while (idx !== -1) {
            replacements.push({ from: pos + idx, to: pos + idx + needle.length });
            idx = node.text.indexOf(needle, idx + needle.length);
        }
    });

    for (let i = replacements.length - 1; i >= 0; i--) {
        const r = replacements[i];
        tr.insertText(replacement, r.from, r.to);
        count++;
    }

    if (count > 0) {
        ed.view.dispatch(tr);
    }
    findFeedback.value = count > 0 ? `${count} teks diganti` : "Teks tidak ditemukan";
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
    isFullscreen.value = !isFullscreen.value;
}

function syncMetaField(metaKey, newVal) {
    const ed = editor.value;
    if (!ed) return false;
    const { state } = ed;
    const { tr } = state;
    let updated = false;
    const targets = [];

    state.doc.descendants((node, pos) => {
        if (!node.isText) return;
        const mark = node.marks.find((m) => m.type.name === "metaSpan" && m.attrs["data-meta"] === metaKey);
        if (mark) {
            targets.push({ from: pos, to: pos + node.nodeSize, mark });
        }
    });

    for (let i = targets.length - 1; i >= 0; i--) {
        const { from, to, mark } = targets[i];
        const textVal = String(newVal || "");
        tr.replaceWith(from, to, state.schema.text(textVal, [mark]));
        updated = true;
    }

    if (updated) {
        ed.view.dispatch(tr);
    }
    return updated;
}

function insertHtmlSnippet(htmlSnippet) {
    const ed = editor.value;
    if (!ed) return;
    const safeHtml = sanitizeRichHtml(String(htmlSnippet || ""));
    if (!safeHtml) return;
    ed.chain().focus().insertContent(safeHtml).run();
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
                    @click="editor?.chain().focus().undo().run()"
                    :disabled="!editor?.can().undo()"
                    title="Urungkan (Ctrl+Z)"
                    class="p-1.5 rounded-lg text-blue-100 hover:bg-white/15 disabled:opacity-40 cursor-pointer"
                >
                    <Undo2 class="w-3.5 h-3.5" />
                </button>
                <button
                    type="button"
                    aria-label="Ulangi"
                    @click="editor?.chain().focus().redo().run()"
                    :disabled="!editor?.can().redo()"
                    title="Ulangi (Ctrl+Y)"
                    class="p-1.5 rounded-lg text-blue-100 hover:bg-white/15 disabled:opacity-40 cursor-pointer"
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

        <!-- WORD RIBBON TOOLBAR PANEL (TIPTAP) -->
        <div class="relative bg-white border-b border-slate-200 px-2.5 py-2 shrink-0 overflow-x-auto">
            <!-- TAB 1: BERANDA (HOME) -->
            <div v-if="ribbonTab === 'home'" class="flex flex-wrap items-center gap-1.5 min-w-max sm:min-w-0">
                <!-- Clipboard -->
                <div class="flex items-center gap-0.5 pr-2 border-r border-slate-200">
                    <button type="button" aria-label="Salin teks terpilih" @click="copySelection" title="Salin Teks Terpilih" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <Copy class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Potong teks" @click="cutSelection" title="Potong (Cut)" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer">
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
                        <option value="Calibri, sans-serif">Calibri</option>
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

                    <button type="button" aria-label="Tebal" @click="editor?.chain().focus().toggleBold().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('bold') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Tebal (Ctrl+B)">
                        <Bold class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Miring" @click="editor?.chain().focus().toggleItalic().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('italic') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Miring (Ctrl+I)">
                        <Italic class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Garis bawah" @click="editor?.chain().focus().toggleUnderline().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('underline') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Garis Bawah (Ctrl+U)">
                        <UnderlineIcon class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Coret" @click="editor?.chain().focus().toggleStrike().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('strike') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Coret">
                        <Strikethrough class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Subscript" @click="editor?.chain().focus().toggleSubscript().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('subscript') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Subscript">
                        <SubscriptIcon class="w-3.5 h-3.5" />
                    </button>
                    <button type="button" aria-label="Superscript" @click="editor?.chain().focus().toggleSuperscript().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('superscript') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Superscript">
                        <SuperscriptIcon class="w-3.5 h-3.5" />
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
                    <button type="button" aria-label="Bersihkan format" @click="editor?.chain().focus().unsetAllMarks().clearNodes().run()" title="Bersihkan Format" class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer">
                        <RemoveFormatting class="w-3.5 h-3.5" />
                    </button>
                </div>

                <!-- Paragraph Group -->
                <div class="flex flex-wrap items-center gap-0.5 pr-2 border-r border-slate-200">
                    <button type="button" aria-label="Rata kiri" @click="editor?.chain().focus().setTextAlign('left').run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive({ textAlign: 'left' }) ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Rata Kiri"><AlignLeft class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata tengah" @click="editor?.chain().focus().setTextAlign('center').run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive({ textAlign: 'center' }) ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Rata Tengah"><AlignCenter class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata kanan" @click="editor?.chain().focus().setTextAlign('right').run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive({ textAlign: 'right' }) ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Rata Kanan"><AlignRight class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Rata kanan kiri" @click="editor?.chain().focus().setTextAlign('justify').run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive({ textAlign: 'justify' }) ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Rata Kanan-Kiri"><AlignJustify class="w-3.5 h-3.5" /></button>

                    <button type="button" aria-label="Daftar poin" @click="editor?.chain().focus().toggleBulletList().run()" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('bulletList') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Bullet List"><List class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Daftar nomor" @click="toggleOrderedListType('1')" :class="['p-1.5 rounded-lg cursor-pointer', editor?.isActive('orderedList') ? 'bg-indigo-100 text-indigo-800' : 'text-slate-700 hover:bg-slate-100']" title="Nomor 1, 2, 3"><ListOrdered class="w-3.5 h-3.5" /></button>
                    <button type="button" @click="toggleOrderedListType('a')" title="Huruf a, b, c" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">a)</button>
                    <button type="button" @click="toggleOrderedListType('i')" title="Romawi i, ii, iii" class="px-1.5 py-1 rounded-lg text-[10px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">i)</button>
                    <button type="button" aria-label="Tambah indentasi" @click="editor?.chain().focus().indent().run()" title="Tambah Indent" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><IndentIncrease class="w-3.5 h-3.5" /></button>
                    <button type="button" aria-label="Kurangi indentasi" @click="editor?.chain().focus().outdent().run()" title="Kurangi Indent" class="p-1.5 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer"><IndentDecrease class="w-3.5 h-3.5" /></button>

                    <select aria-label="Spasi Baris" :value="activeLineHeight" @change="applyLineHeight($event.target.value)" title="Spasi Baris" class="h-7 py-0 pl-1.5 pr-5 rounded-lg border-slate-200 text-[11px] font-semibold text-slate-700 bg-slate-50 ml-0.5">
                        <option value="1.0">1.0</option>
                        <option value="1.15">1.15</option>
                        <option value="1.5">1.5</option>
                        <option value="1.75">1.75</option>
                        <option value="2.0">2.0</option>
                    </select>
                </div>

                <!-- Styles Gallery + Link + Find/Select -->
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" @click="applyWordPresetStyle('normal')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-medium hover:bg-slate-100 cursor-pointer">Normal</button>
                    <button type="button" @click="applyWordPresetStyle('title')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold hover:bg-slate-100 cursor-pointer">Judul Tengah</button>
                    <button type="button" @click="applyWordPresetStyle('heading')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">Subjudul</button>
                    <button type="button" @click="applyWordPresetStyle('quote')" class="px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] italic hover:bg-slate-100 cursor-pointer">Kutipan</button>

                    <button
                        type="button"
                        @click="openLinkBar"
                        :class="[
                            'inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[11px] font-semibold cursor-pointer',
                            editor?.isActive('link') || showLinkBar ? 'bg-sky-100 border-sky-300 text-sky-900' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100',
                        ]"
                    >
                        <Link2 class="w-3 h-3" /> Tautan
                    </button>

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
            <div v-else-if="ribbonTab === 'insert'" class="flex flex-wrap items-center gap-1.5 min-w-max sm:min-w-0">
                <div class="relative pr-2 border-r border-slate-200">
                    <button
                        type="button"
                        @click="showTableGrid = !showTableGrid; showSymbolGrid = false;"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-800 hover:bg-indigo-100 cursor-pointer"
                    >
                        <TableIcon class="w-4 h-4" />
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
                            Dengan Baris Header Tabel
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-1 pr-2 border-r border-slate-200 text-xs">
                    <button type="button" @click="insertQuickBlock('metadata')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Nomor & Hal</button>
                    <button type="button" @click="insertQuickBlock('kepada')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Kepada Yth.</button>
                    <button type="button" @click="insertQuickBlock('rincian')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Blok Jadwal</button>
                    <button type="button" @click="insertQuickBlock('ttd_tunggal')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ TTD Tunggal</button>
                    <button type="button" @click="insertQuickBlock('ttd_ganda')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ TTD 2 Pihak</button>
                    <button type="button" @click="insertQuickBlock('tembusan')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Tembusan</button>
                    <button type="button" @click="insertQuickBlock('kotak_info')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 font-semibold cursor-pointer">+ Kotak Info</button>
                </div>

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
            <div v-else-if="ribbonTab === 'layout'" class="flex flex-wrap items-center gap-3 text-xs min-w-max sm:min-w-0">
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
            <div v-else class="flex flex-wrap items-center gap-2 text-xs min-w-max sm:min-w-0">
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
                    <button type="button" @click="zoomPercent = Math.max(70, zoomPercent - 10)" aria-label="Perkecil zoom kertas" class="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"><ZoomOut class="w-3.5 h-3.5" /></button>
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

            <!-- BAR KONTEKSTUAL TABEL (TIPTAP NATIVE) -->
            <div
                v-if="isInTable"
                class="mt-2 pt-2 border-t border-indigo-200 bg-indigo-50/70 -mx-2.5 px-2.5 py-1.5 flex flex-wrap items-center gap-1 text-[11px]"
            >
                <span class="font-bold text-indigo-900 mr-1">Alat Tabel:</span>
                <button type="button" @click="modifyActiveTable('addRowAbove')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Baris Atas</button>
                <button type="button" @click="modifyActiveTable('addRowBelow')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Baris Bawah</button>
                <button type="button" @click="modifyActiveTable('addColLeft')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Kolom Kiri</button>
                <button type="button" @click="modifyActiveTable('addColRight')" class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer">+ Kolom Kanan</button>
                <button type="button" @click="modifyActiveTable('mergeCells')" class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer"><TableCellsMerge class="w-3 h-3" /> Gabung Sel</button>
                <button type="button" @click="modifyActiveTable('splitCell')" class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100 cursor-pointer"><TableCellsSplit class="w-3 h-3" /> Pisah Sel</button>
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

            <!-- BAR KONTEKSTUAL GAMBAR -->
            <div
                v-if="isImageSelected"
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

            <!-- BAR TAUTAN / LINK -->
            <div
                v-if="showLinkBar"
                class="mt-2 pt-2 border-t border-sky-200 bg-sky-50 -mx-2.5 px-3 py-1.5 flex flex-wrap items-center gap-2 text-xs"
            >
                <input v-model="linkUrlInput" type="url" placeholder="https://contoh.go.id" class="h-7 rounded-lg border-slate-300 text-xs w-56 sm:w-72" />
                <button type="button" @click="applyLinkUrl" class="px-3 py-1 rounded-lg bg-slate-900 text-white font-bold cursor-pointer">Pasang Tautan</button>
                <button
                    v-if="editor?.isActive('link')"
                    type="button"
                    @click="editor?.chain().focus().unsetLink().run(); showLinkBar = false;"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 text-white font-bold cursor-pointer"
                >
                    <Unlink class="w-3 h-3" /> Hapus Tautan
                </button>
                <button type="button" @click="showLinkBar = false" aria-label="Tutup bar tautan" class="ml-auto p-1 text-slate-600 hover:text-slate-800 cursor-pointer"><X class="w-3.5 h-3.5" /></button>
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

        <!-- WORD WORKSPACE CANVAS + RULER (SKALA DESKTOP TETAP IDENTIK DI HP, BISA DIGESER HORIZONTAL) -->
        <div
            :class="[
                'surat-paper-canvas overflow-auto p-4 sm:p-6 bg-[#e2e8f0]',
                isFullscreen ? 'flex-1' : 'max-h-[560px]',
            ]"
        >
            <div
                class="surat-paper-frame md:mx-auto origin-top-left md:origin-top transition-transform"
                :style="{
                    width: `${paperWidthPx}px`,
                    minWidth: `${paperWidthPx}px`,
                    '--margin-mm': String(marginMm),
                    '--paper-height-px': `${paperHeightPx}px`,
                    zoom: zoomPercent !== 100 ? zoomPercent / 100 : undefined,
                }"
            >
                <!-- Visual Word Horizontal Ruler (1:1 cm scale sama di Desktop & HP) -->
                <div
                    v-if="showRuler"
                    class="flex items-center justify-between surat-paper-ruler bg-slate-50 border border-b-0 border-slate-300 h-5 text-[9px] font-mono text-slate-500 select-none"
                >
                    <span v-for="cm in rulerMarks" :key="cm" class="border-l border-slate-300 pl-0.5 leading-none">
                        {{ cm }}
                    </span>
                </div>

                <!-- White Printable Sheet (Tetap ukuran & proporsi A4/F4 asli Desktop di HP) -->
                <div
                    class="surat-paper-sheet bg-white shadow-md border border-slate-300 text-slate-900"
                    :style="{
                        fontFamily: `'Times New Roman', Times, serif`,
                    }"
                >
                    <!-- Live Kop SPPG Resmi -->
                    <div
                        v-if="showKop"
                        @dblclick="openKopEditor"
                        title="Klik dua kali untuk mengubah teks Kop khusus surat ini"
                        class="pb-2.5 mb-5 border-b-[3px] border-double border-slate-900 cursor-pointer hover:bg-slate-50/60 transition-colors rounded-xs"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div v-if="showLogoKiri" class="w-[68px] h-[68px] shrink-0 flex items-center justify-center">
                                <img :src="logoKiriUrl" alt="Logo Kiri" width="68" height="68" class="max-w-full max-h-full object-contain" />
                            </div>
                            <div class="flex-1 text-center leading-tight min-w-0">
                                <div class="text-[16px] font-bold uppercase tracking-wide text-slate-900">
                                    {{ displayKop.nama_instansi_1 }}
                                </div>
                                <div v-if="displayKop.nama_instansi_2" class="text-[14px] font-bold uppercase text-slate-800 mt-0.5">
                                    {{ displayKop.nama_instansi_2 }}
                                </div>
                                <div v-if="displayKop.alamat_lengkap" class="text-[11.3px] text-slate-700 mt-0.5">
                                    {{ displayKop.alamat_lengkap }}
                                </div>
                                <div v-if="displayKop.kontak" class="text-[10.7px] italic text-slate-600 mt-0.5">
                                    {{ displayKop.kontak }}
                                </div>
                            </div>
                            <div v-if="showLogoKanan" class="w-[64px] h-[64px] shrink-0 flex items-center justify-center">
                                <img :src="logoKananUrl" alt="Logo Kanan" width="64" height="64" class="max-w-full max-h-full object-contain" />
                            </div>
                        </div>
                    </div>

                    <!-- Tiptap Editable Body -->
                    <EditorContent :editor="editor" />
                </div>
            </div>
        </div>

        <!-- WORD STATUS BAR -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 bg-[#f8fafc] border-t border-slate-200 text-[11px] text-slate-600 shrink-0 select-none">
            <div class="flex items-center gap-3">
                <span class="font-bold tabular-nums">{{ wordCount }} Kata</span>
                <span class="tabular-nums">{{ charCount }} Karakter</span>
                <span class="hidden sm:inline text-slate-600">Tiptap Rich Editor • Bahasa Indonesia</span>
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
.surat-paper-canvas {
    -webkit-overflow-scrolling: touch;
}
.surat-paper-ruler {
    padding-left: calc(var(--margin-mm) * 3.7795px);
    padding-right: calc(var(--margin-mm) * 3.7795px);
}
.surat-paper-sheet {
    padding-top: 45px;
    padding-bottom: 68px;
    padding-left: calc(var(--margin-mm) * 3.7795px);
    padding-right: calc(var(--margin-mm) * 3.7795px);
    min-height: var(--paper-height-px);
}
.rich-surat-content :deep(p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    color: #94a3b8;
    font-style: italic;
    pointer-events: none;
    float: left;
    height: 0;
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
    background: #eff6ff;
    color: #1e293b;
}
.rich-surat-content :deep(p) {
    margin: 4px 0;
}
.rich-surat-content :deep(a) {
    color: #1d4ed8;
    text-decoration: underline;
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
    table-layout: fixed;
}
.rich-surat-content :deep(table[border="1"] td),
.rich-surat-content :deep(table[border="1"] th) {
    border: 1px solid #475569;
    padding: 5px 8px;
}
.rich-surat-content :deep(td),
.rich-surat-content :deep(th) {
    vertical-align: top;
    word-break: break-word;
    min-width: 24px;
    position: relative;
}
.rich-surat-content :deep(.selectedCell::after) {
    content: "";
    position: absolute;
    inset: 0;
    background: rgba(99, 102, 241, 0.14);
    pointer-events: none;
}
.rich-surat-content :deep(img) {
    cursor: pointer;
    border-radius: 2px;
}
.rich-surat-content :deep(img.ProseMirror-selectednode) {
    outline: 2px solid #3b82f6;
}
</style>
