<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import { router } from "@inertiajs/vue3";
import { registerPopstateGuard } from "@/Services/formNavigationGuard";
import axios from "axios";
import ExcelJS from "exceljs";
import {
    Plus,
    Trash2,
    Download,
    Copy,
    Scissors,
    ArrowRightLeft,
    Undo2,
    Redo2,
    Search,
    CheckCircle2,
    Loader2,
    AlertCircle,
    AlertTriangle,
    RefreshCw,
    Users,
    ClipboardPaste,
    X,
} from "lucide-vue-next";

const props = defineProps({
    kelompok: { type: Object, required: true },
    schema: { type: Object, required: true },
    initialRowsBySheet: { type: Object, required: true },
    initialSyncTimestamp: { type: String, required: true },
    bulkUpsertUrl: { type: String, required: true },
    destroyRowsUrl: { type: String, required: true },
    changesUrl: { type: String, required: true },
    canAdd: { type: Boolean, default: true },
    canEdit: { type: Boolean, default: true },
    canDelete: { type: Boolean, default: true },
    editorName: { type: String, default: "" },
});

const emit = defineEmits(["rows-updated", "share-config-updated", "link-revoked", "total-filled-change"]);

const sheetNames = computed(() => Object.keys(props.schema?.sheets || {}));
const activeSheet = ref(sheetNames.value[0] || "");

const rowsBySheet = ref({});
const syncTimestamp = ref(props.initialSyncTimestamp);
const searchQuery = ref("");
const selectedUids = ref(new Set());
const saveState = ref("saved"); // 'saved' | 'saving' | 'error'
const saveMessage = ref("Tersimpan otomatis");
const isPolling = ref(false);

// Active cell & formula bar state
const activeCell = ref({
    displayIdx: null,
    rowIdx: null,
    colIdx: null,
    rowUid: null,
    colKey: null,
});

// Undo / Redo stacks (multi-step)
const undoStack = ref([]);
const redoStack = ref([]);
let cellSnapshotBeforeEdit = null;

// Realtime collaborator presence
const viewerId = (() => {
    const key = "bnba_viewer_session_id";
    let id = sessionStorage.getItem(key);
    if (!id) {
        id = "v_" + Math.random().toString(36).slice(2, 10);
        sessionStorage.setItem(key, id);
    }
    return id;
})();
const activeUsers = ref([]);

let localKeyCounter = 0;
function nextLocalKey() {
    localKeyCounter += 1;
    return `lk_${localKeyCounter}`;
}

function cloneSheetRows(list) {
    return (list || []).map((r) => ({
        ...r,
        _localKey: r._localKey || r.uid || r.client_key || nextLocalKey(),
        data: { ...(r.data || {}) },
    }));
}

function cloneRows(source) {
    const out = {};
    for (const name of Object.keys(source || {})) {
        out[name] = cloneSheetRows(source[name]);
    }
    return out;
}

watch(
    () => props.initialRowsBySheet,
    (val) => {
        rowsBySheet.value = cloneRows(val);
        if (!sheetNames.value.includes(activeSheet.value)) {
            activeSheet.value = sheetNames.value[0] || "";
        }
    },
    { immediate: true }
);

const activeColumns = computed(() => {
    return props.schema?.sheets?.[activeSheet.value] || [];
});

const activeRows = computed(() => {
    return rowsBySheet.value[activeSheet.value] || [];
});

function getSheetFilledCount(sheetName) {
    const list = rowsBySheet.value[sheetName] || [];
    return list.filter((r) => {
        const d = r?.data || {};
        return (
            String(d.nama || "").trim() !== "" ||
            String(d.nik || "").trim() !== "" ||
            String(d.nisn || "").trim() !== "" ||
            String(d.nip || "").trim() !== ""
        );
    }).length;
}

function getSheetTarget(sheetName) {
    return Number(props.schema?.targets_by_sheet?.[sheetName] || 0);
}

function getSheetStatus(sheetName) {
    const filled = getSheetFilledCount(sheetName);
    const target = getSheetTarget(sheetName);
    if (target <= 0) {
        return { filled, target, state: "none", diff: 0 };
    }
    if (filled === target) {
        return { filled, target, state: "match", diff: 0 };
    }
    if (filled > target) {
        return { filled, target, state: "over", diff: filled - target };
    }
    return { filled, target, state: "under", diff: target - filled };
}

const activeSheetStatus = computed(() => getSheetStatus(activeSheet.value));

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return activeRows.value
        .map((row, idx) => ({ row, idx }))
        .filter(({ row }) => {
            if (!q) return true;
            return activeColumns.value.some((col) =>
                String(row.data?.[col.key] || "")
                    .toLowerCase()
                    .includes(q)
            );
        });
});

function colIndexToLetter(index) {
    let letter = "";
    let n = index;
    while (n >= 0) {
        letter = String.fromCharCode((n % 26) + 65) + letter;
        n = Math.floor(n / 26) - 1;
    }
    return letter;
}

const activeCellAddress = computed(() => {
    if (activeCell.value.rowIdx === null || activeCell.value.colIdx === null) {
        return "—";
    }
    return `${colIndexToLetter(activeCell.value.colIdx)}${activeCell.value.rowIdx + 1}`;
});

const activeCellValue = computed(() => {
    if (activeCell.value.rowIdx === null || !activeCell.value.colKey) {
        return "";
    }
    const row = activeRows.value[activeCell.value.rowIdx];
    return row?.data?.[activeCell.value.colKey] || "";
});

const activeCellError = computed(() => {
    if (activeCell.value.rowIdx === null || activeCell.value.colIdx === null) {
        return "";
    }
    const row = activeRows.value[activeCell.value.rowIdx];
    const col = activeColumns.value[activeCell.value.colIdx];
    if (!row || !col) return "";
    return getCellError(row, col);
});

const hoveredCell = ref({ rowIdx: null, colIdx: null });

const otherCollaborators = computed(() => {
    return activeUsers.value.filter((u) => u.viewer_id !== viewerId);
});

const collaboratorCellMap = computed(() => {
    const map = new Map();
    for (const u of otherCollaborators.value) {
        if (u.sheet === activeSheet.value && u.row_uid && u.col_key) {
            map.set(`${u.row_uid}::${u.col_key}`, u);
        }
    }
    return map;
});

function getCollaboratorOnCell(rowUid, colKey) {
    if (!rowUid || !colKey) return null;
    return collaboratorCellMap.value.get(`${rowUid}::${colKey}`) || null;
}

// Undo / Redo helpers
function pushUndoSnapshot(sheetName, snapshotRows) {
    undoStack.value.push({
        sheetName,
        rows: cloneSheetRows(snapshotRows),
    });
    if (undoStack.value.length > 40) {
        undoStack.value.shift();
    }
    redoStack.value = [];
}

async function applyUndoRedoEntry(entry, oppositeStack) {
    const sheetName = entry.sheetName;
    const current = cloneSheetRows(rowsBySheet.value[sheetName] || []);
    oppositeStack.value.push({
        sheetName,
        rows: current,
    });

    const targetUidSet = new Set(entry.rows.map((r) => r.uid).filter(Boolean));
    const currentUidSet = new Set(current.map((r) => r.uid).filter(Boolean));
    const removedUids = Array.from(currentUidSet).filter((uid) => !targetUidSet.has(uid));

    // Batalkan antrean simpan untuk baris pada sheet ini yang ikut dibatalkan
    for (const [k, item] of pendingQueue.entries()) {
        if (item.sheetName === sheetName) {
            pendingQueue.delete(k);
        }
    }

    const nextRows = cloneSheetRows(entry.rows).map((r) => {
        if (r.uid && !currentUidSet.has(r.uid)) {
            return {
                ...r,
                uid: null,
                client_key: makeClientKey(),
            };
        }
        return r;
    });

    rowsBySheet.value[sheetName] = nextRows;
    activeSheet.value = sheetName;
    localMutationEpoch += 1;

    if (removedUids.length > 0 && props.destroyRowsUrl) {
        removedUids.forEach((u) => recentlyDeletedUids.add(u));
        isDeleting = true;
        saveState.value = "saving";
        saveMessage.value = "Menghapus baris undo...";
        try {
            for (let i = 0; i < removedUids.length; i += 500) {
                await axios.delete(props.destroyRowsUrl, {
                    data: {
                        uids: removedUids.slice(i, i + 500),
                        editor_name: props.editorName || undefined,
                    },
                });
            }
        } catch {
            // Abaikan error sementara; akan tersinkron ulang
        } finally {
            isDeleting = false;
            setTimeout(() => {
                removedUids.forEach((u) => recentlyDeletedUids.delete(u));
            }, 15000);
        }
    }

    nextRows.forEach((r, idx) => {
        const hasVal = Object.values(r?.data || {}).some((v) => String(v ?? "").trim() !== "");
        if (!r.uid && !hasVal) {
            return;
        }
        queueRowSave(sheetName, r, idx, null, true);
    });
}

function performUndo() {
    if (!props.canEdit || undoStack.value.length === 0) return;
    const entry = undoStack.value.pop();
    applyUndoRedoEntry(entry, redoStack);
}

function performRedo() {
    if (!props.canEdit || redoStack.value.length === 0) return;
    const entry = redoStack.value.pop();
    applyUndoRedoEntry(entry, undoStack);
}

// Context menu untuk sisipkan baris di posisi mana saja
const rowContextMenu = ref({
    open: false,
    x: 0,
    y: 0,
    rowIdx: null,
});

function openRowContextMenu(e, rowIdx) {
    e.preventDefault();
    rowContextMenu.value = {
        open: true,
        x: Math.min(e.clientX, window.innerWidth - 260),
        y: Math.min(e.clientY, window.innerHeight - 320),
        rowIdx,
    };
}

function closeRowContextMenu() {
    rowContextMenu.value.open = false;
}

function insertRowAt(targetIdx, focusColIdx = 0) {
    if (!props.canAdd) return;
    const sheetName = activeSheet.value;
    if (!rowsBySheet.value[sheetName]) {
        rowsBySheet.value[sheetName] = [];
    }
    const list = rowsBySheet.value[sheetName];
    pushUndoSnapshot(sheetName, list);

    const defaultData = {};
    if (detectSheetKindClient(sheetName) === "kader") {
        defaultData.status_penerima = "Nonaktif";
    } else {
        defaultData.status_penerima = "Aktif";
    }
    const safeIdx = Math.max(0, Math.min(targetIdx, list.length));
    const newRow = {
        _localKey: nextLocalKey(),
        uid: null,
        client_key: makeClientKey(),
        sub_kategori: sheetName,
        urutan: safeIdx,
        version: 1,
        data: defaultData,
    };
    list.splice(safeIdx, 0, newRow);

    // Re-index urutan mulai dari posisi sisipan agar urutan DB tetap sinkron
    for (let i = safeIdx; i < list.length; i++) {
        list[i].urutan = i;
        queueRowSave(sheetName, list[i], i, i === safeIdx ? null : [], true);
    }

    closeRowContextMenu();
    setTimeout(() => {
        const displayIdx = filteredRows.value.findIndex((x) => x.idx === safeIdx);
        if (displayIdx !== -1) {
            focusCell(displayIdx, focusColIdx);
        }
    }, 30);
}

// Pending dirty rows queue
const pendingQueue = new Map();
let flushTimer = null;
let pollTimer = null;

function makeClientKey() {
    return "ck_" + Math.random().toString(36).slice(2, 11);
}

function normalizeGender(val) {
    const v = String(val || "")
        .trim()
        .toLowerCase();
    if (v === "l" || v.startsWith("laki") || v === "lk") return "L";
    if (v === "p" || v.startsWith("perempuan") || v === "pr") return "P";
    return "";
}

function normalizeAgama(val, options = []) {
    const v = String(val || "").trim().toLowerCase();
    if (!v) return "";
    for (const opt of options) {
        if (opt.toLowerCase() === v) return opt;
    }
    if (v.includes("protestan") || v.includes("kristen")) return "Kristen";
    if (v.includes("katolik")) return "Katolik";
    if (v.includes("budha") || v.includes("buddha")) return "Buddha";
    if (v.includes("konghucu") || v.includes("khonghucu")) return "Konghucu";
    return "";
}

function normalizeKelas(val, options = []) {
    const v = String(val || "").trim().toLowerCase();
    if (!v) return "";
    for (const opt of options) {
        if (opt.toLowerCase() === v) return opt;
    }
    // Cocokkan angka kelas misal "10" -> "Kelas 10", atau "1-C" / "10A" -> "Kelas 1" / "Kelas 10"
    for (const opt of options) {
        if (opt.toLowerCase().replace(/^kelas\s+/i, "") === v.replace(/^kelas\s+/i, "")) {
            return opt;
        }
    }
    const numMatch = v.match(/\b(\d{1,2})\b/);
    let gradeNum = numMatch ? numMatch[1] : null;
    if (!gradeNum) {
        const romMatch = v.match(/\b(xii|xi|x|ix|viii|vii|vi|v|iv|iii|ii|i)\b/i);
        if (romMatch) {
            const romMap = { xii: "12", xi: "11", x: "10", ix: "9", viii: "8", vii: "7", vi: "6", v: "5", iv: "4", iii: "3", ii: "2", i: "1" };
            gradeNum = romMap[romMatch[1].toLowerCase()] || null;
        }
    }
    if (gradeNum) {
        for (const opt of options) {
            const optNum = opt.match(/\b(\d{1,2})\b/);
            if (optNum && optNum[1] === gradeNum) return opt;
        }
    }
    return "";
}

function normalizeDateInput(val) {
    const raw = String(val || "").trim();
    if (!raw) return "";
    // YYYY-MM-DD -> DD-MM-YYYY
    const iso = raw.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$/);
    if (iso) {
        return `${iso[3].padStart(2, "0")}-${iso[2].padStart(2, "0")}-${iso[1]}`;
    }
    // DD/MM/YYYY -> DD-MM-YYYY
    const dmy = raw.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
    if (dmy) {
        return `${dmy[1].padStart(2, "0")}-${dmy[2].padStart(2, "0")}-${dmy[3]}`;
    }
    return raw.replace(/[^0-9-]/g, "").slice(0, 10);
}

function isValidDdMmYyyy(val) {
    const m = String(val || "").match(/^(0[1-9]|[12]\d|3[01])-(0[1-9]|1[0-2])-(\d{4})$/);
    if (!m) return false;
    const day = Number(m[1]);
    const month = Number(m[2]);
    const year = Number(m[3]);
    if (year < 1920 || year > 2100) return false;
    const dt = new Date(year, month - 1, day);
    return (
        dt.getFullYear() === year &&
        dt.getMonth() === month - 1 &&
        dt.getDate() === day
    );
}

function formatDateMask(val, prevVal = "") {
    const raw = String(val ?? "");
    // Ambil hanya angka maksimal 8 digit
    let digits = raw.replace(/\D/g, "").slice(0, 8);

    // Jika user sedang menekan Backspace tepat setelah tanda '-', hapus 1 digit terakhir
    if (
        prevVal &&
        raw.length < prevVal.length &&
        prevVal.endsWith("-") &&
        digits === prevVal.replace(/\D/g, "")
    ) {
        digits = digits.slice(0, -1);
    }

    // Validasi langsung digit DD (01-31) dan MM (01-12) saat mengetik
    if (digits.length >= 1 && Number(digits[0]) > 3) {
        digits = digits.slice(0, 0);
    }
    if (digits.length >= 2) {
        const dd = Number(digits.slice(0, 2));
        if (dd === 0 || dd > 31) {
            digits = digits.slice(0, 1);
        }
    }
    if (digits.length >= 3 && Number(digits[2]) > 1) {
        digits = digits.slice(0, 2);
    }
    if (digits.length >= 4) {
        const mm = Number(digits.slice(2, 4));
        if (mm === 0 || mm > 12) {
            digits = digits.slice(0, 3);
        }
    }

    if (digits.length <= 2) {
        return digits.length === 2 && raw.length >= prevVal.length
            ? `${digits}-`
            : digits;
    }
    if (digits.length <= 4) {
        return digits.length === 4 && raw.length >= prevVal.length
            ? `${digits.slice(0, 2)}-${digits.slice(2)}-`
            : `${digits.slice(0, 2)}-${digits.slice(2)}`;
    }
    return `${digits.slice(0, 2)}-${digits.slice(2, 4)}-${digits.slice(4)}`;
}

function normalizeStatusPenerima(val, options = ["Aktif", "Nonaktif"]) {
    const low = String(val || "").trim().toLowerCase();
    if (!low) return "";
    if (low === "aktif") return options.find((o) => o.toLowerCase() === "aktif") || "Aktif";
    if (["nonaktif", "non aktif", "non-aktif", "tidak aktif"].includes(low)) {
        return options.find((o) => o.toLowerCase() === "nonaktif") || "Nonaktif";
    }
    return "";
}

function sanitizeCellValue(col, val, prevVal = "") {
    const str = String(val ?? "");
    if (col.type === "nik") {
        if (str.includes("*")) return str; // masked NIK
        return str.replace(/\D/g, "").slice(0, 16);
    }
    if (col.type === "digits") {
        return str.replace(/\D/g, "");
    }
    if (col.type === "name") {
        return str.replace(/[0-9]/g, "");
    }
    if (col.type === "date") {
        return formatDateMask(str, prevVal);
    }
    if (col.type === "gender") {
        return normalizeGender(str);
    }
    if (col.type === "agama") {
        return normalizeAgama(str, col.options || []);
    }
    if (col.type === "kelas") {
        return normalizeKelas(str, col.options || []);
    }
    if (col.type === "status_penerima") {
        if (col.locked && col.default) return col.default;
        return normalizeStatusPenerima(str, col.options || ["Aktif", "Nonaktif"]);
    }
    return str;
}

function rowHasAnyValue(row) {
    return activeColumns.value.some(
        (c) => String(row?.data?.[c.key] || "").trim() !== ""
    );
}

const duplicateNikCounts = computed(() => {
    const counts = {};
    for (const sName of sheetNames.value) {
        for (const r of rowsBySheet.value[sName] || []) {
            const nik = String(r?.data?.nik || "").trim();
            if (nik && !nik.includes("*")) {
                counts[nik] = (counts[nik] || 0) + 1;
            }
        }
    }
    return counts;
});

function getCellError(row, col) {
    const val = String(row?.data?.[col.key] || "").trim();
    const hasData = rowHasAnyValue(row);
    if (!hasData) return "";

    if (col.required && !val) {
        return `${col.label} wajib diisi`;
    }
    if (!val) return "";

    if (col.type === "nik" && !val.includes("*")) {
        if (!/^\d{16}$/.test(val)) {
            return "NIK wajib tepat 16 digit angka";
        }
        if (!row?._isPreview && (duplicateNikCounts.value[val] || 0) > 1) {
            return "NIK duplikat / sama dengan baris lain";
        }
    }
    if (col.type === "digits") {
        if (!/^\d+$/.test(val)) {
            return `${col.label} hanya boleh berisi angka`;
        }
    }
    if (col.type === "name") {
        if (/[0-9]/.test(val)) {
            return `${col.label} hanya boleh huruf (tanpa angka)`;
        }
    }
    if (col.type === "date") {
        if (!isValidDdMmYyyy(val)) {
            return "Tanggal wajib format DD-MM-YYYY yang valid";
        }
    }
    if (col.type === "gender") {
        if (val !== "L" && val !== "P") {
            return "Jenis kelamin wajib L atau P";
        }
    }
    if (col.type === "agama") {
        if (!(col.options || []).includes(val)) {
            return "Agama harus sesuai pilihan dropdown";
        }
    }
    if (col.type === "kelas") {
        if ((col.options || []).length > 0 && !(col.options || []).includes(val)) {
            return "Kelas harus sesuai sub-kategori KPM";
        }
    }
    if (col.type === "status_penerima") {
        if (!(col.options || ["Aktif", "Nonaktif"]).includes(val)) {
            return "Status Penerima wajib Aktif atau Nonaktif";
        }
    }
    if (col.type === "alergi") {
        const opts = col.options || [];
        const optsLower = new Set(opts.map((o) => o.toLowerCase()));
        const tokens = parseAlergiTokens(val, opts);
        if (hasAlergiNonCommaSeparator(val, opts) && tokens.length >= 2) {
            return `Gunakan koma sebagai pemisah — apakah yang dimaksud "${tokens.join(", ")}"?`;
        }
        // Cek apakah ada token yang merupakan frasa/kata yang sangat dekat dengan opsi resmi (mis. "Seafood (Udang)", "Telor", "Ayam")
        const closeToStandard = tokens.filter((t) => {
            if (optsLower.has(t.toLowerCase())) return false;
            const tl = t.toLowerCase();
            if (opts.some((o) => tl.includes(o.toLowerCase()))) return true;
            const matches = getSmartAlergiMatches(t, opts);
            return matches.some(
                (m) =>
                    m.score >= 90 &&
                    (m.reason === "Sinonim" || m.reason === "Cocok Kata" || m.reason === "Mirip Ejaan")
            );
        });
        if (closeToStandard.length > 0) {
            return `Istilah alergi "${closeToStandard.join(", ")}" belum sesuai daftar standar — pilih saran yang dimaksud`;
        }
        return "";
    }
    return "";
}

const validationErrorsList = computed(() => {
    const list = [];
    for (const sName of sheetNames.value) {
        const cols = props.schema?.sheets?.[sName] || [];
        const rows = rowsBySheet.value[sName] || [];
        rows.forEach((row, rowIdx) => {
            cols.forEach((col, colIdx) => {
                const message = getCellError(row, col);
                if (message) {
                    list.push({
                        sheet: sName,
                        rowIdx,
                        colIdx,
                        address: `${colIndexToLetter(colIdx)}${rowIdx + 1}`,
                        colLabel: col.label,
                        rowName: row.data?.nama || `Baris ${rowIdx + 1}`,
                        message,
                    });
                }
            });
        });
    }
    return list;
});

const validationErrorCountBySheet = computed(() => {
    const map = {};
    for (const item of validationErrorsList.value) {
        map[item.sheet] = (map[item.sheet] || 0) + 1;
    }
    return map;
});

const totalValidationErrors = computed(() => validationErrorsList.value.length);
const showErrorDrawer = ref(false);
const showCollaboratorsDropdown = ref(false);

function jumpToCollaborator(u) {
    showCollaboratorsDropdown.value = false;
    if (u.sheet && sheetNames.value.includes(u.sheet)) {
        activeSheet.value = u.sheet;
    }
    if (u.row_uid && u.col_key) {
        setTimeout(() => {
            const list = rowsBySheet.value[activeSheet.value] || [];
            const rowIdx = list.findIndex((r) => r.uid === u.row_uid);
            const colIdx = activeColumns.value.findIndex(
                (c) => c.key === u.col_key
            );
            if (rowIdx !== -1 && colIdx !== -1) {
                const displayIdx = filteredRows.value.findIndex(
                    (x) => x.idx === rowIdx
                );
                if (displayIdx !== -1) {
                    const el = document.querySelector(
                        `[data-bnba-cell="${displayIdx}-${colIdx}"]`
                    );
                    if (el) {
                        el.scrollIntoView({
                            behavior: "smooth",
                            block: "center",
                            inline: "center",
                        });
                    }
                }
            }
        }, 40);
    }
}

function jumpToCellError(errItem) {
    if (errItem.sheet && sheetNames.value.includes(errItem.sheet) && activeSheet.value !== errItem.sheet) {
        activeSheet.value = errItem.sheet;
    }
    // Jika sedang ada filter pencarian, pastikan sel tetap terlihat
    const displayIdx = filteredRows.value.findIndex(
        (x) => x.idx === errItem.rowIdx
    );
    if (displayIdx === -1) {
        searchQuery.value = "";
    }
    showErrorDrawer.value = false;
    setTimeout(() => {
        const targetDisplayIdx = filteredRows.value.findIndex(
            (x) => x.idx === errItem.rowIdx
        );
        if (targetDisplayIdx !== -1) {
            const el = document.querySelector(
                `[data-bnba-cell="${targetDisplayIdx}-${errItem.colIdx}"]`
            );
            if (el) {
                el.scrollIntoView({ behavior: "smooth", block: "center", inline: "center" });
                el.focus();
            }
        }
    }, 30);
}

function parseTsv(text) {
    const rows = [];
    let row = [];
    let cell = "";
    let inQuotes = false;

    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        const next = text[i + 1];

        if (inQuotes) {
            if (ch === '"' && next === '"') {
                cell += '"';
                i++;
            } else if (ch === '"') {
                inQuotes = false;
            } else {
                cell += ch;
            }
        } else {
            if (ch === '"') {
                inQuotes = true;
            } else if (ch === "\t") {
                row.push(cell);
                cell = "";
            } else if (ch === "\r" && next === "\n") {
                row.push(cell);
                rows.push(row);
                row = [];
                cell = "";
                i++;
            } else if (ch === "\n" || ch === "\r") {
                row.push(cell);
                rows.push(row);
                row = [];
                cell = "";
            } else {
                cell += ch;
            }
        }
    }
    if (cell.length > 0 || row.length > 0) {
        row.push(cell);
        rows.push(row);
    }

    return rows.filter((r) => r.some((c) => c.trim() !== ""));
}

function queueRowSave(sheetName, rowObj, rowIndex, changedCols = null, includeUrutan = false) {
    if (!props.canEdit) return;
    if (!rowObj.uid && !rowObj.client_key) {
        rowObj.client_key = makeClientKey();
    }
    const key = sheetName + "::" + (rowObj.uid || rowObj.client_key);
    const existing = pendingQueue.get(key);
    const dirtyCols = existing?.dirtyCols ? new Set(existing.dirtyCols) : new Set();

    if (Array.isArray(changedCols)) {
        changedCols.forEach((c) => dirtyCols.add(c));
    } else if (typeof changedCols === "string" && changedCols) {
        dirtyCols.add(changedCols);
    } else {
        // Semua kolom (misal baris baru / undo / paste)
        activeColumns.value.forEach((c) => dirtyCols.add(c.key));
    }

    pendingQueue.set(key, {
        sheetName,
        rowObj,
        urutan: rowIndex,
        includeUrutan: Boolean(existing?.includeUrutan || includeUrutan || !rowObj.uid),
        dirtyCols,
    });

    saveState.value = "saving";
    saveMessage.value = "Menyimpan...";
    localMutationEpoch += 1;
    clearTimeout(flushTimer);
    flushTimer = setTimeout(() => {
        flushPending();
    }, 1500);
}

function isCellDirtyInQueue(sheetName, rowUid, colKey) {
    if (!rowUid || !colKey) return false;
    const item = pendingQueue.get(`${sheetName}::${rowUid}`);
    if (!item || !item.dirtyCols) return false;
    return item.dirtyCols.has(colKey);
}

let isFlushing = false;
let isDeleting = false;
let localMutationEpoch = 0;
const recentlyDeletedUids = new Set();

async function flushPending() {
    if (isFlushing || pendingQueue.size === 0) return;
    isFlushing = true;

    const bySheet = new Map();
    const sentSnapshots = new Map();
    for (const [k, item] of pendingQueue.entries()) {
        if (!bySheet.has(item.sheetName)) {
            bySheet.set(item.sheetName, []);
        }
        // Simpan snapshot data yang dikirim agar bisa tahu jika user mengetik lagi saat request berjalan
        sentSnapshots.set(k, JSON.stringify(item.rowObj.data || {}));
        bySheet.get(item.sheetName).push(item);
        pendingQueue.delete(k);
    }

    try {
        for (const [sheetName, items] of bySheet.entries()) {
            for (let i = 0; i < items.length; i += 300) {
                const chunk = items.slice(i, i + 300);
                const payload = {
                    sub_kategori: sheetName,
                    editor_name: props.editorName || undefined,
                    rows: chunk.map((it) => {
                        const fullData = it.rowObj.data || {};
                        let partialData = fullData;
                        if (it.rowObj.uid && it.dirtyCols && it.dirtyCols.size > 0) {
                            partialData = {};
                            for (const colKey of it.dirtyCols) {
                                if (Object.prototype.hasOwnProperty.call(fullData, colKey)) {
                                    partialData[colKey] = fullData[colKey];
                                }
                            }
                        }
                        return {
                            uid: it.rowObj.uid || null,
                            client_key: it.rowObj.client_key || null,
                            urutan: it.includeUrutan ? it.urutan : null,
                            version: it.rowObj.version || null,
                            data: partialData,
                        };
                    }),
                };

                const { data } = await axios.post(props.bulkUpsertUrl, payload);
                // Jangan majukan syncTimestamp di sini agar perubahan dari pengguna lain sebelumnya tetap ikut terambil di pollChanges() berikutnya!

                const list = rowsBySheet.value[sheetName] || [];
                const orphanedUids = [];
                for (const saved of data.saved || []) {
                    const idx = list.findIndex(
                        (r) =>
                            (saved.uid && r.uid === saved.uid) ||
                            (saved.client_key && r.client_key === saved.client_key)
                    );
                    if (idx !== -1) {
                        // Update metadata SAJA tanpa menimpa r.data agar ketikan user yang sedang berjalan tidak pernah hilang!
                        list[idx].uid = saved.uid;
                        list[idx].urutan = saved.urutan ?? list[idx].urutan;
                        list[idx].version = saved.version;
                        list[idx].updated_at = saved.updated_at;
                        list[idx].updated_by_name = saved.updated_by_name;
                        delete list[idx].client_key;

                        // Hapus duplikat jika ada baris lain dengan uid yang sama
                        for (let j = list.length - 1; j >= 0; j--) {
                            if (j !== idx && list[j].uid === saved.uid) {
                                list.splice(j, 1);
                            }
                        }

                        if (
                            activeCell.value.rowIdx === idx &&
                            activeSheet.value === sheetName
                        ) {
                            activeCell.value.rowUid = saved.uid;
                        }
                    } else if (saved.uid) {
                        // Baris sudah di-Undo atau dihapus user saat request simpan masih berjalan
                        orphanedUids.push(saved.uid);
                    }
                }
                if (orphanedUids.length > 0 && props.destroyRowsUrl) {
                    orphanedUids.forEach((u) => recentlyDeletedUids.add(u));
                    try {
                        for (let j = 0; j < orphanedUids.length; j += 500) {
                            await axios.delete(props.destroyRowsUrl, {
                                data: {
                                    uids: orphanedUids.slice(j, j + 500),
                                    editor_name: props.editorName || undefined,
                                },
                            });
                        }
                    } catch {
                        // Abaikan jika gagal sementara
                    } finally {
                        setTimeout(() => {
                            orphanedUids.forEach((u) => recentlyDeletedUids.delete(u));
                        }, 15000);
                    }
                }

                if ((data.conflicts || []).length > 0) {
                    for (const c of data.conflicts) {
                        const idx = list.findIndex((r) => r.uid === c.uid);
                        if (idx !== -1 && c.server_row) {
                            // Jangan timpa baris yang sedang aktif difokuskan user
                            if (activeCell.value.rowUid !== c.uid) {
                                list[idx].version = c.server_row.version;
                                list[idx].data = { ...c.server_row.data };
                            } else {
                                list[idx].version = c.server_row.version;
                            }
                        }
                    }
                }
            }
        }

        if (pendingQueue.size > 0) {
            // Ada ketikan baru selama request berjalan — jadwalkan simpan berikutnya
            flushTimer = setTimeout(() => flushPending(), 400);
        } else {
            saveState.value = "saved";
            saveMessage.value = "Tersimpan otomatis";
            emit("rows-updated", rowsBySheet.value);
        }
    } catch (err) {
        saveState.value = "error";
        const status = err?.response?.status;
        if (status === 403 || status === 422) {
            saveMessage.value =
                err?.response?.data?.message || "Data tidak valid";
        } else {
            saveMessage.value = "Gagal menyimpan perubahan, coba lagi";
        }
    } finally {
        isFlushing = false;
    }
}

function handleCellFocus(displayIdx, rowIdx, colIdx, row, col) {
    activeCell.value = {
        displayIdx,
        rowIdx,
        colIdx,
        rowUid: row.uid || null,
        colKey: col.key,
    };
    cellSnapshotBeforeEdit = {
        sheetName: activeSheet.value,
        rows: cloneSheetRows(rowsBySheet.value[activeSheet.value] || []),
        dirty: false,
    };

    if (props.canEdit && col.type === "alergi") {
        openAlergiPopover(displayIdx, rowIdx, colIdx, row, col);
    } else {
        alergiPopover.value.open = false;
    }
}

const alergiPopover = ref({
    open: false,
    displayIdx: -1,
    rowIdx: -1,
    colIdx: -1,
    row: null,
    col: null,
    top: 0,
    left: 0,
    width: 260,
});

const ALERGI_MULTI_SEP_RE =
    /(?:[,;&+|\n]+|\s+(?:dan|serta|sama|atau|dengan|dg)\s+|\s*\/\s*)/i;

function splitAlergiRaw(raw, options = []) {
    const str = String(raw ?? "").trim();
    if (!str || ["-", "tidak ada", "nihil", "none", "normal"].includes(str.toLowerCase())) {
        return [];
    }

    // Lindungi opsi resmi yang mengandung "/" atau "dan" sebelum dipecah
    let protectedStr = str;
    const placeholders = [];
    const protectedOptions = [...options].sort((a, b) => b.length - a.length);
    for (const opt of protectedOptions) {
        if (opt.includes("/") || /\s+dan\s+/i.test(opt)) {
            const escaped = opt.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
            const re = new RegExp(escaped, "gi");
            protectedStr = protectedStr.replace(re, (m) => {
                const key = `__ALRG_${placeholders.length}__`;
                placeholders.push({ key, val: opt });
                return key;
            });
        }
    }

    const rawParts = protectedStr.split(ALERGI_MULTI_SEP_RE);
    const out = [];
    for (let part of rawParts) {
        part = part.trim();
        for (const ph of placeholders) {
            part = part.replace(ph.key, ph.val);
        }
        const lower = part.toLowerCase();
        if (!part || ["-", "tidak ada", "nihil", "none", "normal"].includes(lower)) {
            continue;
        }
        // Jika berisi beberapa kata tanpa pemisah (mis. "Ayam Telur"), cek apakah tiap kata adalah alergen dikenal
        if (
            !options.some((o) => o.toLowerCase() === lower) &&
            !ALERGI_SYNONYM_MAP[lower] &&
            part.includes(" ")
        ) {
            const words = part.split(/\s+/).filter(Boolean);
            const allWordsKnown =
                words.length >= 2 &&
                words.every((w) => {
                    const wl = stripAlergiNoise(w).toLowerCase();
                    return (
                        options.some((o) => o.toLowerCase() === wl) ||
                        Boolean(ALERGI_SYNONYM_MAP[wl])
                    );
                });
            if (allWordsKnown) {
                out.push(...words);
                continue;
            }
        }
        out.push(part);
    }
    return out;
}

function hasAlergiNonCommaSeparator(raw, options = []) {
    const str = String(raw ?? "").trim();
    if (!str) return false;
    let protectedStr = str;
    const protectedOptions = [...options].sort((a, b) => b.length - a.length);
    for (const opt of protectedOptions) {
        if (opt.includes("/") || /\s+dan\s+/i.test(opt)) {
            const escaped = opt.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
            protectedStr = protectedStr.replace(new RegExp(escaped, "gi"), "__ALRG__");
        }
    }
    return /(?:\s+(?:dan|serta|sama|atau|dengan|dg)\s+|[;&+|\n]+|\s*\/\s*)/i.test(protectedStr);
}

function parseAlergiTokens(raw, options = []) {
    const parts = splitAlergiRaw(raw, options);
    const seen = new Set();
    const out = [];
    for (const clean of parts) {
        const lower = clean.toLowerCase();
        if (!seen.has(lower)) {
            seen.add(lower);
            out.push(clean);
        }
    }
    return out;
}

const ALERGI_NOISE_PREFIX_RE =
    /^(alergi|pantangan|tidak\s+makan|tidak\s+boleh|tdk\s+makan|ga\s+bisa\s+makan|gabisa\s+makan|gak\s+boleh|gk\s+boleh|sensitif|intoleransi|anti)\s+/i;

const ALERGI_SYNONYM_MAP = {
    nasi: ["Nasi/Beras"],
    beras: ["Nasi/Beras"],
    padi: ["Nasi/Beras"],
    telor: ["Telur"],
    telo: ["Telur"],
    "telur ayam": ["Telur"],
    "telor ayam": ["Telur"],
    "putih telur": ["Telur"],
    "kuning telur": ["Telur"],
    ceplok: ["Telur"],
    dadar: ["Telur"],
    puyuh: ["Telur Puyuh"],
    "telor puyuh": ["Telur Puyuh"],
    ayam: ["Daging Ayam"],
    "ayam broiler": ["Daging Ayam"],
    "ayam kampung": ["Daging Ayam"],
    ati: ["Hati Ayam"],
    hati: ["Hati Ayam"],
    ampela: ["Hati Ayam"],
    "ati ampela": ["Hati Ayam"],
    sapi: ["Daging Sapi"],
    daging: ["Daging Sapi", "Daging Ayam"],
    beef: ["Daging Sapi"],
    iwak: ["Ikan"],
    lele: ["Ikan"],
    nila: ["Ikan"],
    patin: ["Ikan"],
    mujair: ["Ikan"],
    gurame: ["Ikan"],
    bandeng: ["Ikan"],
    tongkol: ["Ikan Tongkol"],
    pindang: ["Ikan Tongkol"],
    tuna: ["Ikan Laut", "Ikan"],
    cakalang: ["Ikan Laut", "Ikan"],
    kembung: ["Ikan Laut", "Ikan"],
    salmon: ["Ikan Laut", "Ikan"],
    teri: ["Ikan Teri"],
    gereh: ["Ikan Asin"],
    jambal: ["Ikan Asin"],
    ebi: ["Udang"],
    rebon: ["Udang"],
    lobster: ["Udang"],
    cumi: ["Cumi-cumi"],
    cumi2: ["Cumi-cumi"],
    sotong: ["Cumi-cumi"],
    gurita: ["Cumi-cumi"],
    kupang: ["Kerang"],
    tiram: ["Kerang"],
    simping: ["Kerang"],
    remis: ["Kerang"],
    rajungan: ["Kepiting"],
    yuyu: ["Kepiting"],
    seafood: ["Udang", "Cumi-cumi", "Kerang", "Kepiting", "Ikan Laut"],
    "makanan laut": ["Udang", "Cumi-cumi", "Kerang", "Kepiting", "Ikan Laut"],
    susu: ["Susu dan produk olahannya"],
    milk: ["Susu dan produk olahannya"],
    laktosa: ["Susu dan produk olahannya"],
    lactose: ["Susu dan produk olahannya"],
    dairy: ["Susu dan produk olahannya"],
    yogurt: ["Susu dan produk olahannya"],
    yoghurt: ["Susu dan produk olahannya"],
    mentega: ["Susu dan produk olahannya"],
    butter: ["Susu dan produk olahannya"],
    "susu sapi": ["Susu dan produk olahannya"],
    cheese: ["Keju"],
    cheddar: ["Keju"],
    mozzarella: ["Keju"],
    kedele: ["Kedelai"],
    soy: ["Kedelai"],
    soya: ["Kedelai"],
    kecap: ["Kedelai"],
    tofu: ["Tahu"],
    kacang: ["Kacang Tanah", "Kacang-kacangan lainnya"],
    "selai kacang": ["Kacang Tanah"],
    pecel: ["Kacang Tanah"],
    almon: ["Kacang Almond"],
    almond: ["Kacang Almond"],
    mete: ["Kacang Mete"],
    mede: ["Kacang Mete"],
    "jambu mete": ["Kacang Mete"],
    hazelnut: ["Kacang Hazelnut"],
    kenari: ["Kacang Kenari"],
    walnut: ["Kacang Kenari"],
    edamame: ["Kacang-kacangan lainnya", "Kedelai"],
    "kacang hijau": ["Kacang-kacangan lainnya"],
    "kacang merah": ["Kacang-kacangan lainnya"],
    gluten: ["Gandum/Tepung Terigu"],
    gandum: ["Gandum/Tepung Terigu"],
    terigu: ["Gandum/Tepung Terigu"],
    tepung: ["Gandum/Tepung Terigu"],
    roti: ["Gandum/Tepung Terigu"],
    mie: ["Gandum/Tepung Terigu"],
    mi: ["Gandum/Tepung Terigu"],
    sosis: ["Daging Ayam", "Daging Sapi"],
    nugget: ["Daging Ayam", "Gandum/Tepung Terigu"],
    nuget: ["Daging Ayam", "Gandum/Tepung Terigu"],
    bakso: ["Daging Sapi", "Daging Ayam"],
    kornet: ["Daging Sapi"],
    saos: ["Kedelai"],
    saus: ["Kedelai"],
    coklat: ["Susu dan produk olahannya", "Kacang-kacangan lainnya"],
    cokelat: ["Susu dan produk olahannya", "Kacang-kacangan lainnya"],
    cocoa: ["Susu dan produk olahannya"],
    kakao: ["Susu dan produk olahannya"],
    pasta: ["Gandum/Tepung Terigu"],
};

function stripAlergiNoise(raw) {
    let s = String(raw ?? "").trim().replace(/\s+/g, " ");
    while (ALERGI_NOISE_PREFIX_RE.test(s)) {
        s = s.replace(ALERGI_NOISE_PREFIX_RE, "").trim();
    }
    return s;
}

function levenshteinDistance(a, b) {
    const s = a.toLowerCase();
    const t = b.toLowerCase();
    const m = s.length;
    const n = t.length;
    if (m === 0) return n;
    if (n === 0) return m;
    const dp = Array.from({ length: m + 1 }, () => new Array(n + 1).fill(0));
    for (let i = 0; i <= m; i++) dp[i][0] = i;
    for (let j = 0; j <= n; j++) dp[0][j] = j;
    for (let i = 1; i <= m; i++) {
        for (let j = 1; j <= n; j++) {
            const cost = s[i - 1] === t[j - 1] ? 0 : 1;
            dp[i][j] = Math.min(
                dp[i - 1][j] + 1,
                dp[i][j - 1] + 1,
                dp[i - 1][j - 1] + cost
            );
            if (
                i > 1 &&
                j > 1 &&
                s[i - 1] === t[j - 2] &&
                s[i - 2] === t[j - 1]
            ) {
                dp[i][j] = Math.min(dp[i][j], dp[i - 2][j - 2] + cost);
            }
        }
    }
    return dp[m][n];
}

function getSmartAlergiMatches(rawToken, options = []) {
    const cleaned = stripAlergiNoise(rawToken);
    const q = cleaned.toLowerCase();
    if (!q || q.length < 2 || ["-", "tidak ada", "nihil", "none", "normal"].includes(q)) {
        return [];
    }
    if (options.some((o) => o.toLowerCase() === q)) {
        return [];
    }

    const qWords = q
        .replace(/[()[\]{}.,!?]/g, " ")
        .split(/\s+/)
        .map((w) => w.trim())
        .filter((w) => w.length >= 2);

    const scored = new Map();
    const addScore = (opt, score, reason) => {
        if (!options.includes(opt)) return;
        const prev = scored.get(opt);
        if (!prev || score > prev.score) {
            scored.set(opt, { option: opt, score, reason });
        }
    };

    // 1. Cek kamus sinonim / istilah umum / dialek (frasa penuh & per kata)
    if (ALERGI_SYNONYM_MAP[q]) {
        ALERGI_SYNONYM_MAP[q].forEach((opt, idx) => {
            addScore(opt, 100 - idx * 3, "Sinonim");
        });
    }
    for (const qw of qWords) {
        if (ALERGI_SYNONYM_MAP[qw]) {
            ALERGI_SYNONYM_MAP[qw].forEach((opt, idx) => {
                addScore(opt, 95 - idx * 3, "Sinonim");
            });
        }
    }
    for (const [alias, targets] of Object.entries(ALERGI_SYNONYM_MAP)) {
        if (alias.includes(q) || q.includes(alias)) {
            const dist = levenshteinDistance(q, alias);
            if (dist <= 2 || alias.startsWith(q) || qWords.includes(alias)) {
                targets.forEach((opt, idx) => {
                    addScore(opt, 86 - Math.min(dist, 4) * 4 - idx * 2, "Sinonim");
                });
            }
        } else {
            const maxAliasDist = alias.length >= 6 ? 2 : 1;
            const dist = levenshteinDistance(q, alias);
            if (dist <= maxAliasDist) {
                targets.forEach((opt, idx) => {
                    addScore(opt, 82 - dist * 6 - idx * 2, "Mirip Istilah");
                });
            }
        }
    }

    // 2. Cek kecocokan substring, kata, & fuzzy typo (Damerau-Levenshtein) ke setiap opsi
    for (const opt of options) {
        const optLower = opt.toLowerCase();
        if (optLower.includes(q)) {
            addScore(opt, optLower.startsWith(q) ? 92 : 84, "Cocok Kata");
            continue;
        }
        if (q.includes(optLower) || qWords.some((qw) => qw.length >= 3 && optLower.split(/[\s/\-]+/).includes(qw))) {
            addScore(opt, 96, "Cocok Kata");
            continue;
        }
        const words = optLower.split(/[\s/\-]+/).filter((w) => w.length >= 3);
        for (const w of words) {
            const maxDist = w.length >= 6 ? 2 : 1;
            const dist = levenshteinDistance(q, w);
            const sim = 1 - dist / Math.max(q.length, w.length);
            if (dist <= maxDist || sim >= 0.62) {
                addScore(opt, Math.round(sim * 85), "Mirip Ejaan");
            }
            for (const qw of qWords) {
                if (qw.length < 3) continue;
                const wDist = levenshteinDistance(qw, w);
                const wSim = 1 - wDist / Math.max(qw.length, w.length);
                if (wDist <= maxDist || wSim >= 0.72) {
                    addScore(opt, Math.round(wSim * 88), "Mirip Ejaan");
                }
            }
        }
        const fullDist = levenshteinDistance(q, optLower);
        const fullSim = 1 - fullDist / Math.max(q.length, optLower.length);
        if (fullSim >= 0.58) {
            addScore(opt, Math.round(fullSim * 82), "Mirip Ejaan");
        }
    }

    return Array.from(scored.values())
        .sort((a, b) => b.score - a.score)
        .slice(0, 4);
}

const alergiSearchToken = computed(() => {
    if (!alergiPopover.value.open || !alergiPopover.value.row || !alergiPopover.value.col) return "";
    const raw = String(alergiPopover.value.row.data?.[alergiPopover.value.col.key] || "");
    const parts = raw.split(/[,;/]/);
    const last = (parts[parts.length - 1] || "").trim();
    if (last === "-" || last.toLowerCase() === "tidak ada") return "";
    const opts = alergiPopover.value.col.options || [];
    if (opts.some((o) => o.toLowerCase() === last.toLowerCase())) return "";
    return last.toLowerCase();
});

const alergiCommaProposal = computed(() => {
    if (!alergiPopover.value.open || !alergiPopover.value.row || !alergiPopover.value.col) {
        return "";
    }
    const raw = String(alergiPopover.value.row.data?.[alergiPopover.value.col.key] || "");
    const opts = alergiPopover.value.col.options || [];
    if (!hasAlergiNonCommaSeparator(raw, opts)) return "";
    const tokens = parseAlergiTokens(raw, opts);
    return tokens.length >= 2 ? tokens.join(", ") : "";
});

const alergiSmartMatchesList = computed(() => {
    if (!alergiPopover.value.open || !alergiPopover.value.row || !alergiPopover.value.col) {
        return [];
    }
    const raw = String(alergiPopover.value.row.data?.[alergiPopover.value.col.key] || "");
    const opts = alergiPopover.value.col.options || [];
    const tokens = parseAlergiTokens(raw, opts);
    const optsLower = new Set(opts.map((o) => o.toLowerCase()));
    const list = [];

    for (const tok of tokens) {
        if (!optsLower.has(tok.toLowerCase())) {
            const matches = getSmartAlergiMatches(tok, opts);
            if (matches.length > 0) {
                list.push({ token: tok, matches });
            }
        }
    }
    return list;
});

function applyAlergiCommaProposal() {
    const { row, rowIdx, col } = alergiPopover.value;
    if (!row || !col || !props.canEdit || !alergiCommaProposal.value) return;
    handleCellInput(row, rowIdx, col, alergiCommaProposal.value);
}

const filteredAlergiOptions = computed(() => {
    const opts = alergiPopover.value.col?.options || [];
    const q = alergiSearchToken.value;
    if (!q) return opts;
    const direct = opts.filter((o) => o.toLowerCase().includes(q));
    const smart = getSmartAlergiMatches(q, opts).map((m) => m.option);
    const merged = [...direct];
    for (const s of smart) {
        if (!merged.includes(s)) merged.push(s);
    }
    return merged;
});

function applyAlergiSuggestion(rawToken, replacementOpt) {
    const { row, rowIdx, col } = alergiPopover.value;
    if (!row || !col || !props.canEdit) return;
    const currentRaw = String(row.data?.[col.key] || "");
    const parts = splitAlergiRaw(currentRaw, col.options || []);
    const targetLower = rawToken.toLowerCase();

    const updated = [];
    const seen = new Set();
    let replaced = false;

    for (const p of parts) {
        const l = p.toLowerCase();
        if (l === "-" || l === "tidak ada" || l === "nihil" || l === "none") continue;
        if (!replaced && l === targetLower) {
            replaced = true;
            if (!seen.has(replacementOpt.toLowerCase())) {
                seen.add(replacementOpt.toLowerCase());
                updated.push(replacementOpt);
            }
        } else if (!seen.has(l)) {
            seen.add(l);
            updated.push(p);
        }
    }

    if (!replaced && !seen.has(replacementOpt.toLowerCase())) {
        updated.push(replacementOpt);
    }

    handleCellInput(row, rowIdx, col, updated.join(", "));
}

function isAlergiOptionChecked(opt) {
    const raw = alergiPopover.value.row?.data?.[alergiPopover.value.col?.key] || "";
    const tokens = parseAlergiTokens(raw, alergiPopover.value.col?.options || []);
    return tokens.some((t) => t.toLowerCase() === opt.toLowerCase());
}

function openAlergiPopover(displayIdx, rowIdx, colIdx, row, col) {
    const el = document.querySelector(`[data-bnba-cell="${displayIdx}-${colIdx}"]`);
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const popHeight = 290;
    const openAbove = rect.bottom + popHeight > window.innerHeight && rect.top > popHeight;
    alergiPopover.value = {
        open: true,
        displayIdx,
        rowIdx,
        colIdx,
        row,
        col,
        top: openAbove ? Math.max(8, rect.top - popHeight - 2) : rect.bottom + 2,
        left: Math.min(rect.left, Math.max(8, window.innerWidth - 305)),
        width: Math.max(rect.width, 290),
    };
}

function toggleAlergiOption(opt) {
    const { row, rowIdx, col } = alergiPopover.value;
    if (!row || !col || !props.canEdit) return;

    const currentRaw = String(row.data?.[col.key] || "");
    const parts = splitAlergiRaw(currentRaw, col.options || []);
    const optsLower = (col.options || []).map((o) => o.toLowerCase());

    if (parts.length > 0) {
        const lastLower = parts[parts.length - 1].toLowerCase();
        if (
            lastLower !== "-" &&
            !optsLower.includes(lastLower) &&
            opt.toLowerCase().includes(lastLower)
        ) {
            parts.pop();
        }
    }

    const cleanTokens = [];
    const seen = new Set();
    for (const p of parts) {
        const l = p.toLowerCase();
        if (l === "-" || l === "tidak ada" || l === "nihil" || l === "none") continue;
        if (!seen.has(l)) {
            seen.add(l);
            cleanTokens.push(p);
        }
    }

    const targetLower = opt.toLowerCase();
    const existingIdx = cleanTokens.findIndex((t) => t.toLowerCase() === targetLower);
    if (existingIdx !== -1) {
        cleanTokens.splice(existingIdx, 1);
    } else {
        cleanTokens.push(opt);
    }

    const nextVal = cleanTokens.length > 0 ? cleanTokens.join(", ") : "";
    handleCellInput(row, rowIdx, col, nextVal);
}

function setAlergiNone() {
    const { row, rowIdx, col } = alergiPopover.value;
    if (!row || !col || !props.canEdit) return;
    handleCellInput(row, rowIdx, col, "-");
    alergiPopover.value.open = false;
}

// ─── Paste Gabungan Multi-Sheet (Auto-Klasifikasi Akurat) ─────────────────────
const showCombinedPasteModal = ref(false);
const combinedPasteText = ref("");
const combinedPasteMode = ref("append"); // 'append' | 'replace'
const combinedPasteApplying = ref(false);
const combinedPasteError = ref("");
const combinedPasteProgress = ref({ current: 0, total: 0, label: "" });
const showCombinedSuccessModal = ref(false);
const combinedSuccessInfo = ref({ count: 0, sheets: 0 });
const combinedRowOverrides = ref({});
const combinedCellOverrides = ref({});
const combinedAcceptedCustomAlergi = ref({});
const editingCombinedCell = ref(null);
const combinedPreviewOnlyInvalid = ref(false);
const combinedPreviewSheetFilter = ref("all");
const combinedAlergiCustomInput = ref("");
const combinedAlergiPopover = ref({
    open: false,
    rIdx: null,
    colKey: null,
    col: null,
    top: null,
    bottom: null,
    left: 0,
    width: 320,
});

const showCombinedCloseConfirm = ref(false);
const combinedCloseConfirmMode = ref("close"); // 'close' | 'navigate' | 'back'
const pendingInertiaVisit = ref(null);
let combinedHistoryGuardPushed = false;
let ignoringNextGuardPopstate = false;
let modalBaseUrl = "";
let modalBasePathname = "";
let backStepsToPrevious = 2;

const hasCombinedPasteDirtyWork = computed(() => {
    if (!showCombinedPasteModal.value || combinedPasteApplying.value) return false;
    return (
        combinedPasteText.value.trim().length > 0 ||
        Object.keys(combinedRowOverrides.value).length > 0 ||
        Object.keys(combinedCellOverrides.value).length > 0
    );
});

function pushCombinedHistoryGuard() {
    if (combinedHistoryGuardPushed) return;
    try {
        const base = modalBaseUrl || window.location.href.split("#")[0];
        window.history.pushState(
            { bnbaCombinedGuard: true },
            document.title,
            base
        );
        combinedHistoryGuardPushed = true;
    } catch {
        // ignore history API errors
    }
}

function releaseCombinedHistoryGuard() {
    if (!combinedHistoryGuardPushed) return;
    combinedHistoryGuardPushed = false;
    ignoringNextGuardPopstate = true;
    try {
        window.history.back();
    } catch {
        ignoringNextGuardPopstate = false;
    }
}

function openCombinedPasteModal() {
    combinedPasteText.value = "";
    combinedRowOverrides.value = {};
    combinedCellOverrides.value = {};
    combinedAcceptedCustomAlergi.value = {};
    editingCombinedCell.value = null;
    combinedPreviewOnlyInvalid.value = false;
    combinedPreviewSheetFilter.value = "all";
    combinedAlergiCustomInput.value = "";
    combinedPasteMode.value = "append";
    combinedPasteError.value = "";
    combinedAlergiPopover.value.open = false;
    showCombinedCloseConfirm.value = false;
    combinedCloseConfirmMode.value = "close";
    pendingInertiaVisit.value = null;
    modalBaseUrl = window.location.href.split("#")[0];
    modalBasePathname = window.location.pathname;
    backStepsToPrevious = 2;
    showCombinedPasteModal.value = true;
    pushCombinedHistoryGuard();
}

function closeCombinedPasteModal(skipHistoryRelease = false) {
    combinedAlergiPopover.value.open = false;
    editingCombinedCell.value = null;
    showCombinedCloseConfirm.value = false;
    pendingInertiaVisit.value = null;
    showCombinedPasteModal.value = false;
    if (!skipHistoryRelease) {
        releaseCombinedHistoryGuard();
    }
}

function requestCloseCombinedPasteModal() {
    if (combinedPasteApplying.value) return;
    combinedAlergiPopover.value.open = false;
    if (hasCombinedPasteDirtyWork.value) {
        combinedCloseConfirmMode.value = "close";
        pendingInertiaVisit.value = null;
        showCombinedCloseConfirm.value = true;
        return;
    }
    closeCombinedPasteModal();
}

function confirmCloseCombinedPasteModal() {
    const mode = combinedCloseConfirmMode.value;
    const visit = pendingInertiaVisit.value;
    if (mode === "back") {
        const steps = combinedHistoryGuardPushed ? backStepsToPrevious : 1;
        combinedHistoryGuardPushed = false;
        closeCombinedPasteModal(true);
        window.history.go(-steps);
        return;
    }
    closeCombinedPasteModal();
    if (mode === "navigate" && visit?.url) {
        router.visit(visit.url, {
            method: visit.method || "get",
            data: visit.data || {},
        });
    }
}

function handleCombinedPopstate() {
    if (ignoringNextGuardPopstate) {
        ignoringNextGuardPopstate = false;
        return true;
    }
    if (!showCombinedPasteModal.value) return false;

    const samePage = window.location.pathname === modalBasePathname;

    if (!hasCombinedPasteDirtyWork.value) {
        combinedHistoryGuardPushed = false;
        closeCombinedPasteModal(true);
        if (!samePage) {
            window.history.back();
        }
        return true;
    }

    backStepsToPrevious = samePage ? 2 : 1;
    combinedHistoryGuardPushed = false;
    pushCombinedHistoryGuard();
    combinedCloseConfirmMode.value = "back";
    pendingInertiaVisit.value = null;
    showCombinedCloseConfirm.value = true;
    return true;
}

function handleCombinedBeforeUnload(e) {
    if (!hasCombinedPasteDirtyWork.value) return;
    e.preventDefault();
    e.returnValue = "";
}

function handleCombinedKeydown(e) {
    if (e.key !== "Escape" || !showCombinedPasteModal.value) return;
    if (showCombinedCloseConfirm.value) {
        showCombinedCloseConfirm.value = false;
        return;
    }
    if (combinedAlergiPopover.value.open) {
        combinedAlergiPopover.value.open = false;
        return;
    }
    requestCloseCombinedPasteModal();
}

function handleCombinedPreviewCellClick(item, pColKey, event) {
    if (combinedPasteApplying.value) return;
    const ac = getCombinedRowActualCol(item, pColKey);
    if (!ac) return;
    editingCombinedCell.value = `${item.idx}-${pColKey}`;
    if (ac.type === "alergi" && combinedAlergiPopover.value.open) {
        event?.stopPropagation?.();
        openCombinedAlergiPopover(item, ac, event);
    }
}

function getCombinedRowActualCol(item, pColKey) {
    const cm = item?.colMap || {};
    return cm[pColKey] || null;
}

function onCombinedSheetChange(rIdx, newSheet) {
    if (combinedPasteApplying.value) return;
    combinedRowOverrides.value = {
        ...combinedRowOverrides.value,
        [rIdx]: newSheet,
    };
    const nextKind = detectSheetKindClient(newSheet);
    const prevRowOverrides = { ...(combinedCellOverrides.value[rIdx] || {}) };
    if (nextKind === "peserta_didik") {
        prevRowOverrides.kelas = newSheet;
    } else {
        delete prevRowOverrides.kelas;
    }
    combinedCellOverrides.value = {
        ...combinedCellOverrides.value,
        [rIdx]: prevRowOverrides,
    };
}

function updateCombinedCell(rIdx, colKey, val, colDef = null, prevVal = "") {
    if (combinedPasteApplying.value) return;
    const nextVal = colDef ? sanitizeCellValue(colDef, val, prevVal) : String(val ?? "");
    combinedCellOverrides.value = {
        ...combinedCellOverrides.value,
        [rIdx]: {
            ...(combinedCellOverrides.value[rIdx] || {}),
            [colKey]: nextVal,
        },
    };
    if (colKey === "kelas" && nextVal && sheetNames.value.includes(nextVal)) {
        combinedRowOverrides.value = {
            ...combinedRowOverrides.value,
            [rIdx]: nextVal,
        };
    }
}

function bulkSetCombinedStatusPenerima(statusVal) {
    if (combinedPasteApplying.value) return;
    const nextOverrides = { ...combinedCellOverrides.value };
    for (const item of combinedFilteredPreviewItems.value) {
        if (!item) continue;
        if (detectSheetKindClient(item.targetSheet) === "kader") continue;
        const actualCol = getCombinedRowActualCol(item, "status_penerima");
        if (!actualCol || actualCol.locked) continue;
        nextOverrides[item.idx] = {
            ...(nextOverrides[item.idx] || {}),
            status_penerima: statusVal,
        };
    }
    combinedCellOverrides.value = nextOverrides;
}

function acceptCombinedCustomAlergi(rIdx, colKey, customVal = null) {
    if (customVal !== null) {
        const col = combinedAlergiPopover.value.col;
        const tokens = parseAlergiTokens(customVal, col?.options || []);
        const formatted = tokens.length > 0 ? tokens.join(", ") : String(customVal).trim();
        updateCombinedCell(rIdx, colKey, formatted);
    }
    combinedAcceptedCustomAlergi.value = {
        ...combinedAcceptedCustomAlergi.value,
        [`${rIdx}-${colKey}`]: true,
    };
    combinedAlergiPopover.value.open = false;
}

function addCombinedCustomAlergi() {
    const { rIdx, colKey, col } = combinedAlergiPopover.value;
    const rawCustom = String(combinedAlergiCustomInput.value || "").trim();
    if (rIdx === null || !colKey || !rawCustom) return;

    const opts = col?.options || [];
    const existingTokens = parseAlergiTokens(combinedAlergiCurrentValue.value, opts);
    const newTokens = parseAlergiTokens(rawCustom, opts);
    const merged = [];
    const seen = new Set();

    for (const tok of [...existingTokens, ...newTokens]) {
        const l = tok.toLowerCase();
        if (l === "-" || l === "tidak ada") continue;
        if (!seen.has(l)) {
            seen.add(l);
            merged.push(tok);
        }
    }

    updateCombinedCell(rIdx, colKey, merged.length > 0 ? merged.join(", ") : "-");
    combinedAcceptedCustomAlergi.value = {
        ...combinedAcceptedCustomAlergi.value,
        [`${rIdx}-${colKey}`]: true,
    };
    combinedAlergiCustomInput.value = "";
}

function getCombinedAlergiSuggestions(item, actualCol) {
    if (!actualCol || actualCol.type !== "alergi") return [];
    const raw = String(item?.data?.[actualCol.key] || "");
    const opts = actualCol.options || [];
    const optsLower = new Set(opts.map((o) => o.toLowerCase()));
    const tokens = parseAlergiTokens(raw, opts);
    const results = [];
    const seenPair = new Set();

    for (const tok of tokens) {
        if (optsLower.has(tok.toLowerCase())) continue;
        const matches = getSmartAlergiMatches(tok, opts);
        for (const m of matches.slice(0, 2)) {
            const pairKey = `${tok.toLowerCase()}->${m.option.toLowerCase()}`;
            if (!seenPair.has(pairKey)) {
                seenPair.add(pairKey);
                results.push({
                    unknownToken: tok,
                    option: m.option,
                    reason: m.reason,
                });
            }
        }
    }
    return results.slice(0, 4);
}

function applyCombinedAlergiSuggestion(item, actualCol, unknownToken, targetOption) {
    if (!item || !actualCol) return;
    const raw = String(item.data?.[actualCol.key] || "");
    const opts = actualCol.options || [];
    const tokens = parseAlergiTokens(raw, opts);
    const out = [];
    const seen = new Set();
    let replaced = false;

    for (const tok of tokens) {
        const val =
            tok.toLowerCase() === unknownToken.toLowerCase() && !replaced
                ? ((replaced = true), targetOption)
                : tok;
        const l = val.toLowerCase();
        if (l === "-" || l === "tidak ada") continue;
        if (!seen.has(l)) {
            seen.add(l);
            out.push(val);
        }
    }
    if (!replaced) out.push(targetOption);
    updateCombinedCell(item.idx, actualCol.key, out.join(", "));
}

function openCombinedAlergiPopover(item, actualCol, event) {
    if (!item || !actualCol) return;
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    const maxPopHeight = 360;
    const spaceBelow = rect ? window.innerHeight - rect.bottom - 12 : 360;
    const spaceAbove = rect ? rect.top - 12 : 360;
    const openAbove = rect ? spaceBelow < 320 && spaceAbove > spaceBelow : false;

    combinedAlergiCustomInput.value = "";
    combinedAlergiPopover.value = {
        open: true,
        rIdx: item.idx,
        colKey: actualCol.key,
        col: actualCol,
        top: openAbove
            ? null
            : rect
              ? Math.max(12, Math.min(rect.bottom + 4, window.innerHeight - maxPopHeight - 12))
              : 120,
        bottom: openAbove && rect ? Math.max(12, window.innerHeight - rect.top + 4) : null,
        left: rect ? Math.min(rect.left, Math.max(12, window.innerWidth - 336)) : 120,
        width: 324,
    };
}

const combinedAlergiCurrentValue = computed(() => {
    const { open, rIdx, colKey } = combinedAlergiPopover.value;
    if (!open || rIdx === null || !colKey) return "";
    const item = combinedPastePreview.value.items.find((it) => it.idx === rIdx);
    return String(item?.data?.[colKey] || "");
});

const combinedAlergiSelectedTokens = computed(() => {
    const col = combinedAlergiPopover.value.col;
    if (!col) return [];
    return parseAlergiTokens(combinedAlergiCurrentValue.value, col.options || []).map((t) =>
        t.toLowerCase()
    );
});

const combinedAlergiCommaProposal = computed(() => {
    const { open, col } = combinedAlergiPopover.value;
    if (!open || !col) return "";
    const raw = combinedAlergiCurrentValue.value;
    if (!hasAlergiNonCommaSeparator(raw, col.options || [])) return "";
    const tokens = parseAlergiTokens(raw, col.options || []);
    return tokens.length >= 2 ? tokens.join(", ") : "";
});

const combinedAlergiSmartMatchesList = computed(() => {
    const { open, col } = combinedAlergiPopover.value;
    if (!open || !col) return [];
    const opts = col.options || [];
    const optsLower = new Set(opts.map((o) => o.toLowerCase()));
    const tokens = parseAlergiTokens(combinedAlergiCurrentValue.value, opts);
    const list = [];
    for (const tok of tokens) {
        if (!optsLower.has(tok.toLowerCase())) {
            const matches = getSmartAlergiMatches(tok, opts);
            if (matches.length > 0) {
                list.push({ token: tok, matches });
            }
        }
    }
    return list;
});

function toggleCombinedAlergiOption(opt) {
    const { rIdx, colKey, col } = combinedAlergiPopover.value;
    if (rIdx === null || !colKey || !col) return;
    const raw = combinedAlergiCurrentValue.value;
    const parts = splitAlergiRaw(raw, col.options || []);
    const cleanTokens = [];
    const seen = new Set();

    for (const p of parts) {
        const l = p.toLowerCase();
        if (l === "-" || l === "tidak ada" || l === "nihil" || l === "none") continue;
        if (!seen.has(l)) {
            seen.add(l);
            cleanTokens.push(p);
        }
    }

    const targetLower = opt.toLowerCase();
    const existingIdx = cleanTokens.findIndex((t) => t.toLowerCase() === targetLower);
    if (existingIdx !== -1) {
        cleanTokens.splice(existingIdx, 1);
    } else {
        cleanTokens.push(opt);
    }
    updateCombinedCell(rIdx, colKey, cleanTokens.length > 0 ? cleanTokens.join(", ") : "-");
}

function setCombinedAlergiNone() {
    const { rIdx, colKey } = combinedAlergiPopover.value;
    if (rIdx === null || !colKey) return;
    updateCombinedCell(rIdx, colKey, "-");
    combinedAlergiPopover.value.open = false;
}

function parseClipboardTsvMatrix(rawText) {
    const text = String(rawText || "").replace(/\r\n/g, "\n").replace(/\r/g, "\n");
    if (!text.trim()) return [];

    const rows = [];
    let currentRow = [];
    let currentCell = "";
    let inQuotes = false;

    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        const next = text[i + 1];
        if (ch === '"') {
            if (inQuotes && next === '"') {
                currentCell += '"';
                i++;
            } else {
                inQuotes = !inQuotes;
            }
        } else if (ch === "\t" && !inQuotes) {
            currentRow.push(currentCell.trim());
            currentCell = "";
        } else if (ch === "\n" && !inQuotes) {
            currentRow.push(currentCell.trim());
            if (currentRow.some((c) => c !== "")) {
                rows.push(currentRow);
            }
            currentRow = [];
            currentCell = "";
        } else {
            currentCell += ch;
        }
    }
    if (currentCell !== "" || currentRow.length > 0) {
        currentRow.push(currentCell.trim());
        if (currentRow.some((c) => c !== "")) {
            rows.push(currentRow);
        }
    }
    return rows;
}

function detectSheetKindClient(sheetName) {
    const s = String(sheetName || "").toLowerCase();
    if (s.includes("bumil") || s.includes("hamil")) return "bumil";
    if (s.includes("busui") || s.includes("menyusui")) return "busui";
    if (s.includes("balita") || s.includes("paud")) return "balita";
    if (s.includes("kader")) return "kader";
    if (s.includes("guru")) return "guru";
    if (s.includes("tendik") || s.includes("kependidikan")) return "tenaga_kependidikan";
    return "peserta_didik";
}

function romanToNumberStr(token) {
    const map = {
        XII: "12",
        XI: "11",
        X: "10",
        IX: "9",
        VIII: "8",
        VII: "7",
        VI: "6",
        V: "5",
        IV: "4",
        III: "3",
        II: "2",
        I: "1",
    };
    const up = String(token || "").trim().toUpperCase();
    return map[up] || null;
}

function classifyRowToTargetSheet(fields, availableSheets) {
    const rawRole = String(fields.kelas_jabatan || fields.kelas || fields.jabatan || fields.kategori || "").trim();
    const roleLower = rawRole.toLowerCase();
    const namaStr = String(fields.nama || "").trim();
    const idDigits = String(fields.nisn_nip || fields.nip || fields.nisn || "").replace(/\D/g, "");
    const hasNisn = Boolean(String(fields.nisn || "").replace(/\D/g, "")) || (idDigits.length >= 8 && idDigits.length <= 12);
    const hasNip = Boolean(String(fields.nip || "").replace(/\D/g, "")) || idDigits.length >= 15;
    const hasOrtu = Boolean(fields.nama_orang_tua && fields.nama_orang_tua !== "-");
    const hasHpht = Boolean(fields.hpht && fields.hpht !== "-");
    const hasAnak = Boolean(fields.nama_anak || fields.nik_anak);
    const hasIbu = Boolean(fields.nama_ibu || fields.nik_ibu);
    const hasAcademicDegree = /(?:,\s*(?:s\.?\s*pd|s\.?\s*ag|s\.?\s*hum|s\.?\s*kom|s\.?\s*si|s\.?\s*sos|s\.?\s*h|s\.?\s*e|se|s\.?\s*ak|s\.?\s*psi|s\.?\s*kes|m\.?\s*pd|m\.?\s*ag|m\.?\s*si|m\.?\s*kom|a\.?\s*md|s\.?\s*tr|dr\.|drs\.|dra\.)\b)/i.test(namaStr);

    const byKind = {};
    for (const sName of availableSheets) {
        const k = detectSheetKindClient(sName);
        if (!byKind[k]) byKind[k] = [];
        byKind[k].push(sName);
    }

    // 1. Posyandu classification
    if (byKind.bumil || byKind.busui || byKind.balita || byKind.kader) {
        if (roleLower.includes("bumil") || roleLower.includes("hamil") || hasHpht) {
            if (byKind.bumil?.[0]) return { sheet: byKind.bumil[0], confidence: "high" };
        }
        if (roleLower.includes("busui") || roleLower.includes("menyusui") || hasAnak) {
            if (byKind.busui?.[0]) return { sheet: byKind.busui[0], confidence: "high" };
        }
        if (roleLower.includes("balita") || hasIbu) {
            if (byKind.balita?.[0]) return { sheet: byKind.balita[0], confidence: "high" };
        }
        if (roleLower.includes("kader") || roleLower.includes("ketua") || roleLower.includes("pengurus")) {
            if (byKind.kader?.[0]) return { sheet: byKind.kader[0], confidence: "high" };
        }
    }

    // 2. Tenaga Kependidikan (cek lebih dulu sebelum Guru agar "Staff TU / Bendahara" tidak nyasar ke Guru)
    const tendikKeywords = [
        "tendik",
        "tenaga kependidikan",
        "kepala",
        "kepala sekolah",
        "kepala madrasah",
        "kepsek",
        "kamad",
        "pimpinan",
        "tata usaha",
        "staff tu",
        "staf tu",
        "operator",
        "satpam",
        "security",
        "penjaga",
        "pustakawan",
        "laboran",
        "kebersihan",
        "cleaning",
        "keamanan",
        "koperasi",
        "pengadministrasi",
        "perkantoran",
        "penata",
        "pengelola",
        "layanan",
        "operasional",
        "operasioanl",
        "petugas",
        "pramu",
        "analis",
        "arsiparis",
        "teknisi",
        "bendahara",
        "administrasi",
        "admin",
        "pesuruh",
        "sopir",
        "driver",
        "pegawai",
        "karyawan",
    ];
    if (
        roleLower === "tu" ||
        /\btu\b/.test(roleLower) ||
        tendikKeywords.some((kw) => roleLower.includes(kw))
    ) {
        if (byKind.tenaga_kependidikan?.[0]) {
            return { sheet: byKind.tenaga_kependidikan[0], confidence: "high" };
        }
    }

    // 3. Guru
    const guruKeywords = [
        "guru",
        "waka",
        "wakasek",
        "wakamad",
        "wali kelas",
        "pendidik",
        "ustadz",
        "ustadzah",
        "pengajar",
        "konselor",
        "guru bk",
    ];
    if (guruKeywords.some((kw) => roleLower.includes(kw))) {
        if (byKind.guru?.[0]) {
            return { sheet: byKind.guru[0], confidence: "high" };
        }
    }

    // 4. Peserta Didik (cocokkan angka kelas atau nama sheet)
    const pdSheets = byKind.peserta_didik || [];
    if (pdSheets.length > 0) {
        // Exact match sheet name
        const exactSheet = pdSheets.find((s) => s.toLowerCase() === roleLower);
        if (exactSheet) return { sheet: exactSheet, confidence: "high" };

        // Ekstrak nomor kelas (angka atau romawi)
        let gradeNum = null;
        const numMatch = rawRole.match(/\b(\d{1,2})\b/);
        if (numMatch) {
            gradeNum = numMatch[1];
        } else {
            const romMatch = rawRole.match(/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/i);
            if (romMatch) {
                gradeNum = romanToNumberStr(romMatch[1]);
            }
        }
        if (gradeNum) {
            const matchedGradeSheet = pdSheets.find((s) => {
                const m = s.match(/\b(\d{1,2})\b/);
                return m && m[1] === gradeNum;
            });
            if (matchedGradeSheet) {
                return { sheet: matchedGradeSheet, confidence: "high" };
            }
        }

        // TK A / TK B / RA / PAUD / Pelajar
        if (roleLower.includes("tk a") || roleLower === "a") {
            const s = pdSheets.find((n) => n.toLowerCase().includes("tk a"));
            if (s) return { sheet: s, confidence: "high" };
        }
        if (roleLower.includes("tk b") || roleLower === "b") {
            const s = pdSheets.find((n) => n.toLowerCase().includes("tk b"));
            if (s) return { sheet: s, confidence: "high" };
        }
        if (
            roleLower.includes("siswa") ||
            roleLower.includes("siswi") ||
            roleLower.includes("peserta didik") ||
            roleLower.includes("pelajar") ||
            roleLower.includes("murid") ||
            roleLower.includes("santri")
        ) {
            return { sheet: pdSheets[0], confidence: pdSheets.length === 1 ? "high" : "medium" };
        }

        // Fallback sinyal kuat peserta didik (ada NISN atau Nama Ortu, dan bukan ASN/bergelar sarjana)
        if ((hasNisn || hasOrtu) && !hasNip && !hasAcademicDegree) {
            return { sheet: pdSheets[0], confidence: pdSheets.length === 1 ? "high" : "medium" };
        }
    }

    // Fallback sinyal NIP / gelar akademik tanpa kata kunci jabatan eksplisit
    if (hasNip || hasAcademicDegree) {
        if (roleLower && !/\b\d{1,2}\b/.test(roleLower) && byKind.tenaga_kependidikan?.[0]) {
            const isEduDegree = /\b(?:s\.?\s*pd|m\.?\s*pd|ustadz)\b/i.test(namaStr);
            if (!isEduDegree) {
                return { sheet: byKind.tenaga_kependidikan[0], confidence: "medium" };
            }
        }
        if (byKind.guru?.[0]) {
            return { sheet: byKind.guru[0], confidence: "medium" };
        }
        if (byKind.tenaga_kependidikan?.[0]) {
            return { sheet: byKind.tenaga_kependidikan[0], confidence: "medium" };
        }
    }

    return {
        sheet: activeSheet.value || availableSheets[0],
        confidence: "low",
    };
}

function mapHeaderToFieldKey(headerText) {
    const h = String(headerText || "").toLowerCase().trim();
    if (!h) return null;
    if (/^(no|no\.|nomor|#)$/.test(h)) return "__no__";
    if (h.includes("nik") && h.includes("anak")) return "nik_anak";
    if (h.includes("nik") && h.includes("ibu")) return "nik_ibu";
    if (h.includes("nik")) return "nik";
    if (h.includes("nisn") && h.includes("nip")) return "nisn_nip";
    if (h.includes("nisn")) return "nisn";
    if (h.includes("nip")) return "nip";
    if (h.includes("orang tua") || h.includes("ortu") || h.includes("wali")) return "nama_orang_tua";
    if (h.includes("nama") && h.includes("anak")) return "nama_anak";
    if (h.includes("nama") && h.includes("ibu")) return "nama_ibu";
    if (h.includes("nama")) return "nama";
    if ((h.includes("kelas") && h.includes("jabatan")) || h === "kelas/jabatan") return "kelas_jabatan";
    if (h.includes("kelas")) return "kelas";
    if (h.includes("jabatan")) return "jabatan";
    if (h.includes("kategori") || h.includes("jenis pm")) return "kategori";
    if (h.includes("hpht")) return "hpht";
    if ((h.includes("tanggal") || h.includes("tgl")) && h.includes("anak")) return "tanggal_lahir_anak";
    if (h.includes("tanggal") || h.includes("tgl") || h.includes("lahir")) return "tanggal_lahir";
    if (h.includes("kelamin") || h === "jk" || h.includes("l/p") || h.includes("gender")) return "jenis_kelamin";
    if (h.includes("agama")) return "agama";
    if (h.includes("alergi")) return "alergi";
    if (h.includes("status") || h === "aktif/nonaktif") return "status_penerima";
    return null;
}

const combinedPreviewColumns = computed(() => {
    const sheets = props.schema?.sheets || {};
    if (
        combinedPreviewSheetFilter.value !== "all" &&
        Array.isArray(sheets[combinedPreviewSheetFilter.value])
    ) {
        return sheets[combinedPreviewSheetFilter.value].map((col) => ({
            key: col.key,
            label: col.label,
        }));
    }
    const seen = new Set();
    const cols = [];
    for (const sName of sheetNames.value) {
        for (const col of sheets[sName] || []) {
            if (!seen.has(col.key)) {
                seen.add(col.key);
                cols.push({
                    key: col.key,
                    label:
                        col.key === "nisn" && seen.has("nip")
                            ? "NISN/NIP"
                            : col.label,
                });
            }
        }
    }
    return cols;
});

function getCombinedPreviewCellValue(item, colKey) {
    const d = item?.data || {};
    if (d[colKey] !== undefined && d[colKey] !== "") return d[colKey];
    return "";
}

const combinedPastePreview = computed(() => {
    const matrix = parseClipboardTsvMatrix(combinedPasteText.value);
    if (matrix.length === 0) {
        return {
            items: [],
            summaryBySheet: {},
            sheetTargetSummaries: [],
            lowConfidenceCount: 0,
            invalidCellCount: 0,
            invalidRowCount: 0,
        };
    }

    const firstRow = matrix[0] || [];
    const mappedHeaders = firstRow.map(mapHeaderToFieldKey);
    const hasHeaderRow =
        mappedHeaders.filter((m) => m && m !== "__no__").length >= 2;

    const dataRows = hasHeaderRow ? matrix.slice(1) : matrix;

    // Jika tanpa header, deteksi apakah kolom 0 adalah kolom No (angka urut kecil <= 4 digit)
    let skipCol0 = false;
    if (!hasHeaderRow && dataRows.length > 0) {
        const sample = dataRows.slice(0, 5);
        skipCol0 = sample.every((r) => /^\d{1,4}$/.test(String(r[0] || "").trim()));
    }

    const availableSheets = sheetNames.value;
    const items = [];
    const summaryBySheet = {};
    let lowConfidenceCount = 0;
    let invalidCellCount = 0;
    let invalidRowCount = 0;
    let fixedRowCount = 0;
    let hadErrorRowCount = 0;

    const existingNikSet = new Set();
    if (combinedPasteMode.value === "append" && !combinedPasteApplying.value) {
        for (const sName of availableSheets) {
            for (const r of rowsBySheet.value[sName] || []) {
                const n = String(r?.data?.nik || "").trim();
                if (n && !n.includes("*")) {
                    existingNikSet.add(n);
                }
            }
        }
    }

    const previewNikCounts = {};
    const rawPreviewNikCounts = {};
    const preparedItems = [];

    dataRows.forEach((rawCells, rIdx) => {
        const fields = {};
        if (hasHeaderRow) {
            mappedHeaders.forEach((fKey, cIdx) => {
                if (!fKey || fKey === "__no__") return;
                fields[fKey] = rawCells[cIdx] ?? "";
            });
        } else {
            const cells = skipCol0 ? rawCells.slice(1) : rawCells;
            // Urutan standar Rekap / Peserta Didik: NIK | NISN/NIP | Nama | Kelas/Jabatan | Tgl Lahir | JK | Agama | Alergi | Ortu
            fields.nik = cells[0] ?? "";
            fields.nisn_nip = cells[1] ?? "";
            fields.nama = cells[2] ?? "";
            fields.kelas_jabatan = cells[3] ?? "";
            fields.tanggal_lahir = cells[4] ?? "";
            fields.jenis_kelamin = cells[5] ?? "";
            fields.agama = cells[6] ?? "";
            fields.alergi = cells[7] ?? "";
            fields.nama_orang_tua = cells[8] ?? "";
        }

        const classified = classifyRowToTargetSheet(fields, availableSheets);
        const finalSheet = combinedRowOverrides.value[rIdx] || classified.sheet;
        const kind = detectSheetKindClient(finalSheet);
        const targetCols = props.schema?.sheets?.[finalSheet] || [];

        const rawRowData = {};
        const rowData = {};
        const colMap = {};
        const rowOverrides = combinedCellOverrides.value[rIdx];
        for (const col of targetCols) {
            colMap[col.key] = col;
            let rawVal = fields[col.key] ?? "";
            if (col.key === "nisn" && !rawVal && fields.nisn_nip) {
                rawVal = fields.nisn_nip;
            }
            if (col.key === "nip" && !rawVal && fields.nisn_nip) {
                rawVal = fields.nisn_nip;
            }
            if (col.key === "kelas" && !rawVal && fields.kelas_jabatan) {
                rawVal = fields.kelas_jabatan;
            }
            if (col.key === "jabatan" && !rawVal && fields.kelas_jabatan) {
                rawVal = fields.kelas_jabatan;
            }
            let sanitizedRaw;
            if (col.type === "date") {
                const rawTrimmed = String(rawVal ?? "").trim();
                const normDate = normalizeDateInput(rawTrimmed);
                sanitizedRaw = isValidDdMmYyyy(normDate) ? normDate : rawTrimmed;
            } else {
                sanitizedRaw = sanitizeCellValue(col, rawVal);
            }
            if (col.key === "kelas" && kind === "peserta_didik" && !sanitizedRaw) {
                sanitizedRaw = sanitizeCellValue(col, finalSheet);
            }
            if (col.key === "status_penerima") {
                if (kind === "kader") {
                    sanitizedRaw = "Nonaktif";
                } else if (!sanitizedRaw) {
                    sanitizedRaw = "Aktif";
                }
            }
            rawRowData[col.key] = sanitizedRaw;
            rowData[col.key] =
                col.key === "status_penerima" && kind === "kader"
                    ? "Nonaktif"
                    : rowOverrides && rowOverrides[col.key] !== undefined
                      ? String(rowOverrides[col.key])
                      : sanitizedRaw;
        }

        const curNik = String(rowData.nik || "").trim();
        if (curNik && !curNik.includes("*")) {
            previewNikCounts[curNik] = (previewNikCounts[curNik] || 0) + 1;
        }
        const rawNik = String(rawRowData.nik || "").trim();
        if (rawNik && !rawNik.includes("*")) {
            rawPreviewNikCounts[rawNik] = (rawPreviewNikCounts[rawNik] || 0) + 1;
        }

        preparedItems.push({
            rIdx,
            fields,
            classified,
            finalSheet,
            targetCols,
            rawRowData,
            rowData,
            colMap,
            rowOverrides,
        });
    });

    preparedItems.forEach(({
        rIdx,
        fields,
        classified,
        finalSheet,
        targetCols,
        rawRowData,
        rowData,
        colMap,
        rowOverrides,
    }) => {
        const cellErrors = {};
        const cellNotices = {};
        let rowErrCnt = 0;
        let hasInitialError = false;
        for (const col of targetCols) {
            const isAcceptedCustom =
                col.type === "alergi" &&
                Boolean(combinedAcceptedCustomAlergi.value[`${rIdx}-${col.key}`]);
            let errMsg = isAcceptedCustom
                ? ""
                : getCellError({ data: rowData, _isPreview: true }, col);
            if (!errMsg && col.type === "nik" && rowData.nik && !String(rowData.nik).includes("*")) {
                const nikVal = String(rowData.nik).trim();
                if ((previewNikCounts[nikVal] || 0) > 1) {
                    errMsg = "NIK duplikat / sama dengan baris lain";
                } else if (existingNikSet.has(nikVal)) {
                    errMsg = "NIK sudah terdaftar di sheet";
                }
            }
            if (errMsg) {
                cellErrors[col.key] = errMsg;
                rowErrCnt++;
            } else if (col.type === "alergi" && rowData[col.key]) {
                const opts = col.options || [];
                const optsLower = new Set(opts.map((o) => o.toLowerCase()));
                const toks = parseAlergiTokens(rowData[col.key], opts);
                const unknown = toks.filter((t) => !optsLower.has(t.toLowerCase()));
                if (unknown.length > 0) {
                    cellNotices[col.key] = `Aman (dipisah koma) • Periksa: ${unknown.join(", ")}`;
                }
            }
            if (!hasInitialError && (rowOverrides || isAcceptedCustom)) {
                let rawErr = getCellError({ data: rawRowData, _isPreview: true }, col);
                if (!rawErr && col.type === "nik" && rawRowData.nik && !String(rawRowData.nik).includes("*")) {
                    const rNik = String(rawRowData.nik).trim();
                    if ((rawPreviewNikCounts[rNik] || 0) > 1 || existingNikSet.has(rNik)) {
                        rawErr = "NIK duplikat";
                    }
                }
                if (rawErr) {
                    hasInitialError = true;
                }
            }
        }
        const hadError = hasInitialError || rowErrCnt > 0;
        const isFixed = hadError && rowErrCnt === 0;
        if (rowErrCnt > 0) {
            invalidCellCount += rowErrCnt;
            invalidRowCount++;
        }
        if (hadError) hadErrorRowCount++;
        if (isFixed) fixedRowCount++;

        if (classified.confidence === "low" && !combinedRowOverrides.value[rIdx]) {
            lowConfidenceCount++;
        }

        summaryBySheet[finalSheet] = (summaryBySheet[finalSheet] || 0) + 1;
        items.push({
            idx: rIdx,
            rawRole: fields.kelas_jabatan || fields.kelas || fields.jabatan || fields.kategori || "-",
            nama: rowData.nama || fields.nama || "(Tanpa Nama)",
            nik: rowData.nik || "-",
            targetSheet: finalSheet,
            confidence: combinedRowOverrides.value[rIdx] ? "high" : classified.confidence,
            colMap,
            cellErrors,
            cellNotices,
            hasError: rowErrCnt > 0,
            hadError,
            isFixed,
            data: rowData,
        });
    });

    const sheetTargetSummaries = availableSheets.map((sName) => {
        const pasted = summaryBySheet[sName] || 0;
        const existing = combinedPasteApplying.value
            ? 0
            : combinedPasteMode.value === "replace"
              ? 0
              : (rowsBySheet.value[sName] || []).filter(rowHasAnyValue).length;
        const projected = existing + pasted;
        const target = Number(props.schema?.targets_by_sheet?.[sName] || 0);
        const diff = projected - target;
        let status = "pass";
        if (target > 0) {
            if (diff < 0) status = "kurang";
            else if (diff > 0) status = "lebih";
        } else if (projected > 0) {
            status = "lebih";
        }
        return {
            sheet: sName,
            pasted,
            existing,
            projected,
            target,
            diff,
            status,
        };
    });

    return {
        items,
        summaryBySheet,
        sheetTargetSummaries,
        lowConfidenceCount,
        invalidCellCount,
        invalidRowCount,
        fixedRowCount,
        hadErrorRowCount,
    };
});

const totalFilledAllSheets = computed(() => {
    const map = rowsBySheet.value || {};
    const isPosyandu =
        props.schema?.satuan_type === "posyandu" ||
        String(props.kelompok?.kategori || "").toLowerCase().includes("posyandu");
    let total = 0;
    for (const sName of sheetNames.value) {
        if (isPosyandu && detectSheetKindClient(sName) === "kader") {
            continue;
        }
        const cols = props.schema?.sheets?.[sName] || [];
        const rows = map[sName] || [];
        total += rows.filter((r) =>
            cols.length > 0
                ? cols.some((c) => String(r?.data?.[c.key] || "").trim() !== "")
                : Object.values(r?.data || {}).some((v) => String(v || "").trim() !== "")
        ).length;
    }
    return total;
});

watch(
    totalFilledAllSheets,
    (val) => {
        emit("total-filled-change", val);
    },
    { immediate: true }
);

const combinedFilteredPreviewItems = computed(() => {
    let items = combinedPastePreview.value.items;
    if (combinedPreviewSheetFilter.value !== "all") {
        items = items.filter((it) => it.targetSheet === combinedPreviewSheetFilter.value);
    }
    if (combinedPreviewOnlyInvalid.value && combinedPastePreview.value.hadErrorRowCount > 0) {
        items = items.filter((it) => it.hadError);
    }
    return items;
});

watch(
    () => combinedPastePreview.value.hadErrorRowCount,
    (cnt) => {
        if (cnt === 0 && combinedPreviewOnlyInvalid.value) {
            combinedPreviewOnlyInvalid.value = false;
        }
    }
);

async function applyCombinedPaste() {
    const items = combinedPastePreview.value.items;
    if (items.length === 0 || combinedPasteApplying.value || !props.canAdd) {
        return;
    }

    combinedPasteApplying.value = true;
    editingCombinedCell.value = null;
    combinedAlergiPopover.value.open = false;
    combinedPasteError.value = "";
    combinedPasteProgress.value = { current: 0, total: 0, label: "Menyiapkan data..." };
    try {
        const grouped = {};
        for (const item of items) {
            if (!grouped[item.targetSheet]) grouped[item.targetSheet] = [];
            grouped[item.targetSheet].push(item.data);
        }

        const affectedSheets = Object.keys(grouped);
        const preparedBySheet = {};
        let totalBatches = 0;

        for (const sName of affectedSheets) {
            const existing = rowsBySheet.value[sName] || [];
            pushUndoSnapshot(sName, cloneSheetRows(existing));

            const newRows = grouped[sName].map((dataObj, idx) => ({
                _localKey: nextLocalKey(),
                uid: null,
                client_key: makeClientKey(),
                sub_kategori: sName,
                urutan: (combinedPasteMode.value === "replace" ? 0 : existing.length) + idx + 1,
                version: 1,
                data: dataObj,
            }));

            let nextSheetRows;
            if (combinedPasteMode.value === "replace") {
                nextSheetRows = newRows;
            } else {
                const trimmedExisting = existing.filter((r) => rowHasAnyValue(r));
                nextSheetRows = [
                    ...trimmedExisting,
                    ...newRows.map((nr, i) => ({
                        ...nr,
                        urutan: trimmedExisting.length + i + 1,
                    })),
                ];
            }
            preparedBySheet[sName] = { existing, nextSheetRows };
            totalBatches += Math.max(1, Math.ceil(nextSheetRows.length / 150));
        }

        combinedPasteProgress.value = {
            current: 0,
            total: totalBatches,
            label: "Memulai penyimpanan...",
        };

        let completedBatches = 0;
        for (const sName of affectedSheets) {
            const { existing, nextSheetRows } = preparedBySheet[sName];

            if (combinedPasteMode.value === "replace") {
                const toDeleteUids = existing.map((r) => r.uid).filter(Boolean);
                if (toDeleteUids.length > 0 && props.canDelete) {
                    combinedPasteProgress.value = {
                        current: completedBatches,
                        total: totalBatches,
                        label: `Membersihkan data lama ${sName}...`,
                    };
                    await axios.delete(props.destroyRowsUrl, {
                        data: { uids: toDeleteUids },
                    });
                }
            }

            // Simpan ke server per batch (150 baris per request)
            for (let i = 0; i < nextSheetRows.length; i += 150) {
                combinedPasteProgress.value = {
                    current: completedBatches,
                    total: totalBatches,
                    label: `Menyimpan ${sName}...`,
                };
                const chunk = nextSheetRows.slice(i, i + 150);
                const payloadRows = chunk.map((r, cIdx) => ({
                    uid: r.uid || undefined,
                    client_key: r.client_key || undefined,
                    urutan: i + cIdx + 1,
                    version: r.version || 1,
                    data: r.data,
                }));
                const { data } = await axios.post(props.bulkUpsertUrl, {
                    sub_kategori: sName,
                    rows: payloadRows,
                    editor_name: props.editorName || "Admin",
                });
                if (Array.isArray(data?.saved)) {
                    for (const saved of data.saved) {
                        const target = nextSheetRows.find(
                            (r) =>
                                (saved.uid && r.uid === saved.uid) ||
                                (saved.client_key && r.client_key === saved.client_key)
                        );
                        if (target) {
                            target.uid = saved.uid;
                            target.version = saved.version;
                            delete target.client_key;
                        }
                    }
                }
                if (data?.syncTimestamp) {
                    syncTimestamp.value = data.syncTimestamp;
                }
                completedBatches++;
                combinedPasteProgress.value = {
                    current: completedBatches,
                    total: totalBatches,
                    label: `Menyimpan ${sName}...`,
                };
            }

            rowsBySheet.value[sName] = nextSheetRows;
        }

        if (affectedSheets.length > 0 && !grouped[activeSheet.value]) {
            activeSheet.value = affectedSheets[0];
        }
        saveState.value = "saved";
        saveMessage.value = `${items.length} baris berhasil dikelompokkan & disimpan`;
        emit("rows-updated", rowsBySheet.value);
        combinedSuccessInfo.value = {
            count: items.length,
            sheets: affectedSheets.length,
        };
        closeCombinedPasteModal();
        showCombinedSuccessModal.value = true;
    } catch (err) {
        const msg =
            err?.response?.data?.message ||
            err?.message ||
            "Gagal memproses paste gabungan";
        combinedPasteError.value = msg;
        saveState.value = "error";
        saveMessage.value = msg;
    } finally {
        combinedPasteApplying.value = false;
    }
}

function handleCellInput(row, rowIdx, col, value, inputEl = null) {
    if (!props.canEdit) return;
    if (cellSnapshotBeforeEdit && !cellSnapshotBeforeEdit.dirty) {
        pushUndoSnapshot(
            cellSnapshotBeforeEdit.sheetName,
            cellSnapshotBeforeEdit.rows
        );
        cellSnapshotBeforeEdit.dirty = true;
    }
    const prevVal = String(row?.data?.[col.key] || "");
    const sanitized = sanitizeCellValue(col, value, prevVal);
    if (inputEl && inputEl.value !== sanitized) {
        inputEl.value = sanitized;
    }
    if (!row.data) row.data = {};
    row.data[col.key] = sanitized;
    queueRowSave(activeSheet.value, row, rowIdx, col.key);
}

function handleFormulaInput(value) {
    if (
        !props.canEdit ||
        activeCell.value.rowIdx === null ||
        !activeCell.value.colKey
    ) {
        return;
    }
    const rowIdx = activeCell.value.rowIdx;
    const colKey = activeCell.value.colKey;
    const row = activeRows.value[rowIdx];
    const col = activeColumns.value[activeCell.value.colIdx];
    if (!row || !col || col.locked) return;

    if (!cellSnapshotBeforeEdit || !cellSnapshotBeforeEdit.dirty) {
        pushUndoSnapshot(
            activeSheet.value,
            cloneSheetRows(rowsBySheet.value[activeSheet.value] || [])
        );
        if (cellSnapshotBeforeEdit) cellSnapshotBeforeEdit.dirty = true;
    }
    if (!row.data) row.data = {};
    row.data[colKey] = value;
    queueRowSave(activeSheet.value, row, rowIdx, colKey);
}

function handleCellBlur(row, rowIdx, col) {
    if (col.type === "alergi") {
        alergiPopover.value.open = false;
    }
    if (!props.canEdit) return;
    if (col.type === "date" && row.data?.[col.key]) {
        const norm = normalizeDateInput(row.data[col.key]);
        if (norm !== row.data[col.key]) {
            row.data[col.key] = norm;
            queueRowSave(activeSheet.value, row, rowIdx, col.key);
        }
    }
}

function focusCell(displayIdx, colIdx) {
    const el = document.querySelector(
        `[data-bnba-cell="${displayIdx}-${colIdx}"]`
    );
    if (el) {
        el.focus();
        return true;
    }
    return false;
}

function handleKeyDown(e, displayIdx, colIdx) {
    if (e.key === "Escape" && alergiPopover.value.open) {
        alergiPopover.value.open = false;
        return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "z") {
        e.preventDefault();
        if (e.shiftKey) {
            performRedo();
        } else {
            performUndo();
        }
        return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "y") {
        e.preventDefault();
        performRedo();
        return;
    }

    if (e.key === "Enter") {
        e.preventDefault();
        if (!focusCell(displayIdx + 1, colIdx)) {
            if (props.canAdd && displayIdx === filteredRows.value.length - 1) {
                addRows(1, true, colIdx);
            }
        }
    } else if (e.key === "ArrowDown") {
        if (focusCell(displayIdx + 1, colIdx)) e.preventDefault();
    } else if (e.key === "ArrowUp") {
        if (focusCell(displayIdx - 1, colIdx)) e.preventDefault();
    } else if (e.key === "ArrowRight") {
        const input = e.target;
        if (
            input.selectionStart === input.value.length &&
            input.selectionEnd === input.value.length
        ) {
            if (focusCell(displayIdx, colIdx + 1)) e.preventDefault();
        }
    } else if (e.key === "ArrowLeft") {
        const input = e.target;
        if (input.selectionStart === 0 && input.selectionEnd === 0) {
            if (focusCell(displayIdx, colIdx - 1)) e.preventDefault();
        }
    }
}

function handlePaste(e, startRowIdx, startColIdx) {
    if (!props.canEdit) return;
    const text = (e.clipboardData || window.clipboardData).getData("text");
    if (!text || (!text.includes("\t") && !text.includes("\n"))) {
        return;
    }

    e.preventDefault();
    const parsed = parseTsv(text);
    if (parsed.length === 0) return;

    const sheetName = activeSheet.value;
    const cols = activeColumns.value;
    const list = rowsBySheet.value[sheetName] || [];

    pushUndoSnapshot(sheetName, list);

    const touchedRows = new Map();
    parsed.forEach((pastedCells, rOffset) => {
        const targetIdx = startRowIdx + rOffset;
        if (targetIdx < 0) return;
        if (targetIdx >= list.length) {
            if (!props.canAdd) return;
            while (list.length <= targetIdx) {
                list.push({
                    _localKey: nextLocalKey(),
                    uid: null,
                    client_key: makeClientKey(),
                    sub_kategori: sheetName,
                    urutan: list.length,
                    version: 1,
                    data: {},
                });
            }
        }
        const rowObj = list[targetIdx];
        if (!rowObj.data) rowObj.data = {};
        const rowChangedCols = new Set();

        pastedCells.forEach((val, cOffset) => {
            const col = cols[startColIdx + cOffset];
            if (!col || col.locked) return;
            const raw = val.trim();
            if (col.type === "date") {
                rowObj.data[col.key] = normalizeDateInput(raw);
            } else {
                rowObj.data[col.key] = sanitizeCellValue(col, raw);
            }
            rowChangedCols.add(col.key);
        });
        // Auto-isi kolom kelas sesuai nama sheet (terkunci mengikuti sheet)
        const kelasCol = cols.find((c) => c.type === "kelas");
        if (kelasCol && (kelasCol.locked || !rowObj.data[kelasCol.key])) {
            const lockedKelas = kelasCol.default || sheetName;
            if (kelasCol.locked || (kelasCol.options || []).includes(lockedKelas)) {
                rowObj.data[kelasCol.key] = lockedKelas;
                rowChangedCols.add(kelasCol.key);
            }
        }
        if (detectSheetKindClient(sheetName) === "kader") {
            rowObj.data.status_penerima = "Nonaktif";
            rowChangedCols.add("status_penerima");
        } else if (!rowObj.data.status_penerima) {
            rowObj.data.status_penerima = "Aktif";
            rowChangedCols.add("status_penerima");
        }
        if (rowChangedCols.size > 0) {
            touchedRows.set(targetIdx, Array.from(rowChangedCols));
        }
    });

    rowsBySheet.value[sheetName] = list;
    for (const [idx, changedCols] of touchedRows.entries()) {
        queueRowSave(sheetName, list[idx], idx, changedCols);
    }
}

function addRows(count = 1, focusNew = false, colIdx = 0) {
    if (!props.canAdd) return;
    const sheetName = activeSheet.value;
    if (!rowsBySheet.value[sheetName]) {
        rowsBySheet.value[sheetName] = [];
    }
    const list = rowsBySheet.value[sheetName];
    pushUndoSnapshot(sheetName, list);

    const startDisplayIdx = filteredRows.value.length;

    for (let i = 0; i < count; i++) {
        const defaultData = {};
        const kelasCol = activeColumns.value.find((c) => c.type === "kelas");
        if (kelasCol && (kelasCol.options || []).includes(sheetName)) {
            defaultData[kelasCol.key] = sheetName;
        }
        if (detectSheetKindClient(sheetName) === "kader") {
            defaultData.status_penerima = "Nonaktif";
        } else {
            defaultData.status_penerima = "Aktif";
        }
        const newRow = {
            _localKey: nextLocalKey(),
            uid: null,
            client_key: makeClientKey(),
            sub_kategori: sheetName,
            urutan: list.length,
            version: 1,
            data: defaultData,
        };
        list.push(newRow);
        queueRowSave(sheetName, newRow, list.length - 1);
    }

    if (focusNew) {
        setTimeout(() => {
            focusCell(startDisplayIdx, colIdx);
        }, 30);
    }
}

function bulkSetStatusPenerima(statusVal) {
    if (!props.canEdit) return;
    const sheetName = activeSheet.value;
    if (detectSheetKindClient(sheetName) === "kader") return;
    const list = rowsBySheet.value[sheetName] || [];
    if (list.length === 0) return;

    pushUndoSnapshot(sheetName, list);
    const targets = filteredRows.value;
    let updated = 0;
    for (const { row, idx } of targets) {
        if (!row) continue;
        if (!row.uid && !rowHasAnyValue(row) && statusVal === "") continue;
        if (!row.uid && !rowHasAnyValue(row)) continue;
        if (!row.data) row.data = {};
        if ((row.data.status_penerima || "") === statusVal) continue;
        row.data.status_penerima = statusVal;
        queueRowSave(sheetName, row, idx, ["status_penerima"]);
        updated++;
    }
    if (updated === 0) {
        undoStack.value.pop();
    }
}

function toggleSelectRow(uid) {
    if (!uid) return;
    const next = new Set(selectedUids.value);
    if (next.has(uid)) {
        next.delete(uid);
    } else {
        next.add(uid);
    }
    selectedUids.value = next;
}

function toggleSelectAll() {
    const uids = filteredRows.value.map((x) => x.row.uid).filter(Boolean);
    if (uids.length > 0 && uids.every((u) => selectedUids.value.has(u))) {
        selectedUids.value = new Set();
    } else {
        selectedUids.value = new Set(uids);
    }
}

// Clipboard internal untuk Copy / Cut / Paste / Pindah Sheet antar baris
const rowClipboard = ref({
    mode: null, // 'copy' | 'cut'
    sourceSheet: null,
    items: [],
});

const otherSheetNames = computed(() =>
    sheetNames.value.filter((s) => s !== activeSheet.value)
);

function getRowIdentityKey(row) {
    return row?.uid || row?.client_key || row?._localKey || null;
}

function isRowInCutClipboard(row) {
    if (
        rowClipboard.value.mode !== "cut" ||
        rowClipboard.value.sourceSheet !== activeSheet.value
    ) {
        return false;
    }
    const idKey = getRowIdentityKey(row);
    if (!idKey) return false;
    return rowClipboard.value.items.some((it) => it.idKey === idKey);
}

function clearRowClipboard() {
    rowClipboard.value = { mode: null, sourceSheet: null, items: [] };
}

function getSelectedRowsInActiveSheet() {
    const list = rowsBySheet.value[activeSheet.value] || [];
    if (selectedUids.value.size === 0) return [];
    return list.filter((r) => r.uid && selectedUids.value.has(r.uid));
}

function getContextTargetRows() {
    const list = rowsBySheet.value[activeSheet.value] || [];
    const clicked = list[rowContextMenu.value.rowIdx];
    if (!clicked) return [];
    if (
        selectedUids.value.size > 0 &&
        clicked.uid &&
        selectedUids.value.has(clicked.uid)
    ) {
        return getSelectedRowsInActiveSheet();
    }
    return [clicked];
}

function adaptRowDataForSheet(sourceData, targetSheet) {
    const targetCols = props.schema?.sheets?.[targetSheet] || [];
    const kind = detectSheetKindClient(targetSheet);
    const adapted = {};
    for (const col of targetCols) {
        let rawVal = sourceData?.[col.key] ?? "";
        if (!rawVal) {
            if (col.key === "nisn" && sourceData?.nip) {
                rawVal = sourceData.nip;
            } else if (col.key === "nip" && sourceData?.nisn) {
                rawVal = sourceData.nisn;
            } else if (col.key === "jabatan" && sourceData?.kelas) {
                rawVal = sourceData.kelas;
            } else if (col.key === "kelas" && sourceData?.jabatan) {
                rawVal = sourceData.jabatan;
            }
        }
        let val = sanitizeCellValue(col, rawVal);
        if (
            col.key === "kelas" &&
            kind === "peserta_didik" &&
            (col.options || []).includes(targetSheet)
        ) {
            val = targetSheet;
        }
        if (col.key === "status_penerima") {
            if (kind === "kader") {
                val = "Nonaktif";
            } else if (!val) {
                val = "Aktif";
            }
        }
        adapted[col.key] = val;
    }
    return adapted;
}

function copyRows(targetRows) {
    const rows = (targetRows || []).filter(Boolean);
    if (rows.length === 0) return;
    rowClipboard.value = {
        mode: "copy",
        sourceSheet: activeSheet.value,
        items: rows.map((r) => ({
            idKey: getRowIdentityKey(r),
            uid: r.uid || null,
            data: { ...(r.data || {}) },
        })),
    };
    const cols = activeColumns.value;
    const tsv = rows
        .map((r) =>
            cols
                .map((c) =>
                    String(r.data?.[c.key] || "")
                        .replace(/\t/g, " ")
                        .replace(/\r?\n/g, " ")
                )
                .join("\t")
        )
        .join("\n");
    navigator.clipboard?.writeText(tsv).catch(() => {});
    saveState.value = "saved";
    saveMessage.value = `${rows.length} baris disalin`;
    closeRowContextMenu();
}

function cutRows(targetRows) {
    if (!props.canDelete) return;
    const rows = (targetRows || []).filter(Boolean);
    if (rows.length === 0) return;
    rowClipboard.value = {
        mode: "cut",
        sourceSheet: activeSheet.value,
        items: rows.map((r) => ({
            idKey: getRowIdentityKey(r),
            uid: r.uid || null,
            data: { ...(r.data || {}) },
        })),
    };
    saveState.value = "saved";
    saveMessage.value = `${rows.length} baris dipotong — buka sheet tujuan lalu klik Tempel`;
    closeRowContextMenu();
}

async function removeSourceRowsAfterMove(sourceSheet, itemsToRemove) {
    if (!sourceSheet || !itemsToRemove || itemsToRemove.length === 0) return;
    const idKeys = new Set(itemsToRemove.map((it) => it.idKey).filter(Boolean));
    const uids = itemsToRemove.map((it) => it.uid).filter(Boolean);

    localMutationEpoch += 1;
    uids.forEach((u) => {
        recentlyDeletedUids.add(u);
        pendingQueue.delete(`${sourceSheet}::${u}`);
    });
    idKeys.forEach((k) => {
        pendingQueue.delete(`${sourceSheet}::${k}`);
    });

    rowsBySheet.value[sourceSheet] = (rowsBySheet.value[sourceSheet] || []).filter(
        (r) => !idKeys.has(getRowIdentityKey(r))
    );

    if (uids.length > 0 && props.canDelete) {
        try {
            await axios.delete(props.destroyRowsUrl, {
                data: { uids, editor_name: props.editorName || undefined },
            });
        } catch (err) {
            uids.forEach((u) => recentlyDeletedUids.delete(u));
            saveState.value = "error";
            saveMessage.value =
                err?.response?.data?.message || "Sebagian baris asal gagal dihapus";
        }
    }
}

async function pasteRowClipboard(insertAfterIdx = null) {
    if (!props.canAdd || rowClipboard.value.items.length === 0) return;
    const targetSheet = activeSheet.value;
    const targetCols = props.schema?.sheets?.[targetSheet] || [];
    const dirtyKeys = targetCols.map((c) => c.key);
    const clip = rowClipboard.value;

    if (!rowsBySheet.value[targetSheet]) {
        rowsBySheet.value[targetSheet] = [];
    }
    const list = rowsBySheet.value[targetSheet];
    pushUndoSnapshot(targetSheet, list);

    const insertIdx =
        insertAfterIdx !== null && insertAfterIdx >= 0
            ? Math.min(insertAfterIdx + 1, list.length)
            : list.length;

    const newRows = clip.items.map((item, i) => ({
        _localKey: nextLocalKey(),
        uid: null,
        client_key: makeClientKey(),
        sub_kategori: targetSheet,
        urutan: insertIdx + i,
        version: 1,
        data: adaptRowDataForSheet(item.data, targetSheet),
    }));

    list.splice(insertIdx, 0, ...newRows);

    if (insertAfterIdx !== null) {
        for (let i = insertIdx; i < list.length; i++) {
            list[i].urutan = i;
            if (i < insertIdx + newRows.length) {
                queueRowSave(targetSheet, list[i], i, dirtyKeys, true);
            } else if (list[i].uid || rowHasAnyValue(list[i])) {
                queueRowSave(targetSheet, list[i], i, [], true);
            }
        }
    } else {
        newRows.forEach((nr, i) => {
            queueRowSave(targetSheet, nr, insertIdx + i, dirtyKeys, true);
        });
    }

    const wasCut = clip.mode === "cut";
    const sourceSheet = clip.sourceSheet;
    const cutItems = clip.items;

    closeRowContextMenu();

    if (wasCut && props.canDelete) {
        clearRowClipboard();
        selectedUids.value = new Set();
        await removeSourceRowsAfterMove(sourceSheet, cutItems);
    }

    await flushPending();
    saveState.value = "saved";
    saveMessage.value = wasCut
        ? `${newRows.length} baris dipindahkan ke ${targetSheet}`
        : `${newRows.length} baris ditempel ke ${targetSheet}`;
}

async function moveRowsToSheet(targetRows, targetSheet) {
    if (!props.canAdd || !props.canDelete) return;
    if (!targetSheet || targetSheet === activeSheet.value) return;
    const rows = (targetRows || []).filter(Boolean);
    if (rows.length === 0) return;

    const sourceSheet = activeSheet.value;
    const targetCols = props.schema?.sheets?.[targetSheet] || [];
    const dirtyKeys = targetCols.map((c) => c.key);

    if (!rowsBySheet.value[targetSheet]) {
        rowsBySheet.value[targetSheet] = [];
    }
    const targetList = rowsBySheet.value[targetSheet];
    const startIdx = targetList.length;

    const itemsToMove = rows.map((r) => ({
        idKey: getRowIdentityKey(r),
        uid: r.uid || null,
        data: { ...(r.data || {}) },
    }));

    const newRows = itemsToMove.map((item, i) => ({
        _localKey: nextLocalKey(),
        uid: null,
        client_key: makeClientKey(),
        sub_kategori: targetSheet,
        urutan: startIdx + i,
        version: 1,
        data: adaptRowDataForSheet(item.data, targetSheet),
    }));

    targetList.push(...newRows);
    newRows.forEach((nr, i) => {
        queueRowSave(targetSheet, nr, startIdx + i, dirtyKeys, true);
    });

    closeRowContextMenu();
    selectedUids.value = new Set();
    if (
        rowClipboard.value.mode === "cut" &&
        rowClipboard.value.sourceSheet === sourceSheet
    ) {
        clearRowClipboard();
    }

    await removeSourceRowsAfterMove(sourceSheet, itemsToMove);
    await flushPending();
    saveState.value = "saved";
    saveMessage.value = `${newRows.length} baris dipindahkan ke ${targetSheet}`;
}

async function deleteSelectedRows() {
    if (!props.canDelete || selectedUids.value.size === 0 || isDeleting) return;
    const uids = Array.from(selectedUids.value);
    const sheetName = activeSheet.value;

    isDeleting = true;
    localMutationEpoch += 1;
    uids.forEach((u) => {
        recentlyDeletedUids.add(u);
        pendingQueue.delete(`${sheetName}::${u}`);
    });

    saveState.value = "saving";
    saveMessage.value = "Menghapus baris...";

    try {
        await axios.delete(props.destroyRowsUrl, {
            data: { uids, editor_name: props.editorName || undefined },
        });
        rowsBySheet.value[sheetName] = (
            rowsBySheet.value[sheetName] || []
        ).filter((r) => !uids.includes(r.uid));
        selectedUids.value = new Set();
        saveState.value = "saved";
        saveMessage.value = "Baris dihapus";
        emit("rows-updated", rowsBySheet.value);
    } catch (err) {
        uids.forEach((u) => recentlyDeletedUids.delete(u));
        saveState.value = "error";
        const status = err?.response?.status;
        if (status === 403 || status === 422) {
            saveMessage.value =
                err?.response?.data?.message || "Tidak diizinkan menghapus";
        } else {
            saveMessage.value = "Gagal menghapus baris, coba lagi";
        }
    } finally {
        isDeleting = false;
    }
}

async function copyAllToClipboard() {
    const cols = activeColumns.value;
    const header = cols.map((c) => c.label).join("\t");
    const lines = filteredRows.value.map(({ row }) =>
        cols
            .map((c) =>
                String(row.data?.[c.key] || "")
                    .replace(/\t/g, " ")
                    .replace(/\r?\n/g, " ")
            )
            .join("\t")
    );
    const tsv = [header, ...lines].join("\n");
    await navigator.clipboard?.writeText(tsv);
    saveState.value = "saved";
    saveMessage.value = "Data sheet disalin (siap paste ke Excel)";
}

async function exportExcel() {
    const wb = new ExcelJS.Workbook();
    for (const sheetName of sheetNames.value) {
        const ws = wb.addWorksheet(sheetName.slice(0, 31));
        const cols = props.schema.sheets[sheetName] || [];
        const headers = ["No", ...cols.map((c) => c.label)];
        ws.addRow(headers);
        ws.getRow(1).font = { bold: true };

        const list = rowsBySheet.value[sheetName] || [];
        list.forEach((r, idx) => {
            ws.addRow([idx + 1, ...cols.map((c) => r.data?.[c.key] || "")]);
        });

        ws.columns.forEach((col, i) => {
            col.width = i === 0 ? 6 : 22;
        });
    }

    const buffer = await wb.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `BNBA_${props.kelompok.nama_kelompok.replace(/[^a-zA-Z0-9_-]/g, "_")}.xlsx`;
    a.click();
    URL.revokeObjectURL(url);
}

async function pollChanges(forceFull = false) {
    if (
        isPolling.value ||
        isFlushing ||
        isDeleting ||
        pendingQueue.size > 0 ||
        document.visibilityState !== "visible"
    ) {
        return;
    }
    const epochAtStart = localMutationEpoch;
    isPolling.value = true;
    try {
        const { data } = await axios.get(props.changesUrl, {
            params: {
                since: syncTimestamp.value,
                full: forceFull ? 1 : undefined,
                viewer_id: viewerId,
                viewer_name: props.editorName || undefined,
                active_sheet: activeSheet.value,
                active_row_uid: activeCell.value.rowUid || "",
                active_col_key: activeCell.value.colKey || "",
                active_cell_label:
                    activeCellAddress.value !== "—"
                        ? activeCellAddress.value
                        : "",
            },
        });
        if (Array.isArray(data.active_users)) {
            activeUsers.value = data.active_users;
        }
        if (data.share_config) {
            emit("share-config-updated", data.share_config);
        }

        // Jika ada edit/paste/hapus lokal selama request polling berlangsung, abaikan delta baris agar tidak menduplikasi atau mengembalikan baris
        if (
            isFlushing ||
            isDeleting ||
            pendingQueue.size > 0 ||
            epochAtStart !== localMutationEpoch
        ) {
            return;
        }

        if (data.syncTimestamp) {
            syncTimestamp.value = data.syncTimestamp;
        }

        // Full sync: ganti seluruh isi sheet secara bersih sesuai database
        if (data.full_sync && Array.isArray(data.all_rows)) {
            const grouped = {};
            for (const s of sheetNames.value) {
                grouped[s] = [];
            }
            for (const r of data.all_rows) {
                if (!grouped[r.sub_kategori]) grouped[r.sub_kategori] = [];
                grouped[r.sub_kategori].push({
                    ...r,
                    _localKey: r.uid || nextLocalKey(),
                });
            }
            rowsBySheet.value = grouped;
            return;
        }

        const activeEl = document.activeElement;
        const activeCellUid = activeEl?.dataset?.rowUid || activeCell.value.rowUid || null;
        const activeColKey = activeCell.value.colKey || null;
        const touchedSheets = new Set();

        for (const row of data.upserted || []) {
            if (recentlyDeletedUids.has(row.uid)) continue;
            const list = rowsBySheet.value[row.sub_kategori] || [];
            const idx = list.findIndex((r) => r.uid === row.uid);
            if (idx !== -1) {
                if ((row.version || 0) > (list[idx].version || 0)) {
                    list[idx].urutan = row.urutan;
                    list[idx].version = row.version;
                    list[idx].updated_at = row.updated_at;
                    list[idx].updated_by_name = row.updated_by_name;
                    if (!list[idx].data) list[idx].data = {};
                    for (const [cKey, cVal] of Object.entries(row.data || {})) {
                        // Jangan timpa HANYA sel yang sedang aktif diketik atau sedang antre disimpan
                        const isCurrentlyEditingThisCell =
                            row.uid === activeCellUid && cKey === activeColKey;
                        if (
                            isCurrentlyEditingThisCell ||
                            isCellDirtyInQueue(row.sub_kategori, row.uid, cKey)
                        ) {
                            continue;
                        }
                        list[idx].data[cKey] = cVal;
                    }
                    touchedSheets.add(row.sub_kategori);
                }
            } else {
                list.push({
                    ...row,
                    _localKey: row.uid || nextLocalKey(),
                });
                touchedSheets.add(row.sub_kategori);
            }
            rowsBySheet.value[row.sub_kategori] = list;
        }

        for (const sName of touchedSheets) {
            const seenUids = new Set();
            rowsBySheet.value[sName] = rowsBySheet.value[sName]
                .filter((r) => {
                    if (!r.uid) return true;
                    if (seenUids.has(r.uid)) return false;
                    seenUids.add(r.uid);
                    return true;
                })
                .sort((a, b) => ((a.urutan ?? 0) - (b.urutan ?? 0)) || ((a.id ?? 0) - (b.id ?? 0)));
        }

        const deletedSet = new Set(data.deleted_uids || []);
        if (deletedSet.size > 0) {
            for (const s of sheetNames.value) {
                rowsBySheet.value[s] = (rowsBySheet.value[s] || []).filter(
                    (r) => !deletedSet.has(r.uid)
                );
            }
        }

        // Self-healing: jika jumlah baris lokal di sheet mana pun tidak sama dengan server, lakukan full resync
        if (data.sheet_counts && !forceFull) {
            const hasMismatch = sheetNames.value.some((s) => {
                const localSavedCount = (rowsBySheet.value[s] || []).filter(
                    (r) => Boolean(r.uid)
                ).length;
                const serverCount = Number(data.sheet_counts[s] || 0);
                return localSavedCount !== serverCount;
            });
            if (hasMismatch) {
                isPolling.value = false;
                await pollChanges(true);
                return;
            }
        }
    } catch (err) {
        if (err?.response?.status === 403 && err?.response?.data?.link_revoked) {
            emit("link-revoked");
        }
    } finally {
        isPolling.value = false;
    }
}

watch(activeSheet, () => {
    activeCell.value = {
        displayIdx: null,
        rowIdx: null,
        colIdx: null,
        rowUid: null,
        colKey: null,
    };
    pollChanges();
});

function scheduleNextPoll() {
    clearTimeout(pollTimer);
    const interval = otherCollaborators.value.length > 0 ? 2500 : 10000;
    pollTimer = setTimeout(async () => {
        await pollChanges();
        scheduleNextPoll();
    }, interval);
}

function handleVisibilityChange() {
    if (document.visibilityState === "visible") {
        pollChanges().then(() => scheduleNextPoll());
    }
}

let removeInertiaBeforeListener = null;
let removePopstateGuardListener = null;

onMounted(() => {
    pollChanges().then(() => scheduleNextPoll());
    window.addEventListener("click", closeRowContextMenu);
    window.addEventListener("beforeunload", handleCombinedBeforeUnload);
    window.addEventListener("keydown", handleCombinedKeydown);
    removePopstateGuardListener = registerPopstateGuard(handleCombinedPopstate);
    document.addEventListener("visibilitychange", handleVisibilityChange);

    if (typeof router?.on === "function") {
        removeInertiaBeforeListener = router.on("before", (event) => {
            if (!hasCombinedPasteDirtyWork.value) return true;
            if (typeof event?.preventDefault === "function") {
                event.preventDefault();
            }
            const visit = event?.detail?.visit;
            if (visit) {
                pendingInertiaVisit.value = {
                    url: visit.url?.href || String(visit.url || ""),
                    method: visit.method || "get",
                    data: visit.data || {},
                };
            } else {
                pendingInertiaVisit.value = null;
            }
            combinedCloseConfirmMode.value = "navigate";
            showCombinedCloseConfirm.value = true;
            return false;
        });
    }

    try {
        const params = new URLSearchParams(window.location.search);
        const targetSheet = params.get("sheet");
        const targetRowRaw = params.get("row");
        const targetCol = params.get("col");
        if (targetSheet && props.schema?.sheets?.[targetSheet]) {
            activeSheet.value = targetSheet;
            if (targetRowRaw !== null && targetCol) {
                const targetRowIdx = Number(targetRowRaw);
                const cols = props.schema.sheets[targetSheet] || [];
                const targetColIdx = cols.findIndex((c) => c.key === targetCol);
                if (!Number.isNaN(targetRowIdx) && targetColIdx !== -1) {
                    setTimeout(() => {
                        const el = document.querySelector(
                            `[data-bnba-cell="${targetRowIdx}-${targetColIdx}"]`
                        );
                        if (el) {
                            el.scrollIntoView({ behavior: "smooth", block: "center" });
                            el.focus();
                        }
                    }, 150);
                }
            }
        }
    } catch {
        // ignore invalid URL params
    }
});

onBeforeUnmount(() => {
    clearTimeout(flushTimer);
    clearTimeout(pollTimer);
    window.removeEventListener("click", closeRowContextMenu);
    window.removeEventListener("beforeunload", handleCombinedBeforeUnload);
    window.removeEventListener("keydown", handleCombinedKeydown);
    if (typeof removePopstateGuardListener === "function") {
        removePopstateGuardListener();
        removePopstateGuardListener = null;
    }
    document.removeEventListener("visibilitychange", handleVisibilityChange);
    if (typeof removeInertiaBeforeListener === "function") {
        removeInertiaBeforeListener();
        removeInertiaBeforeListener = null;
    }
    if (pendingQueue.size > 0) {
        flushPending();
    }
});
</script>

<template>
    <div class="space-y-2.5">
        <!-- Toolbar ala Google Sheets -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 shadow-2xs"
        >
            <div class="flex flex-wrap items-center gap-1.5">
                <!-- Undo / Redo -->
                <div
                    v-if="canEdit"
                    class="flex items-center rounded-lg border border-slate-200 bg-slate-50 p-0.5"
                >
                    <button
                        type="button"
                        :disabled="undoStack.length === 0"
                        @click="performUndo"
                        title="Undo (Ctrl+Z)"
                        class="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-semibold text-slate-700 hover:bg-white disabled:opacity-35 disabled:hover:bg-transparent cursor-pointer"
                    >
                        <Undo2 class="h-3.5 w-3.5" />
                        <span class="hidden md:inline">Undo</span>
                    </button>
                    <div class="h-4 w-px bg-slate-200"></div>
                    <button
                        type="button"
                        :disabled="redoStack.length === 0"
                        @click="performRedo"
                        title="Redo (Ctrl+Y)"
                        class="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-semibold text-slate-700 hover:bg-white disabled:opacity-35 disabled:hover:bg-transparent cursor-pointer"
                    >
                        <Redo2 class="h-3.5 w-3.5" />
                        <span class="hidden md:inline">Redo</span>
                    </button>
                </div>

                <!-- Search -->
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari di sheet ini..."
                        class="h-8 w-44 sm:w-52 rounded-lg border border-slate-200 bg-slate-50 pl-8 pr-3 text-xs text-slate-800 focus:border-primary focus:bg-white focus:outline-none"
                    />
                </div>

                <!-- Status Autosave -->
                <div
                    class="flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium"
                    :class="{
                        'border-emerald-200 bg-emerald-50 text-emerald-700':
                            saveState === 'saved',
                        'border-amber-200 bg-amber-50 text-amber-700':
                            saveState === 'saving',
                        'border-rose-200 bg-rose-50 text-rose-700':
                            saveState === 'error',
                    }"
                >
                    <Loader2
                        v-if="saveState === 'saving'"
                        class="h-3.5 w-3.5 animate-spin"
                    />
                    <AlertCircle
                        v-else-if="saveState === 'error'"
                        class="h-3.5 w-3.5"
                    />
                    <CheckCircle2 v-else class="h-3.5 w-3.5" />
                    <span>{{ saveMessage }}</span>
                </div>

                <div v-if="totalValidationErrors > 0" class="relative">
                    <button
                        type="button"
                        @click="showErrorDrawer = !showErrorDrawer"
                        class="inline-flex items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                        title="Klik untuk melihat daftar sel tidak valid"
                    >
                        <AlertCircle class="h-3.5 w-3.5" />
                        <span>{{ totalValidationErrors }} sel tidak valid</span>
                    </button>

                    <!-- Popover Daftar Error Validasi -->
                    <div
                        v-if="showErrorDrawer"
                        class="absolute left-0 top-full z-40 mt-1.5 w-80 sm:w-96 rounded-xl border border-rose-200 bg-white p-2.5 shadow-xl"
                    >
                        <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5 px-1">
                            <span class="text-xs font-bold text-rose-700">
                                Daftar Sel Tidak Valid ({{ totalValidationErrors }})
                            </span>
                            <button
                                type="button"
                                @click="showErrorDrawer = false"
                                class="text-[11px] font-semibold text-slate-400 hover:text-slate-700 cursor-pointer"
                            >
                                Tutup
                            </button>
                        </div>
                        <div class="max-h-60 space-y-1 overflow-y-auto pr-1">
                            <button
                                v-for="(errItem, eIdx) in validationErrorsList"
                                :key="`${errItem.sheet}-${errItem.address}-${eIdx}`"
                                type="button"
                                @click="jumpToCellError(errItem)"
                                class="flex w-full items-start gap-2 rounded-lg border border-transparent px-2 py-1.5 text-left text-xs hover:border-rose-200 hover:bg-rose-50/70 cursor-pointer"
                            >
                                <div class="mt-0.5 flex shrink-0 items-center gap-1">
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">
                                        {{ errItem.sheet }}
                                    </span>
                                    <span
                                        class="rounded bg-rose-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-rose-700"
                                    >
                                        {{ errItem.address }}
                                    </span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-semibold text-slate-800">
                                        {{ errItem.rowName }} • {{ errItem.colLabel }}
                                    </div>
                                    <div class="text-[11px] text-rose-600">
                                        {{ errItem.message }}
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    @click="pollChanges(true)"
                    title="Sinkronkan perubahan terbaru"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50 cursor-pointer"
                >
                    <RefreshCw class="h-3.5 w-3.5" />
                    <span class="hidden sm:inline">Sync</span>
                </button>
            </div>

            <!-- Kolaborator Aktif + Aksi -->
            <div class="flex flex-wrap items-center gap-1.5">
                <!-- Collaborator Presence Dropdown (ala Google Sheets) -->
                <div
                    v-if="otherCollaborators.length > 0"
                    class="relative mr-1"
                >
                    <button
                        type="button"
                        @click="
                            showCollaboratorsDropdown =
                                !showCollaboratorsDropdown
                        "
                        class="inline-flex h-8 items-center gap-1.5 rounded-full border border-slate-200 bg-white pl-1.5 pr-2.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 cursor-pointer"
                        title="Lihat pengguna yang sedang aktif"
                    >
                        <span class="flex -space-x-1.5">
                            <span
                                v-for="u in otherCollaborators.slice(0, 3)"
                                :key="u.viewer_id"
                                class="inline-flex h-5 w-5 items-center justify-center rounded-full border-2 border-white text-[10px] font-bold text-white uppercase"
                                :style="{ backgroundColor: u.color }"
                            >
                                {{ (u.name || "?").slice(0, 1) }}
                            </span>
                        </span>
                        <span>{{ otherCollaborators.length }} aktif</span>
                        <span class="text-[10px] text-slate-400">▾</span>
                    </button>

                    <div
                        v-if="showCollaboratorsDropdown"
                        class="absolute right-0 top-full z-40 mt-1.5 w-72 rounded-xl border border-slate-200 bg-white p-2 shadow-xl"
                    >
                        <div
                            class="mb-1.5 flex items-center justify-between border-b border-slate-100 px-1.5 pb-1.5 text-[11px] font-bold text-slate-500"
                        >
                            <span>Sedang Membuka ({{ otherCollaborators.length + 1 }})</span>
                            <button
                                type="button"
                                @click="showCollaboratorsDropdown = false"
                                class="text-slate-400 hover:text-slate-700 cursor-pointer"
                            >
                                Tutup
                            </button>
                        </div>

                        <div class="max-h-60 space-y-1 overflow-y-auto">
                            <div
                                class="flex items-center justify-between rounded-lg bg-slate-50 px-2 py-1.5 text-xs"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <span
                                        class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"
                                    ></span>
                                    <span class="truncate font-semibold text-slate-800">
                                        {{ editorName || "Anda" }} (Anda)
                                    </span>
                                </div>
                                <span class="text-[10px] text-slate-500 shrink-0">
                                    {{ activeSheet }}
                                </span>
                            </div>

                            <button
                                v-for="u in otherCollaborators"
                                :key="'drop-' + u.viewer_id"
                                type="button"
                                @click="jumpToCollaborator(u)"
                                class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-slate-50 cursor-pointer"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <span
                                        class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold text-white uppercase"
                                        :style="{ backgroundColor: u.color }"
                                    >
                                        {{ (u.name || "?").slice(0, 1) }}
                                    </span>
                                    <span class="truncate font-semibold text-slate-800">
                                        {{ u.name }}
                                    </span>
                                </div>
                                <span
                                    v-if="u.sheet"
                                    class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600"
                                >
                                    {{ u.sheet }}{{ u.cell_label ? " • " + u.cell_label : "" }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
                <div
                    v-else
                    class="hidden xl:inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] text-slate-500 mr-1"
                >
                    <Users class="h-3 w-3" />
                    <span>1 aktif (Anda)</span>
                </div>

                <template v-if="selectedUids.size > 0">
                    <button
                        type="button"
                        @click="copyRows(getSelectedRowsInActiveSheet())"
                        title="Salin baris yang dicentang"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <Copy class="h-3.5 w-3.5" />
                        Salin ({{ selectedUids.size }})
                    </button>

                    <button
                        v-if="canDelete"
                        type="button"
                        @click="cutRows(getSelectedRowsInActiveSheet())"
                        title="Potong baris yang dicentang untuk dipindahkan ke sheet lain"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer"
                    >
                        <Scissors class="h-3.5 w-3.5" />
                        Potong ({{ selectedUids.size }})
                    </button>

                    <select
                        v-if="canAdd && canDelete && otherSheetNames.length > 0"
                        value=""
                        @change="
                            if ($event.target.value) {
                                moveRowsToSheet(getSelectedRowsInActiveSheet(), $event.target.value);
                                $event.target.value = '';
                            }
                        "
                        title="Pindahkan baris terpilih langsung ke sheet lain"
                        class="h-8 rounded-lg border border-blue-200 bg-blue-50 py-0 pl-2.5 pr-7 text-xs font-semibold text-blue-700 hover:bg-blue-100 focus:outline-none cursor-pointer"
                    >
                        <option value="">Pindah ke Sheet...</option>
                        <option
                            v-for="s in otherSheetNames"
                            :key="'move-sel-' + s"
                            :value="s"
                        >
                            &rarr; {{ s }}
                        </option>
                    </select>
                </template>

                <div
                    v-if="canAdd && rowClipboard.items.length > 0"
                    class="inline-flex items-center overflow-hidden rounded-lg border border-emerald-200 bg-emerald-50"
                >
                    <button
                        type="button"
                        @click="pasteRowClipboard(null)"
                        :title="`Tempel ${rowClipboard.items.length} baris ke ${activeSheet}`"
                        class="inline-flex h-8 items-center gap-1 px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                    >
                        <ClipboardPaste class="h-3.5 w-3.5" />
                        <span>
                            Tempel {{ rowClipboard.items.length }} Baris
                            {{ rowClipboard.mode === "cut" ? "(Pindah)" : "" }}
                        </span>
                    </button>
                    <button
                        type="button"
                        @click="clearRowClipboard"
                        title="Batalkan clipboard baris"
                        class="inline-flex h-8 items-center border-l border-emerald-200 px-1.5 text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <button
                    v-if="canDelete && selectedUids.size > 0"
                    type="button"
                    @click="deleteSelectedRows"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    Hapus ({{ selectedUids.size }})
                </button>

                <template v-if="canAdd">
                    <button
                        type="button"
                        @click="openCombinedPasteModal"
                        title="Paste data gabungan dari Excel (campuran berbagai kelas, guru, tendik, dll) untuk dikelompokkan otomatis"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                    >
                        <ClipboardPaste class="h-3.5 w-3.5" />
                        <span>Paste Gabungan</span>
                    </button>

                    <button
                        v-if="activeCell.rowIdx !== null"
                        type="button"
                        @click="insertRowAt(activeCell.rowIdx + 1, activeCell.colIdx || 0)"
                        title="Sisipkan baris tepat di bawah baris yang sedang dipilih"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 cursor-pointer"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Sisipkan di Baris {{ activeCell.rowIdx + 1 }}
                    </button>
                    <button
                        type="button"
                        @click="addRows(1, true, 0)"
                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-primary px-3 text-xs font-semibold text-white hover:bg-primary/90 cursor-pointer"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Baris
                    </button>
                    <button
                        type="button"
                        @click="addRows(10, false, 0)"
                        class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        +10
                    </button>
                </template>
            </div>
        </div>

        <!-- Status Target Sheet Aktif -->
        <div
            v-if="activeSheetStatus.target > 0"
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3.5 py-2 text-xs"
            :class="{
                'border-emerald-200 bg-emerald-50/70 text-emerald-800':
                    activeSheetStatus.state === 'match',
                'border-rose-200 bg-rose-50/80 text-rose-800':
                    activeSheetStatus.state === 'over',
                'border-amber-200 bg-amber-50/70 text-amber-800':
                    activeSheetStatus.state === 'under',
            }"
        >
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-bold">{{ activeSheet }}:</span>
                <span class="font-mono font-bold tabular-nums">
                    {{ activeSheetStatus.filled }} / {{ activeSheetStatus.target }}
                </span>
                <span v-if="activeSheetStatus.state === 'match'">
                    — Jumlah data sudah pas sesuai target KPM.
                </span>
                <span v-else-if="activeSheetStatus.state === 'under'">
                    — Kurang <strong>{{ activeSheetStatus.diff }}</strong> data lagi untuk mencapai target KPM.
                </span>
                <span v-else-if="activeSheetStatus.state === 'over'">
                    — Peringatan: Kelebihan <strong>{{ activeSheetStatus.diff }}</strong> data dari target KPM! Periksa jika ada baris ganda.
                </span>
            </div>

            <div class="h-2 w-32 overflow-hidden rounded-full bg-white/80 border border-black/10 shrink-0">
                <div
                    class="h-full transition-all"
                    :class="{
                        'bg-emerald-500': activeSheetStatus.state === 'match',
                        'bg-rose-500': activeSheetStatus.state === 'over',
                        'bg-amber-500': activeSheetStatus.state === 'under',
                    }"
                    :style="{
                        width:
                            Math.min(
                                100,
                                Math.round(
                                    (activeSheetStatus.filled /
                                        activeSheetStatus.target) *
                                        100
                                )
                            ) + '%',
                    }"
                ></div>
            </div>
        </div>

        <!-- Spreadsheet Frame -->
        <div
            class="rounded-xl border border-slate-300 bg-white shadow-2xs"
        >
            <!-- Formula / Name Box Bar (ala Google Sheets) -->
            <div
                class="flex items-center rounded-t-xl border-b border-slate-200 bg-[#f8f9fa] text-xs overflow-hidden"
            >
                <div
                    class="flex h-8 w-20 shrink-0 items-center justify-center border-r border-slate-200 bg-white font-mono text-xs font-bold text-slate-700"
                >
                    {{ activeCellAddress }}
                </div>
                <div
                    class="flex h-8 w-9 shrink-0 items-center justify-center border-r border-slate-200 font-serif italic text-slate-400 select-none"
                >
                    fx
                </div>
                <input
                    type="text"
                    :value="activeCellValue"
                    :readonly="!canEdit || activeCell.rowIdx === null"
                    placeholder="Klik sel di bawah untuk melihat atau mengedit isi sel..."
                    @input="handleFormulaInput($event.target.value)"
                    class="h-8 flex-1 border-0 bg-white px-3 text-xs text-slate-800 shadow-none outline-none focus:ring-0"
                />
                <div
                    v-if="activeCellError"
                    class="flex h-8 shrink-0 items-center gap-1.5 border-l border-rose-200 bg-rose-50 px-3 text-[11px] font-semibold text-rose-700 whitespace-nowrap"
                >
                    <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                    <span>{{ activeCellError }}</span>
                </div>
            </div>

            <!-- Grid Table -->
            <div class="h-[calc(100vh-245px)] min-h-[420px] overflow-auto bg-white">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="sticky top-0 z-20 select-none">
                        <!-- Row 1: Column Letters (A, B, C...) -->
                        <tr class="bg-[#f1f3f4] text-slate-500 border-b border-slate-300">
                            <th
                                v-if="canDelete"
                                class="w-9 border-r border-slate-300 bg-[#f1f3f4] px-1 py-1 text-center"
                            ></th>
                            <th
                                class="w-11 border-r border-slate-300 bg-[#f1f3f4] px-2 py-1 text-center text-[11px] font-medium"
                            ></th>
                            <th
                                v-for="(col, colIdx) in activeColumns"
                                :key="'letter-' + col.key"
                                class="border-r border-slate-300 px-2 py-1 text-center text-[11px] font-semibold last:border-r-0 transition-colors"
                                :class="
                                    activeCell.colIdx === colIdx
                                        ? 'bg-blue-100 text-blue-700'
                                        : 'bg-[#f1f3f4] text-slate-500'
                                "
                            >
                                {{ colIndexToLetter(colIdx) }}
                            </th>
                        </tr>
                        <!-- Row 2: Column Headers -->
                        <tr class="bg-[#f8f9fa] text-slate-700 border-b border-slate-300">
                            <th
                                v-if="canDelete"
                                class="w-9 border-r border-slate-300 px-2 py-2 text-center"
                            >
                                <input
                                    type="checkbox"
                                    :checked="
                                        filteredRows.some((x) => x.row.uid) &&
                                        filteredRows
                                            .filter((x) => x.row.uid)
                                            .every((x) => selectedUids.has(x.row.uid))
                                    "
                                    @change="toggleSelectAll"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary cursor-pointer"
                                />
                            </th>
                            <th
                                class="w-11 border-r border-slate-300 px-2 py-2 text-center font-semibold text-slate-600"
                            >
                                No
                            </th>
                            <th
                                v-for="(col, colIdx) in activeColumns"
                                :key="col.key"
                                class="border-r border-slate-300 px-2.5 py-2 font-semibold last:border-r-0 whitespace-nowrap"
                                :class="
                                    activeCell.colIdx === colIdx
                                        ? 'bg-blue-50/70 text-blue-800'
                                        : ''
                                "
                                :style="{ minWidth: col.width + 'px' }"
                            >
                                {{ col.label }}
                                <div
                                    v-if="col.type === 'status_penerima' && canEdit && !col.locked"
                                    class="mt-1 flex items-center justify-center gap-1 font-normal"
                                >
                                    <button
                                        type="button"
                                        @click.stop="bulkSetStatusPenerima('Aktif')"
                                        title="Set semua baris menjadi Aktif"
                                        class="rounded border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                                    >
                                        Aktif
                                    </button>
                                    <button
                                        type="button"
                                        @click.stop="bulkSetStatusPenerima('Nonaktif')"
                                        title="Set semua baris menjadi Nonaktif"
                                        class="rounded border border-rose-200 bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                                    >
                                        Nonaktif
                                    </button>
                                    <button
                                        type="button"
                                        @click.stop="bulkSetStatusPenerima('')"
                                        title="Kosongkan status semua baris"
                                        class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                                    >
                                        Kosong
                                    </button>
                                </div>
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="({ row, idx }, displayIdx) in filteredRows"
                            :key="row._localKey || row.uid || row.client_key || idx"
                            @contextmenu="openRowContextMenu($event, idx)"
                            class="border-b border-[#e2e8f0]"
                            :class="[
                                isRowInCutClipboard(row)
                                    ? 'opacity-50 bg-amber-50/50'
                                    : activeCell.rowIdx === idx
                                      ? 'bg-blue-50/20'
                                      : 'hover:bg-slate-50/70',
                            ]"
                        >
                            <td
                                v-if="canDelete"
                                class="border-r border-[#e2e8f0] bg-[#f8f9fa] px-2 py-0 text-center"
                            >
                                <input
                                    v-if="row.uid"
                                    type="checkbox"
                                    :checked="selectedUids.has(row.uid)"
                                    @change="toggleSelectRow(row.uid)"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary cursor-pointer"
                                />
                            </td>
                            <td
                                title="Klik kanan untuk sisipkan baris di atas / bawah"
                                class="border-r border-[#e2e8f0] px-2 py-1 text-center text-[11px] font-medium tabular-nums select-none transition-colors cursor-context-menu"
                                :class="
                                    activeCell.rowIdx === idx
                                        ? 'bg-blue-100 text-blue-700 font-bold'
                                        : 'bg-[#f8f9fa] text-slate-500'
                                "
                            >
                                {{ idx + 1 }}
                            </td>
                            <td
                                v-for="(col, colIdx) in activeColumns"
                                :key="col.key"
                                :title="getCellError(row, col)"
                                @mouseenter="hoveredCell = { rowIdx: idx, colIdx }"
                                @mouseleave="hoveredCell.rowIdx === idx && hoveredCell.colIdx === colIdx && (hoveredCell = { rowIdx: null, colIdx: null })"
                                class="relative border-r border-[#e2e8f0] p-0 last:border-r-0"
                                :class="[
                                    activeCell.rowIdx === idx &&
                                    activeCell.colIdx === colIdx
                                        ? getCellError(row, col)
                                            ? 'ring-2 ring-inset ring-rose-500 bg-rose-50/70 z-20'
                                            : 'ring-2 ring-inset ring-blue-600 bg-blue-50/30 z-10'
                                        : getCellError(row, col)
                                          ? hoveredCell.rowIdx === idx && hoveredCell.colIdx === colIdx
                                            ? 'bg-rose-50/90 ring-1 ring-inset ring-rose-400 z-20'
                                            : 'bg-rose-50/70 ring-1 ring-inset ring-rose-400'
                                          : '',
                                ]"
                                :style="
                                    getCollaboratorOnCell(row.uid, col.key)
                                        ? {
                                              boxShadow: `inset 0 0 0 2px ${getCollaboratorOnCell(row.uid, col.key).color}`,
                                          }
                                        : {}
                                "
                            >
                                <!-- Segitiga merah di pojok kanan atas sel jika tidak valid -->
                                <span
                                    v-if="getCellError(row, col)"
                                    class="pointer-events-none absolute top-0 right-0 z-10 h-0 w-0"
                                    style="border-style: solid; border-width: 0 7px 7px 0; border-color: transparent #ef4444 transparent transparent;"
                                ></span>

                                <!-- Callout masalah tepat di sel saat diklik/aktif atau di-hover -->
                                <div
                                    v-if="
                                        getCellError(row, col) &&
                                        ((activeCell.rowIdx === idx && activeCell.colIdx === colIdx) ||
                                            (hoveredCell.rowIdx === idx && hoveredCell.colIdx === colIdx)) &&
                                        !(col.type === 'alergi' && alergiPopover.open && activeCell.rowIdx === idx && activeCell.colIdx === colIdx)
                                    "
                                    class="pointer-events-none absolute z-40 min-w-[200px] max-w-[300px] rounded-lg border border-rose-700 bg-rose-600 px-2.5 py-1.5 text-[11px] font-semibold leading-snug text-white shadow-lg whitespace-normal"
                                    :class="[
                                        displayIdx >= filteredRows.length - 2 ? 'bottom-full mb-1' : 'top-full mt-1',
                                        colIdx >= activeColumns.length - 2 ? 'right-0' : 'left-0',
                                    ]"
                                >
                                    <div class="flex items-start gap-1.5">
                                        <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0 text-rose-100" />
                                        <span>{{ getCellError(row, col) }}</span>
                                    </div>
                                </div>
                                <!-- Badge nama kolaborator yang sedang di sel ini -->
                                <div
                                    v-if="getCollaboratorOnCell(row.uid, col.key)"
                                    class="pointer-events-none absolute -top-4 left-0 z-30 rounded-t px-1.5 py-0.5 text-[10px] font-bold text-white whitespace-nowrap shadow-xs"
                                    :style="{
                                        backgroundColor: getCollaboratorOnCell(
                                            row.uid,
                                            col.key
                                        ).color,
                                    }"
                                >
                                    {{
                                        getCollaboratorOnCell(row.uid, col.key)
                                            .name
                                    }}
                                </div>

                                <!-- Dropdown untuk Jenis Kelamin, Agama, Kelas, dan Status Penerima -->
                                <select
                                    v-if="
                                        col.type === 'gender' ||
                                        col.type === 'agama' ||
                                        col.type === 'kelas' ||
                                        col.type === 'status_penerima'
                                    "
                                    :value="
                                        col.locked && col.default
                                            ? col.default
                                            : row.data?.[col.key] || ''
                                    "
                                    :disabled="!canEdit || Boolean(col.locked)"
                                    :data-bnba-cell="`${displayIdx}-${colIdx}`"
                                    :data-row-uid="row.uid || ''"
                                    @focus="
                                        handleCellFocus(
                                            displayIdx,
                                            idx,
                                            colIdx,
                                            row,
                                            col
                                        )
                                    "
                                    @change="
                                        handleCellInput(
                                            row,
                                            idx,
                                            col,
                                            $event.target.value,
                                            $event.target
                                        )
                                    "
                                    @keydown="
                                        handleKeyDown($event, displayIdx, colIdx)
                                    "
                                    class="h-8 w-full border-0 bg-transparent px-2 text-xs text-slate-900 shadow-none outline-none focus:ring-0 focus:outline-none"
                                    :class="[
                                        col.center
                                            ? 'text-center font-semibold'
                                            : '',
                                        !canEdit || col.locked
                                            ? 'cursor-not-allowed text-slate-500'
                                            : 'cursor-pointer',
                                        col.type === 'status_penerima' && row.data?.[col.key] === 'Aktif'
                                            ? 'text-emerald-700 font-bold'
                                            : col.type === 'status_penerima' && (row.data?.[col.key] === 'Nonaktif' || col.locked)
                                              ? 'text-rose-700 font-bold'
                                              : '',
                                    ]"
                                >
                                    <option value="">—</option>
                                    <template v-if="col.type === 'gender'">
                                        <option value="L">L</option>
                                        <option value="P">P</option>
                                    </template>
                                    <template v-else>
                                        <option
                                            v-for="opt in col.options || []"
                                            :key="opt"
                                            :value="opt"
                                        >
                                            {{ opt }}
                                        </option>
                                    </template>
                                </select>

                                <!-- Input teks tervalidasi untuk kolom lainnya -->
                                <input
                                    v-else
                                    type="text"
                                    :value="row.data?.[col.key] || ''"
                                    :readonly="!canEdit"
                                    :placeholder="
                                        col.type === 'date'
                                            ? 'DD-MM-YYYY'
                                            : col.type === 'alergi'
                                              ? 'Ketik / pilih multi...'
                                              : ''
                                    "
                                    :maxlength="
                                        col.type === 'nik'
                                            ? 16
                                            : col.type === 'date'
                                              ? 10
                                              : undefined
                                    "
                                    :inputmode="
                                        col.type === 'nik' ||
                                        col.type === 'digits' ||
                                        col.type === 'date'
                                            ? 'numeric'
                                            : 'text'
                                    "
                                    :data-bnba-cell="`${displayIdx}-${colIdx}`"
                                    :data-row-uid="row.uid || ''"
                                    @focus="
                                        handleCellFocus(
                                            displayIdx,
                                            idx,
                                            colIdx,
                                            row,
                                            col
                                        )
                                    "
                                    @input="
                                        handleCellInput(
                                            row,
                                            idx,
                                            col,
                                            $event.target.value,
                                            $event.target
                                        )
                                    "
                                    @blur="handleCellBlur(row, idx, col)"
                                    @keydown="
                                        handleKeyDown($event, displayIdx, colIdx)
                                    "
                                    @paste="handlePaste($event, idx, colIdx)"
                                    class="h-8 w-full border-0 bg-transparent px-2 text-xs text-slate-900 shadow-none outline-none focus:ring-0 focus:outline-none"
                                    :class="[
                                        col.center
                                            ? 'text-center font-semibold'
                                            : '',
                                        col.mono ? 'font-mono tabular-nums' : '',
                                        !canEdit
                                            ? 'cursor-default text-slate-700'
                                            : '',
                                    ]"
                                />
                            </td>
                        </tr>

                        <tr v-if="filteredRows.length === 0">
                            <td
                                :colspan="
                                    activeColumns.length + (canDelete ? 2 : 1)
                                "
                                class="px-4 py-10 text-center text-xs text-slate-500"
                            >
                                Belum ada data pada sheet
                                <strong>{{ activeSheet }}</strong
                                >.
                                <span v-if="canEdit">
                                    Klik <strong>+ Baris</strong> atau langsung
                                    <strong>Ctrl+V</strong> setelah klik sel.
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Bottom Sheet Tabs (Excel Style, Sticky di Bawah Layar) -->
            <div
                class="sticky bottom-0 z-30 flex flex-wrap items-center justify-between gap-2 rounded-b-xl border-t border-slate-300 bg-[#f1f3f4] px-3 py-1.5 shadow-[0_-2px_8px_rgba(15,23,42,0.06)]"
            >
                <div
                    class="flex items-center gap-1 overflow-x-auto whitespace-nowrap"
                >
                    <button
                        v-for="name in sheetNames"
                        :key="name"
                        type="button"
                        @click="
                            activeSheet = name;
                            selectedUids = new Set();
                        "
                        class="inline-flex items-center gap-1.5 rounded-t-md px-3.5 py-1.5 text-xs font-semibold transition cursor-pointer"
                        :class="
                            activeSheet === name
                                ? 'bg-white text-primary border border-b-0 border-slate-300 shadow-2xs'
                                : 'text-slate-600 hover:bg-slate-200/70'
                        "
                    >
                        <span>{{ name }}</span>
                        <span
                            class="rounded-full px-1.5 py-0.5 font-mono text-[10px] font-bold tabular-nums"
                            :class="{
                                'bg-emerald-100 text-emerald-700':
                                    getSheetStatus(name).state === 'match',
                                'bg-rose-100 text-rose-700':
                                    getSheetStatus(name).state === 'over',
                                'bg-amber-100 text-amber-700':
                                    getSheetStatus(name).state === 'under',
                                'bg-slate-200/80 text-slate-600':
                                    getSheetStatus(name).state === 'none',
                            }"
                        >
                            {{
                                getSheetTarget(name) > 0
                                    ? `${getSheetFilledCount(name)}/${getSheetTarget(name)}`
                                    : getSheetFilledCount(name)
                            }}
                        </span>
                    </button>
                </div>

                <span class="text-[11px] text-slate-500">
                    Tip: Klik kanan baris untuk sisipkan di atas/bawah •
                    <code>Ctrl+V</code> paste Excel • <code>Ctrl+Z</code> Undo •
                    <code>Ctrl+Y</code> Redo
                </span>
            </div>
        </div>

        <!-- Context Menu Klik Kanan Baris -->
        <div
            v-if="rowContextMenu.open"
            class="fixed z-50 w-60 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg text-xs space-y-0.5"
            :style="{
                left: rowContextMenu.x + 'px',
                top: rowContextMenu.y + 'px',
            }"
            @click.stop
        >
            <div class="px-2.5 py-1 text-[11px] font-bold text-slate-400">
                {{
                    getContextTargetRows().length > 1
                        ? `${getContextTargetRows().length} Baris Terpilih`
                        : `Baris #${rowContextMenu.rowIdx + 1}`
                }}
            </div>

            <button
                type="button"
                @click="copyRows(getContextTargetRows())"
                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
            >
                <Copy class="h-3.5 w-3.5 text-slate-500" />
                Salin {{ getContextTargetRows().length > 1 ? `${getContextTargetRows().length} baris` : "baris" }}
            </button>

            <button
                v-if="canDelete"
                type="button"
                @click="cutRows(getContextTargetRows())"
                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left font-medium text-amber-800 hover:bg-amber-50 cursor-pointer"
            >
                <Scissors class="h-3.5 w-3.5 text-amber-600" />
                Potong {{ getContextTargetRows().length > 1 ? `${getContextTargetRows().length} baris` : "baris" }}
            </button>

            <button
                v-if="canAdd && rowClipboard.items.length > 0"
                type="button"
                @click="pasteRowClipboard(rowContextMenu.rowIdx)"
                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left font-medium text-emerald-700 hover:bg-emerald-50 cursor-pointer"
            >
                <ClipboardPaste class="h-3.5 w-3.5 text-emerald-600" />
                Tempel {{ rowClipboard.items.length }} baris di bawah
            </button>

            <div
                v-if="canAdd && canDelete && otherSheetNames.length > 0"
                class="border-t border-slate-100 pt-1 mt-1"
            >
                <div class="flex items-center gap-1.5 px-2.5 py-1 text-[10.5px] font-bold text-slate-500">
                    <ArrowRightLeft class="h-3 w-3 text-blue-600" />
                    <span>Pindah ke Sheet</span>
                </div>
                <select
                    value=""
                    @change="
                        if ($event.target.value) {
                            moveRowsToSheet(getContextTargetRows(), $event.target.value);
                            $event.target.value = '';
                        }
                    "
                    class="w-full h-8 rounded-lg border border-slate-200 bg-slate-50 px-2 text-xs font-semibold text-slate-700 focus:border-primary focus:bg-white focus:outline-none cursor-pointer"
                >
                    <option value="">— Pilih sheet tujuan —</option>
                    <option
                        v-for="s in otherSheetNames"
                        :key="'ctx-move-' + s"
                        :value="s"
                    >
                        {{ s }}
                    </option>
                </select>
            </div>

            <template v-if="canAdd">
                <div class="border-t border-slate-100 pt-1 mt-1 space-y-0.5">
                    <button
                        type="button"
                        @click="insertRowAt(rowContextMenu.rowIdx, 0)"
                        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700 cursor-pointer"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Sisipkan 1 baris di atas
                    </button>
                    <button
                        type="button"
                        @click="insertRowAt(rowContextMenu.rowIdx + 1, 0)"
                        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700 cursor-pointer"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Sisipkan 1 baris di bawah
                    </button>
                </div>
            </template>
        </div>

        <!-- Popover Autocomplete Multi-Alergi -->
        <Teleport to="body">
            <div
                v-if="alergiPopover.open && canEdit"
                @mousedown.prevent
                :style="{
                    position: 'fixed',
                    top: `${alergiPopover.top}px`,
                    left: `${alergiPopover.left}px`,
                    width: `${alergiPopover.width}px`,
                    zIndex: 9999,
                }"
                class="rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden"
            >
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 bg-slate-50 px-2.5 py-1.5">
                    <span class="text-[10px] font-bold uppercase tracking-wide text-slate-600">
                        Pilih Multi Alergi
                    </span>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            @click="setAlergiNone"
                            class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Tidak Ada (-)
                        </button>
                        <button
                            type="button"
                            @click="alergiPopover.open = false"
                            class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-slate-500 hover:bg-slate-200 cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>

                <!-- Tawaran Koreksi Pintar ("Apakah yang dimaksud?") & Pisah Koma -->
                <div
                    v-if="alergiCommaProposal || alergiSmartMatchesList.length > 0"
                    class="border-b border-amber-200 bg-amber-50/90 px-2.5 py-2 space-y-2 max-h-40 overflow-y-auto"
                >
                    <div v-if="alergiCommaProposal" class="space-y-1">
                        <div class="text-[10px] font-bold text-amber-900">
                            Apakah yang dimaksud dipisah dengan koma?
                        </div>
                        <button
                            type="button"
                            @click="applyAlergiCommaProposal"
                            class="inline-flex items-center gap-1 rounded-md border border-amber-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer shadow-2xs"
                        >
                            <span>{{ alergiCommaProposal }}</span>
                            <span class="rounded bg-amber-100 px-1 text-[9px] font-bold text-amber-700">
                                Pisah Koma
                            </span>
                        </button>
                    </div>

                    <div
                        v-for="grp in alergiSmartMatchesList"
                        :key="'smart-grp-' + grp.token"
                        class="space-y-1"
                    >
                        <div class="text-[10px] font-bold text-amber-900">
                            Apakah yang dimaksud untuk "<span class="underline">{{ grp.token }}</span>"?
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <button
                                v-for="m in grp.matches"
                                :key="'smart-' + grp.token + '-' + m.option"
                                type="button"
                                @click="applyAlergiSuggestion(grp.token, m.option)"
                                class="inline-flex items-center gap-1 rounded-md border border-amber-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer shadow-2xs"
                            >
                                <span>{{ m.option }}</span>
                                <span class="rounded bg-amber-100 px-1 text-[9px] font-bold text-amber-700">
                                    {{ m.reason }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="max-h-48 overflow-y-auto p-1 space-y-0.5">
                    <button
                        v-for="opt in filteredAlergiOptions"
                        :key="'alergi-opt-' + opt"
                        type="button"
                        @click="toggleAlergiOption(opt)"
                        class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs transition cursor-pointer"
                        :class="
                            isAlergiOptionChecked(opt)
                                ? 'bg-primary/10 font-semibold text-primary'
                                : 'text-slate-700 hover:bg-slate-50'
                        "
                    >
                        <input
                            type="checkbox"
                            :checked="isAlergiOptionChecked(opt)"
                            tabindex="-1"
                            class="pointer-events-none h-3.5 w-3.5 rounded border-slate-300 text-primary"
                        />
                        <span class="truncate">{{ opt }}</span>
                    </button>
                    <div
                        v-if="filteredAlergiOptions.length === 0"
                        class="px-2.5 py-2 text-[11px] text-slate-500"
                    >
                        Tidak ada di daftar saran — Anda tetap dapat mengetik alergi kustom dan memisahkannya dengan koma (,).
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Paste Gabungan Multi-Sheet -->
        <Teleport to="body">
            <div
                v-if="showCombinedPasteModal"
                @click="combinedAlergiPopover.open = false"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-1.5 sm:p-2.5 backdrop-blur-xs"
            >
                <div class="w-full max-w-[99vw] rounded-xl border border-slate-200 bg-white shadow-2xl overflow-hidden flex flex-col h-[96vh] max-h-[96vh]">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                                <ClipboardPaste class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-slate-900">
                                    Paste Data Gabungan (Auto-Kelompokkan ke Semua Sheet)
                                </h3>
                                <p class="text-xs text-slate-500">
                                    Tempel data Excel campuran (berbagai kelas, Guru, Tendik, atau Posyandu) — sistem otomatis mengenali kolom dan mengelompokkan ke sheet masing-masing.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="requestCloseCombinedPasteModal"
                            :disabled="combinedPasteApplying"
                            class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div
                        class="flex-1 overflow-y-auto p-5 space-y-4"
                        :class="{ 'pointer-events-none select-none opacity-80': combinedPasteApplying }"
                    >
                        <div>
                            <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <label class="text-xs font-bold text-slate-700">
                                    Tempel (Ctrl+V) Data dari Excel di Sini
                                </label>
                                <div class="flex items-center gap-3 text-xs">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                        <input
                                            v-model="combinedPasteMode"
                                            type="radio"
                                            value="append"
                                            class="text-primary"
                                        />
                                        <span>Tambahkan ke baris yang ada</span>
                                    </label>
                                    <label
                                        v-if="canDelete"
                                        class="inline-flex items-center gap-1.5 cursor-pointer text-rose-700"
                                    >
                                        <input
                                            v-model="combinedPasteMode"
                                            type="radio"
                                            value="replace"
                                            class="text-rose-600"
                                        />
                                        <span>Ganti isi sheet yang cocok</span>
                                    </label>
                                </div>
                            </div>
                            <textarea
                                v-model="combinedPasteText"
                                @input="combinedRowOverrides = {}; combinedCellOverrides = {}; combinedAcceptedCustomAlergi = {}; combinedPreviewOnlyInvalid = false; combinedPreviewSheetFilter = 'all'; editingCombinedCell = null; combinedAlergiPopover.open = false"
                                rows="4"
                                autofocus
                                wrap="off"
                                placeholder="Salin baris dari Excel (boleh sertakan baris header No, NIK, NISN/NIP, Nama, Kelas/Jabatan, Tanggal Lahir, Jenis Kelamin, Agama, Alergi, Nama Orang Tua/Wali) lalu Ctrl+V di sini..."
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-800 whitespace-pre overflow-x-auto focus:border-primary focus:bg-white focus:outline-none"
                            ></textarea>
                        </div>

                        <!-- Ringkasan & Pratinjau Klasifikasi -->
                        <div v-if="combinedPastePreview.items.length > 0" class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-800">
                                        Pratinjau Pengelompokan ({{ combinedPastePreview.items.length }} baris terdeteksi)
                                    </span>
                                    <span
                                        v-if="combinedPastePreview.invalidCellCount > 0"
                                        class="inline-flex items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-[11px] font-bold text-rose-700"
                                    >
                                        <AlertCircle class="h-3.5 w-3.5" />
                                        {{ combinedPastePreview.invalidCellCount }} sel tidak valid pada {{ combinedPastePreview.invalidRowCount }} baris
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5" />
                                        Semua data valid
                                    </span>
                                    <span
                                        v-if="combinedPastePreview.fixedRowCount > 0"
                                        class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5" />
                                        {{ combinedPastePreview.fixedRowCount }} baris sudah diperbaiki
                                    </span>
                                    <span
                                        v-if="combinedPastePreview.lowConfidenceCount > 0"
                                        class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800"
                                    >
                                        {{ combinedPastePreview.lowConfidenceCount }} baris perlu dicek sheet tujuannya
                                    </span>
                                </div>

                                <label
                                    v-if="combinedPastePreview.hadErrorRowCount > 0"
                                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-700 cursor-pointer"
                                >
                                    <input
                                        v-model="combinedPreviewOnlyInvalid"
                                        type="checkbox"
                                        class="h-3.5 w-3.5 rounded border-rose-300 text-rose-600"
                                    />
                                    Hanya tampilkan baris bermasalah ({{ combinedPastePreview.hadErrorRowCount }})
                                </label>
                            </div>

                            <!-- Ringkasan Target & Filter per Sub-Kategori KPM -->
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="combinedPreviewSheetFilter = 'all'"
                                    class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold tabular-nums cursor-pointer transition-colors"
                                    :class="
                                        combinedPreviewSheetFilter === 'all'
                                            ? 'border-slate-900 bg-slate-900 text-white shadow-xs'
                                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                    "
                                >
                                    <span>Semua Sheet</span>
                                    <strong>({{ combinedPastePreview.items.length }})</strong>
                                </button>
                                <button
                                    v-for="st in combinedPastePreview.sheetTargetSummaries"
                                    :key="'sum-' + st.sheet"
                                    type="button"
                                    @click="combinedPreviewSheetFilter = combinedPreviewSheetFilter === st.sheet ? 'all' : st.sheet"
                                    :title="`Klik untuk melihat hanya baris ${st.sheet}`"
                                    class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold tabular-nums cursor-pointer transition-all"
                                    :class="[
                                        st.status === 'pass'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
                                            : st.status === 'kurang'
                                              ? 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100'
                                              : 'border-rose-200 bg-rose-50 text-rose-800 hover:bg-rose-100',
                                        combinedPreviewSheetFilter === st.sheet
                                            ? 'ring-2 ring-slate-900 ring-offset-1 shadow-xs'
                                            : combinedPreviewSheetFilter !== 'all'
                                              ? 'opacity-65 hover:opacity-100'
                                              : '',
                                    ]"
                                >
                                    <span>{{ st.sheet }}:</span>
                                    <strong>+{{ st.pasted }}</strong>
                                    <span class="text-[11px] opacity-90">
                                        ({{ st.projected }}/{{ st.target }} •
                                        {{
                                            st.status === "pass"
                                                ? "Pas"
                                                : st.status === "kurang"
                                                  ? `Kurang ${Math.abs(st.diff)}`
                                                  : `Lebih ${st.diff}`
                                        }})
                                    </span>
                                </button>
                            </div>

                            <div
                                @scroll.passive="combinedAlergiPopover.open = false"
                                class="max-h-[54vh] overflow-auto rounded-xl border border-slate-200"
                            >
                                <table class="w-full text-left text-xs whitespace-nowrap">
                                    <thead class="sticky top-0 z-10 bg-slate-100 text-[11px] font-bold text-slate-700 border-b border-slate-200">
                                        <tr>
                                            <th class="px-3 py-2">#</th>
                                            <th class="px-3 py-2">Masuk ke Sheet</th>
                                            <th
                                                v-for="pCol in combinedPreviewColumns"
                                                :key="'phead-' + pCol.key"
                                                class="px-3 py-2"
                                                :class="pCol.key === 'status_penerima' ? 'text-center' : ''"
                                            >
                                                {{ pCol.label }}
                                                <div
                                                    v-if="pCol.key === 'status_penerima' && !combinedPasteApplying"
                                                    class="mt-1 flex items-center justify-center gap-1 font-normal"
                                                >
                                                    <button
                                                        type="button"
                                                        @click.stop="bulkSetCombinedStatusPenerima('Aktif')"
                                                        title="Set semua baris pratinjau menjadi Aktif"
                                                        class="rounded border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                                                    >
                                                        Aktif
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click.stop="bulkSetCombinedStatusPenerima('Nonaktif')"
                                                        title="Set semua baris pratinjau menjadi Nonaktif"
                                                        class="rounded border border-rose-200 bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                                                    >
                                                        Nonaktif
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click.stop="bulkSetCombinedStatusPenerima('')"
                                                        title="Kosongkan status semua baris pratinjau"
                                                        class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                                                    >
                                                        Kosong
                                                    </button>
                                                </div>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr
                                            v-for="item in combinedFilteredPreviewItems"
                                            :key="'prev-' + item.idx"
                                            :class="
                                                item.hasError
                                                    ? 'bg-rose-50/40'
                                                    : item.isFixed
                                                      ? 'bg-emerald-50/40'
                                                      : item.confidence === 'low'
                                                        ? 'bg-amber-50/70'
                                                        : 'hover:bg-slate-50/70'
                                            "
                                        >
                                            <td class="px-3 py-1.5 font-mono text-slate-500">
                                                <div>{{ item.idx + 1 }}</div>
                                                <div
                                                    v-if="item.hasError"
                                                    class="mt-1 inline-flex rounded-full border border-rose-200 bg-rose-100 px-1.5 py-0.5 font-sans text-[10px] font-bold text-rose-700"
                                                >
                                                    Belum diperbaiki
                                                </div>
                                                <div
                                                    v-else-if="item.isFixed"
                                                    class="mt-1 inline-flex rounded-full border border-emerald-200 bg-emerald-100 px-1.5 py-0.5 font-sans text-[10px] font-bold text-emerald-700"
                                                >
                                                    Sudah diperbaiki
                                                </div>
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <select
                                                    :value="item.targetSheet"
                                                    :disabled="combinedPasteApplying"
                                                    @change="onCombinedSheetChange(item.idx, $event.target.value)"
                                                    class="h-8 min-w-[190px] rounded-lg border border-slate-200 bg-white py-0 pl-2.5 pr-8 text-xs font-semibold leading-normal text-slate-800 focus:border-primary focus:outline-none disabled:bg-slate-50 disabled:text-slate-500"
                                                >
                                                    <option
                                                        v-for="s in sheetNames"
                                                        :key="'opt-' + item.idx + '-' + s"
                                                        :value="s"
                                                    >
                                                        {{ s }}
                                                    </option>
                                                </select>
                                            </td>
                                            <td
                                                v-for="pCol in combinedPreviewColumns"
                                                :key="'pcell-' + item.idx + '-' + pCol.key"
                                                :title="(getCombinedRowActualCol(item, pCol.key) && (item.cellErrors?.[getCombinedRowActualCol(item, pCol.key).key] || item.cellNotices?.[getCombinedRowActualCol(item, pCol.key).key])) || ''"
                                                @click="handleCombinedPreviewCellClick(item, pCol.key, $event)"
                                                class="px-2.5 py-1.5 align-top text-slate-700"
                                                :class="[
                                                    getCombinedRowActualCol(item, pCol.key) && item.cellErrors?.[getCombinedRowActualCol(item, pCol.key).key]
                                                        ? 'bg-rose-100/80 text-rose-900 ring-1 ring-inset ring-rose-300'
                                                        : getCombinedRowActualCol(item, pCol.key) && item.cellNotices?.[getCombinedRowActualCol(item, pCol.key).key]
                                                          ? 'bg-amber-50/70 text-amber-900'
                                                          : pCol.key === 'nama'
                                                            ? 'font-semibold text-slate-900'
                                                            : '',
                                                    ['nik', 'nisn', 'nip', 'nik_anak', 'nik_ibu', 'tanggal_lahir', 'hpht', 'tanggal_lahir_anak'].includes(pCol.key)
                                                        ? 'font-mono tabular-nums'
                                                        : '',
                                                    getCombinedRowActualCol(item, pCol.key) ? 'cursor-pointer' : '',
                                                ]"
                                            >
                                                <template
                                                    v-for="actualCol in [getCombinedRowActualCol(item, pCol.key)]"
                                                    :key="'ac-' + item.idx + '-' + pCol.key"
                                                >
                                                    <template v-if="!actualCol">
                                                        <span class="text-slate-400">—</span>
                                                    </template>
                                                    <template
                                                        v-else-if="
                                                            item.cellErrors?.[actualCol.key] ||
                                                            item.cellNotices?.[actualCol.key] ||
                                                            editingCombinedCell === `${item.idx}-${pCol.key}`
                                                        "
                                                    >
                                                        <!-- Select untuk Jenis Kelamin, Agama, Kelas, Status Penerima -->
                                                        <select
                                                            v-if="actualCol.type === 'gender' || actualCol.type === 'agama' || actualCol.type === 'status_penerima' || (actualCol.type === 'kelas' && (actualCol.options || []).length > 0)"
                                                            :value="actualCol.locked && actualCol.default ? actualCol.default : (item.data?.[actualCol.key] || '')"
                                                            :disabled="Boolean(actualCol.locked)"
                                                            @change="updateCombinedCell(item.idx, actualCol.key, $event.target.value, actualCol)"
                                                            @click.stop
                                                            class="h-8 min-w-[130px] rounded-md border bg-white py-0 pl-2.5 pr-7 text-xs leading-normal text-slate-800 focus:outline-none"
                                                            :class="
                                                                item.cellErrors?.[actualCol.key]
                                                                    ? 'border-rose-400 focus:border-rose-600'
                                                                    : 'border-slate-300 focus:border-primary'
                                                            "
                                                        >
                                                            <option
                                                                v-if="
                                                                    item.data?.[actualCol.key] &&
                                                                    !(actualCol.type === 'gender'
                                                                        ? ['L', 'P']
                                                                        : actualCol.options || []
                                                                    ).includes(item.data?.[actualCol.key])
                                                                "
                                                                :value="item.data?.[actualCol.key]"
                                                            >
                                                                {{ item.data?.[actualCol.key] }} (Tidak valid)
                                                            </option>
                                                            <option value="">— Pilih —</option>
                                                            <option
                                                                v-for="opt in actualCol.type === 'gender' ? ['L', 'P'] : actualCol.options || []"
                                                                :key="'pcopt-' + item.idx + '-' + actualCol.key + '-' + opt"
                                                                :value="opt"
                                                            >
                                                                {{ opt }}
                                                            </option>
                                                        </select>

                                                        <!-- Editor khusus Alergi + tombol Ganti & Set - -->
                                                        <div v-else-if="actualCol.type === 'alergi'" class="space-y-1 min-w-[230px]">
                                                            <div class="flex items-center gap-1">
                                                                <input
                                                                    type="text"
                                                                    :value="item.data?.[actualCol.key] || ''"
                                                                    @input="updateCombinedCell(item.idx, actualCol.key, $event.target.value, actualCol, item.data?.[actualCol.key] || '')"
                                                                    @focus="combinedAlergiPopover.open && combinedAlergiPopover.rIdx !== item.idx && openCombinedAlergiPopover(item, actualCol, $event)"
                                                                    @click.stop="combinedAlergiPopover.open && combinedAlergiPopover.rIdx !== item.idx && openCombinedAlergiPopover(item, actualCol, $event)"
                                                                    placeholder="Ketik alergi (pisah koma) atau -"
                                                                    class="h-7 w-full min-w-[140px] rounded-md border bg-white px-2 text-xs text-slate-800 focus:outline-none"
                                                                    :class="
                                                                        item.cellErrors?.[actualCol.key]
                                                                            ? 'border-rose-400 focus:border-rose-600'
                                                                            : 'border-slate-300 focus:border-primary'
                                                                    "
                                                                />
                                                                <button
                                                                    type="button"
                                                                    @click.stop="openCombinedAlergiPopover(item, actualCol, $event)"
                                                                    title="Ganti atau ketik alergi standar/kustom"
                                                                    class="h-7 shrink-0 rounded-md border px-2 text-[11px] font-semibold cursor-pointer"
                                                                    :class="
                                                                        item.cellErrors?.[actualCol.key]
                                                                            ? 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100'
                                                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                                                    "
                                                                >
                                                                    Ganti
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    @click.stop="updateCombinedCell(item.idx, actualCol.key, '-')"
                                                                    title="Set Tidak Ada (-)"
                                                                    class="h-7 shrink-0 rounded-md border border-slate-300 bg-white px-2 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                                                >
                                                                    -
                                                                </button>
                                                            </div>
                                                            <div
                                                                v-if="item.cellErrors?.[actualCol.key]"
                                                                class="text-[10px] font-medium text-rose-700 whitespace-normal leading-snug"
                                                            >
                                                                {{ item.cellErrors[actualCol.key] }}
                                                            </div>
                                                            <div
                                                                v-else-if="item.cellNotices?.[actualCol.key]"
                                                                class="text-[10px] font-medium text-amber-700 whitespace-normal leading-snug"
                                                            >
                                                                {{ item.cellNotices[actualCol.key] }}
                                                            </div>
                                                        </div>

                                                        <!-- Input teks/angka/tanggal standar -->
                                                        <div v-else class="space-y-0.5">
                                                            <input
                                                                type="text"
                                                                :value="item.data?.[actualCol.key] || ''"
                                                                @input="updateCombinedCell(item.idx, actualCol.key, $event.target.value, actualCol, item.data?.[actualCol.key] || '')"
                                                                @click.stop
                                                                class="h-7 min-w-[130px] rounded-md border bg-white px-2 text-xs text-slate-800 focus:outline-none"
                                                                :class="
                                                                    item.cellErrors?.[actualCol.key]
                                                                        ? 'border-rose-400 focus:border-rose-600'
                                                                        : 'border-slate-300 focus:border-primary'
                                                                "
                                                            />
                                                            <div
                                                                v-if="item.cellErrors?.[actualCol.key]"
                                                                class="text-[10px] font-medium text-rose-700"
                                                            >
                                                                {{ item.cellErrors[actualCol.key] }}
                                                            </div>
                                                        </div>
                                                    </template>
                                                    <template v-else>
                                                        <div class="py-0.5">
                                                            {{ getCombinedPreviewCellValue(item, pCol.key) || "—" }}
                                                        </div>
                                                    </template>
                                                </template>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-200 bg-slate-50 px-5 py-3 space-y-2.5">
                        <div
                            v-if="combinedPasteApplying && combinedPasteProgress.total > 0"
                            class="space-y-1"
                        >
                            <div class="flex items-center justify-between text-[11px] font-semibold text-slate-700">
                                <span>{{ combinedPasteProgress.label }}</span>
                                <span class="tabular-nums">
                                    {{ combinedPasteProgress.current }} / {{ combinedPasteProgress.total }} batch
                                    ({{ Math.round((combinedPasteProgress.current / combinedPasteProgress.total) * 100) }}%)
                                </span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200">
                                <div
                                    class="h-full rounded-full bg-primary transition-all duration-300"
                                    :style="{
                                        width: `${Math.round((combinedPasteProgress.current / combinedPasteProgress.total) * 100)}%`,
                                    }"
                                ></div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0 flex-1">
                            <p
                                v-if="combinedPasteError"
                                class="text-xs font-semibold text-rose-600"
                            >
                                {{ combinedPasteError }}
                            </p>
                            <p
                                v-else-if="combinedPastePreview.invalidCellCount > 0"
                                class="text-xs font-medium text-amber-700"
                            >
                                Terdapat {{ combinedPastePreview.invalidRowCount }} baris perlu diperbaiki — Anda tetap dapat memasukkannya ke sheet sekarang dan memperbaikinya nanti di tabel.
                            </p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="requestCloseCombinedPasteModal"
                                class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="
                                    combinedPastePreview.items.length === 0 ||
                                    combinedPasteApplying
                                "
                                @click="applyCombinedPaste"
                                class="h-9 rounded-xl bg-primary px-4 text-xs font-semibold text-white shadow-2xs hover:bg-primary/90 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                {{
                                    combinedPasteApplying
                                        ? "Mengelompokkan & Menyimpan..."
                                        : `Masukkan ${combinedPastePreview.items.length} Baris ke Sheet`
                                }}
                            </button>
                        </div>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Popover Multi-Alergi di dalam Modal Paste Gabungan -->
        <Teleport to="body">
            <div
                v-if="showCombinedPasteModal && combinedAlergiPopover.open && combinedAlergiPopover.col"
                class="fixed z-[70] flex max-h-[min(360px,calc(100vh-24px))] flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl"
                :style="{
                    ...(combinedAlergiPopover.top !== null ? { top: `${combinedAlergiPopover.top}px` } : {}),
                    ...(combinedAlergiPopover.bottom !== null ? { bottom: `${combinedAlergiPopover.bottom}px` } : {}),
                    left: `${combinedAlergiPopover.left}px`,
                    width: `${combinedAlergiPopover.width}px`,
                }"
                @mousedown.stop
                @click.stop
            >
                <div class="flex shrink-0 items-center justify-between border-b border-slate-100 px-3 py-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        Pilih Multi Alergi
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="setCombinedAlergiNone"
                            class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            Tidak Ada (-)
                        </button>
                        <button
                            type="button"
                            @click="combinedAlergiPopover.open = false"
                            class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>

                <!-- Input Ketik Alergi Sendiri (jika tidak ada di daftar, pisah koma otomatis) -->
                <div class="shrink-0 border-b border-slate-100 bg-slate-50/70 px-3 py-2 space-y-1.5">
                    <div class="flex items-center gap-1">
                        <input
                            v-model="combinedAlergiCustomInput"
                            type="text"
                            @keydown.enter.prevent="addCombinedCustomAlergi"
                            placeholder="Ketik alergi sendiri (pisah koma jika > 1)..."
                            class="h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-xs text-slate-800 focus:border-primary focus:outline-none"
                        />
                        <button
                            type="button"
                            @click="addCombinedCustomAlergi"
                            :disabled="!combinedAlergiCustomInput.trim()"
                            class="h-7 shrink-0 rounded-md bg-primary px-2.5 text-[11px] font-semibold text-white hover:bg-primary/90 disabled:opacity-40 cursor-pointer"
                        >
                            Tambah
                        </button>
                    </div>
                    <button
                        v-if="combinedAlergiCurrentValue && combinedAlergiCurrentValue !== '-' && combinedAlergiSmartMatchesList.length > 0"
                        type="button"
                        @click="acceptCombinedCustomAlergi(combinedAlergiPopover.rIdx, combinedAlergiPopover.colKey, combinedAlergiCurrentValue)"
                        class="w-full rounded-md border border-slate-200 bg-white px-2 py-1 text-left text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        Gunakan teks sendiri: <span class="text-slate-900">"{{ combinedAlergiCurrentValue }}"</span>
                    </button>
                </div>

                <div
                    v-if="combinedAlergiCommaProposal || combinedAlergiSmartMatchesList.length > 0"
                    class="shrink-0 border-b border-amber-100 bg-amber-50/90 px-3 py-2 space-y-2 max-h-36 overflow-y-auto"
                >
                    <div v-if="combinedAlergiCommaProposal">
                        <p class="mb-1 text-[11px] font-semibold text-amber-900">
                            Apakah yang dimaksud dipisah dengan koma?
                        </p>
                        <button
                            type="button"
                            @click="updateCombinedCell(combinedAlergiPopover.rIdx, combinedAlergiPopover.colKey, combinedAlergiCommaProposal)"
                            class="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer"
                        >
                            <span>{{ combinedAlergiCommaProposal }}</span>
                            <span class="rounded bg-amber-100 px-1 py-0.2 text-[9px] text-amber-700">
                                Pisah Koma
                            </span>
                        </button>
                    </div>
                    <div
                        v-for="grp in combinedAlergiSmartMatchesList"
                        :key="'cm-grp-' + grp.token"
                    >
                        <p class="mb-1 text-[11px] font-semibold text-amber-900">
                            Apakah yang dimaksud untuk
                            <span class="underline">"{{ grp.token }}"</span>?
                        </p>
                        <div class="flex flex-wrap gap-1">
                            <button
                                v-for="m in grp.matches"
                                :key="'cm-smart-' + grp.token + '-' + m.option"
                                type="button"
                                @click="
                                    applyCombinedAlergiSuggestion(
                                        combinedPastePreview.items.find((it) => it.idx === combinedAlergiPopover.rIdx),
                                        combinedAlergiPopover.col,
                                        grp.token,
                                        m.option
                                    )
                                "
                                class="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer"
                            >
                                <span>{{ m.option }}</span>
                                <span class="rounded bg-amber-100 px-1 py-0.2 text-[9px] text-amber-700">
                                    {{ m.reason }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-1.5 space-y-0.5">
                    <button
                        v-for="opt in combinedAlergiPopover.col.options || []"
                        :key="'cm-alg-' + opt"
                        type="button"
                        @click="toggleCombinedAlergiOption(opt)"
                        class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs transition-colors cursor-pointer"
                        :class="
                            combinedAlergiSelectedTokens.includes(opt.toLowerCase())
                                ? 'bg-primary/10 font-semibold text-primary'
                                : 'text-slate-700 hover:bg-slate-50'
                        "
                    >
                        <input
                            type="checkbox"
                            :checked="combinedAlergiSelectedTokens.includes(opt.toLowerCase())"
                            tabindex="-1"
                            class="pointer-events-none h-3.5 w-3.5 rounded border-slate-300 text-primary"
                        />
                        <span class="truncate">{{ opt }}</span>
                    </button>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Tutup / Tinggalkan Modal Paste Gabungan -->
        <Teleport to="body">
            <div
                v-if="showCombinedCloseConfirm"
                class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
            >
                <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                            <AlertTriangle class="h-5 w-5" />
                        </div>
                        <div class="space-y-1">
                            <h4 class="text-sm font-bold text-slate-900">
                                {{
                                    combinedCloseConfirmMode === "navigate" || combinedCloseConfirmMode === "back"
                                        ? "Tinggalkan Halaman Ini?"
                                        : "Tutup Paste Data Gabungan?"
                                }}
                            </h4>
                            <p class="text-xs leading-relaxed text-slate-600">
                                Data yang sudah ditempel atau diperbaiki di modal ini belum dimasukkan ke sheet. Jika dilanjutkan sekarang, perubahan tersebut akan hilang.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            @click="showCombinedCloseConfirm = false"
                            class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            Lanjutkan Mengisi
                        </button>
                        <button
                            type="button"
                            @click="confirmCloseCombinedPasteModal"
                            class="h-9 rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white shadow-2xs hover:bg-rose-700 cursor-pointer"
                        >
                            {{
                                combinedCloseConfirmMode === "navigate" || combinedCloseConfirmMode === "back"
                                    ? "Ya, Tinggalkan & Buang"
                                    : "Ya, Tutup & Buang"
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Berhasil Paste Gabungan -->
        <Teleport to="body">
            <div
                v-if="showCombinedSuccessModal"
                class="fixed inset-0 z-[85] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
            >
                <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-2xl space-y-4">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                        <CheckCircle2 class="h-7 w-7" />
                    </div>
                    <div class="space-y-1">
                        <h4 class="text-base font-bold text-slate-900">
                            Data Berhasil Ditambahkan!
                        </h4>
                        <p class="text-xs leading-relaxed text-slate-600">
                            Sebanyak <strong class="text-slate-900">{{ combinedSuccessInfo.count }} baris</strong> data BNBA telah berhasil dikelompokkan dan disimpan ke <strong class="text-slate-900">{{ combinedSuccessInfo.sheets }} sheet</strong>.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showCombinedSuccessModal = false"
                        class="h-9 w-full rounded-xl bg-emerald-600 px-4 text-xs font-semibold text-white shadow-2xs hover:bg-emerald-700 cursor-pointer"
                    >
                        Selesai
                    </button>
                </div>
            </div>
        </Teleport>
    </div>
</template>
