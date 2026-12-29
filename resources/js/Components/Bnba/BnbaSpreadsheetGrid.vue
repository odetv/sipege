<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import ExcelJS from "exceljs";
import {
    Plus,
    Trash2,
    Download,
    Copy,
    Undo2,
    Redo2,
    Search,
    CheckCircle2,
    Loader2,
    AlertCircle,
    RefreshCw,
    Users,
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

const emit = defineEmits(["rows-updated", "share-config-updated", "link-revoked"]);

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

function performUndo() {
    if (!props.canEdit || undoStack.value.length === 0) return;
    const entry = undoStack.value.pop();
    const current = cloneSheetRows(rowsBySheet.value[entry.sheetName] || []);
    redoStack.value.push({
        sheetName: entry.sheetName,
        rows: current,
    });
    rowsBySheet.value[entry.sheetName] = cloneSheetRows(entry.rows);
    activeSheet.value = entry.sheetName;
    entry.rows.forEach((r, idx) => queueRowSave(entry.sheetName, r, idx));
}

function performRedo() {
    if (!props.canEdit || redoStack.value.length === 0) return;
    const entry = redoStack.value.pop();
    const current = cloneSheetRows(rowsBySheet.value[entry.sheetName] || []);
    undoStack.value.push({
        sheetName: entry.sheetName,
        rows: current,
    });
    rowsBySheet.value[entry.sheetName] = cloneSheetRows(entry.rows);
    activeSheet.value = entry.sheetName;
    entry.rows.forEach((r, idx) => queueRowSave(entry.sheetName, r, idx));
}

// Context menu untuk sisipkan baris di posisi mana saja
const rowContextMenu = ref({
    open: false,
    x: 0,
    y: 0,
    rowIdx: null,
});

function openRowContextMenu(e, rowIdx) {
    if (!props.canAdd) return;
    e.preventDefault();
    rowContextMenu.value = {
        open: true,
        x: Math.min(e.clientX, window.innerWidth - 220),
        y: Math.min(e.clientY, window.innerHeight - 160),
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

    const safeIdx = Math.max(0, Math.min(targetIdx, list.length));
    const newRow = {
        _localKey: nextLocalKey(),
        uid: null,
        client_key: makeClientKey(),
        sub_kategori: sheetName,
        urutan: safeIdx,
        version: 1,
        data: {},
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
    // Cocokkan angka kelas misal "10" -> "Kelas 10"
    for (const opt of options) {
        if (opt.toLowerCase().replace(/^kelas\s+/i, "") === v.replace(/^kelas\s+/i, "")) {
            return opt;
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
    return str;
}

function rowHasAnyValue(row) {
    return activeColumns.value.some(
        (c) => String(row?.data?.[c.key] || "").trim() !== ""
    );
}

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
    if (col.type === "alergi") {
        const opts = col.options || [];
        const optsLower = new Set(opts.map((o) => o.toLowerCase()));
        const tokens = parseAlergiTokens(val, opts);
        const unknown = tokens.filter((t) => !optsLower.has(t.toLowerCase()));
        if (unknown.length > 0) {
            return `Istilah alergi "${unknown.join(", ")}" belum sesuai daftar standar — pilih saran yang dimaksud`;
        }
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
                for (const saved of data.saved || []) {
                    const idx = list.findIndex(
                        (r) =>
                            (saved.uid && r.uid === saved.uid) ||
                            (saved.client_key && r.client_key === saved.client_key)
                    );
                    if (idx !== -1) {
                        // Update metadata SAJA tanpa menimpa r.data agar ketikan user yang sedang berjalan tidak pernah hilang!
                        list[idx].uid = saved.uid;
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

    const scored = new Map();
    const addScore = (opt, score, reason) => {
        if (!options.includes(opt)) return;
        const prev = scored.get(opt);
        if (!prev || score > prev.score) {
            scored.set(opt, { option: opt, score, reason });
        }
    };

    // 1. Cek kamus sinonim / istilah umum / dialek
    if (ALERGI_SYNONYM_MAP[q]) {
        ALERGI_SYNONYM_MAP[q].forEach((opt, idx) => {
            addScore(opt, 100 - idx * 3, "Sinonim");
        });
    }
    for (const [alias, targets] of Object.entries(ALERGI_SYNONYM_MAP)) {
        if (alias.includes(q) || q.includes(alias)) {
            const dist = levenshteinDistance(q, alias);
            if (dist <= 2 || alias.startsWith(q)) {
                targets.forEach((opt, idx) => {
                    addScore(opt, 86 - dist * 5 - idx * 2, "Sinonim");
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
        const words = optLower.split(/[\s/\-]+/).filter((w) => w.length >= 3);
        for (const w of words) {
            const maxDist = w.length >= 6 ? 2 : 1;
            const dist = levenshteinDistance(q, w);
            const sim = 1 - dist / Math.max(q.length, w.length);
            if (dist <= maxDist || sim >= 0.62) {
                addScore(opt, Math.round(sim * 85), "Mirip Ejaan");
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

const alergiSmartSuggestion = computed(() => {
    if (!alergiPopover.value.open || !alergiPopover.value.row || !alergiPopover.value.col) {
        return null;
    }
    const raw = String(alergiPopover.value.row.data?.[alergiPopover.value.col.key] || "");
    const opts = alergiPopover.value.col.options || [];
    const tokens = parseAlergiTokens(raw, opts);
    const optsLower = new Set(opts.map((o) => o.toLowerCase()));

    // Cari token yang belum cocok persis dengan opsi resmi (prioritaskan token yang sedang diketik di akhir)
    for (let i = tokens.length - 1; i >= 0; i--) {
        const tok = tokens[i];
        if (!optsLower.has(tok.toLowerCase())) {
            const matches = getSmartAlergiMatches(tok, opts);
            if (matches.length > 0) {
                return {
                    token: tok,
                    matches,
                };
            }
        }
    }
    return null;
});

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
    if (!row || !col) return;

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

    const touchedIndices = new Set();
    parsed.forEach((pastedCells, rOffset) => {
        const targetIdx = startRowIdx + rOffset;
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

        pastedCells.forEach((val, cOffset) => {
            const col = cols[startColIdx + cOffset];
            if (!col) return;
            const raw = val.trim();
            if (col.type === "date") {
                rowObj.data[col.key] = normalizeDateInput(raw);
            } else {
                rowObj.data[col.key] = sanitizeCellValue(col, raw);
            }
        });
        // Auto-isi kolom kelas sesuai nama sheet jika masih kosong
        const kelasCol = cols.find((c) => c.type === "kelas");
        if (
            kelasCol &&
            !rowObj.data[kelasCol.key] &&
            (kelasCol.options || []).includes(sheetName)
        ) {
            rowObj.data[kelasCol.key] = sheetName;
        }
        touchedIndices.add(targetIdx);
    });

    rowsBySheet.value[sheetName] = list;
    for (const idx of touchedIndices) {
        queueRowSave(sheetName, list[idx], idx);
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
                .sort((a, b) => (a.urutan ?? 0) - (b.urutan ?? 0));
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

onMounted(() => {
    pollChanges().then(() => scheduleNextPoll());
    window.addEventListener("click", closeRowContextMenu);
    document.addEventListener("visibilitychange", handleVisibilityChange);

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
    document.removeEventListener("visibilitychange", handleVisibilityChange);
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

                <button
                    v-if="canDelete && selectedUids.size > 0"
                    type="button"
                    @click="deleteSelectedRows"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    Hapus ({{ selectedUids.size }})
                </button>

                <button
                    type="button"
                    @click="copyAllToClipboard"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                >
                    <Copy class="h-3.5 w-3.5" />
                    Salin TSV
                </button>

                <button
                    type="button"
                    @click="exportExcel"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                >
                    <Download class="h-3.5 w-3.5" />
                    Excel
                </button>

                <template v-if="canAdd">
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
            class="overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xs"
        >
            <!-- Formula / Name Box Bar (ala Google Sheets) -->
            <div
                class="flex items-center border-b border-slate-200 bg-[#f8f9fa] text-xs"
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
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="({ row, idx }, displayIdx) in filteredRows"
                            :key="row._localKey || row.uid || row.client_key || idx"
                            @contextmenu="openRowContextMenu($event, idx)"
                            class="border-b border-[#e2e8f0]"
                            :class="
                                activeCell.rowIdx === idx
                                    ? 'bg-blue-50/20'
                                    : 'hover:bg-slate-50/70'
                            "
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
                                class="relative border-r border-[#e2e8f0] p-0 last:border-r-0"
                                :class="[
                                    activeCell.rowIdx === idx &&
                                    activeCell.colIdx === colIdx
                                        ? 'ring-2 ring-inset ring-blue-600 bg-blue-50/30 z-10'
                                        : getCellError(row, col)
                                          ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-400'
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

                                <!-- Dropdown untuk Jenis Kelamin, Agama, dan Kelas -->
                                <select
                                    v-if="
                                        col.type === 'gender' ||
                                        col.type === 'agama' ||
                                        col.type === 'kelas'
                                    "
                                    :value="row.data?.[col.key] || ''"
                                    :disabled="!canEdit"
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
                                    class="h-8 w-full border-0 bg-transparent px-2 text-xs text-slate-900 shadow-none outline-none focus:ring-0 focus:outline-none cursor-pointer"
                                    :class="[
                                        col.center
                                            ? 'text-center font-semibold'
                                            : '',
                                        !canEdit
                                            ? 'cursor-default text-slate-700'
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

            <!-- Bottom Sheet Tabs (Excel Style) -->
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-300 bg-[#f1f3f4] px-3 py-1.5"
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
            v-if="rowContextMenu.open && canAdd"
            class="fixed z-50 w-52 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg text-xs"
            :style="{
                left: rowContextMenu.x + 'px',
                top: rowContextMenu.y + 'px',
            }"
            @click.stop
        >
            <div class="px-2.5 py-1 text-[11px] font-bold text-slate-400">
                Baris #{{ rowContextMenu.rowIdx + 1 }}
            </div>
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

                <!-- Tawaran Koreksi Pintar ("Apakah yang dimaksud?") -->
                <div
                    v-if="alergiSmartSuggestion"
                    class="border-b border-amber-200 bg-amber-50/90 px-2.5 py-2 space-y-1.5"
                >
                    <div class="text-[10px] font-bold text-amber-900">
                        Apakah yang dimaksud untuk "<span class="underline">{{ alergiSmartSuggestion.token }}</span>"?
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button
                            v-for="m in alergiSmartSuggestion.matches"
                            :key="'smart-' + m.option"
                            type="button"
                            @click="applyAlergiSuggestion(alergiSmartSuggestion.token, m.option)"
                            class="inline-flex items-center gap-1 rounded-md border border-amber-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer shadow-2xs"
                        >
                            <span>{{ m.option }}</span>
                            <span class="rounded bg-amber-100 px-1 text-[9px] font-bold text-amber-700">
                                {{ m.reason }}
                            </span>
                        </button>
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
    </div>
</template>
