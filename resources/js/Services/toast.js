import { readonly, ref } from "vue";

const MAX_VISIBLE_TOASTS = 3;

const DEFAULT_DURATIONS = {
    success: 4500,
    info: 4000,
    warning: 5000,
    error: 6000,
};

const DEFAULT_TITLES = {
    success: "Berhasil",
    info: "Informasi",
    warning: "Perhatian",
    error: "Gagal Diproses",
};

const items = ref([]);
const timers = new Map();
let sequence = 0;

function clearTimer(id) {
    const entry = timers.get(id);
    if (entry?.timeoutId) {
        clearTimeout(entry.timeoutId);
    }
    timers.delete(id);
}

function scheduleDismiss(id, delay) {
    if (!delay || delay <= 0) return;

    const existing = timers.get(id);
    if (existing?.timeoutId) {
        clearTimeout(existing.timeoutId);
    }

    const timeoutId = setTimeout(() => {
        dismiss(id);
    }, delay);

    timers.set(id, {
        timeoutId,
        remaining: delay,
        startedAt: Date.now(),
        paused: false,
    });
}

export function dismiss(id) {
    clearTimer(id);
    items.value = items.value.filter((t) => t.id !== id);
}

export function clear() {
    for (const id of Array.from(timers.keys())) {
        clearTimer(id);
    }
    items.value = [];
}

export function pause(id) {
    const entry = timers.get(id);
    if (!entry || entry.paused) return;

    if (entry.timeoutId) {
        clearTimeout(entry.timeoutId);
    }
    const elapsed = Date.now() - entry.startedAt;
    entry.remaining = Math.max(0, entry.remaining - elapsed);
    entry.timeoutId = null;
    entry.paused = true;

    const target = items.value.find((t) => t.id === id);
    if (target) {
        target.paused = true;
    }
}

export function resume(id) {
    const entry = timers.get(id);
    if (!entry || !entry.paused) return;

    const target = items.value.find((t) => t.id === id);
    if (target) {
        target.paused = false;
    }

    if (entry.remaining <= 0) {
        dismiss(id);
        return;
    }

    scheduleDismiss(id, entry.remaining);
}

export function show(type = "info", message = "", options = {}) {
    const text = typeof message === "string" ? message.trim() : String(message ?? "").trim();
    if (!text) return null;

    const normalizedType = ["success", "error", "warning", "info"].includes(type)
        ? type
        : "info";

    const duration =
        typeof options.duration === "number"
            ? options.duration
            : DEFAULT_DURATIONS[normalizedType];

    const title =
        typeof options.title === "string" && options.title.trim()
            ? options.title.trim()
            : DEFAULT_TITLES[normalizedType];

    // Hindari duplikasi toast identik yang sedang tampil bersamaan
    const duplicate = items.value.find(
        (t) => t.type === normalizedType && t.message === text,
    );
    if (duplicate) {
        scheduleDismiss(duplicate.id, duration);
        return duplicate.id;
    }

    const id = ++sequence;
    const nextItem = {
        id,
        type: normalizedType,
        title,
        message: text,
        duration,
        paused: false,
    };

    const nextList = [nextItem, ...items.value];
    if (nextList.length > MAX_VISIBLE_TOASTS) {
        const dropped = nextList.slice(MAX_VISIBLE_TOASTS);
        for (const d of dropped) {
            clearTimer(d.id);
        }
    }
    items.value = nextList.slice(0, MAX_VISIBLE_TOASTS);

    scheduleDismiss(id, duration);
    return id;
}

export function success(message, options = {}) {
    return show("success", message, options);
}

export function error(message, options = {}) {
    return show("error", message, options);
}

export function warning(message, options = {}) {
    return show("warning", message, options);
}

export function info(message, options = {}) {
    return show("info", message, options);
}

export function fromFlash(flash) {
    if (!flash || typeof flash !== "object") return;

    // DashboardSuccessModal & SuperadminAccessWarningModal menangani pesan khusus via modal
    const skipSuccessBecauseInitModal = Boolean(flash.initialization_success);
    const skipWarningBecauseSuperadminModal = Boolean(flash.superadmin_access_warning);

    if (flash.error) {
        error(flash.error);
    }
    if (flash.warning && !skipWarningBecauseSuperadminModal) {
        warning(flash.warning);
    }
    if (flash.info) {
        info(flash.info);
    }
    if (flash.success && !skipSuccessBecauseInitModal) {
        success(flash.success);
    }
}

export const toast = {
    show,
    success,
    error,
    warning,
    info,
    dismiss,
    clear,
    pause,
    resume,
    fromFlash,
};

export function useToast() {
    return {
        toasts: readonly(items),
        ...toast,
    };
}
