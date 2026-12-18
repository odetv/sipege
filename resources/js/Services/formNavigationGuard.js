let activePopstateHandler = null;
let initialized = false;

function handleGlobalPopstateCapture(event) {
    if (typeof activePopstateHandler !== "function") {
        return;
    }
    const handled = activePopstateHandler(event);
    if (handled === true && event && typeof event.stopImmediatePropagation === "function") {
        event.stopImmediatePropagation();
    }
}

export function initFormNavigationGuard() {
    if (initialized || typeof window === "undefined") {
        return;
    }
    initialized = true;
    // Wajib didaftarkan sebelum Inertia createInertiaApp() memanggil eventHandler.init()
    window.addEventListener("popstate", handleGlobalPopstateCapture, true);
}

export function registerPopstateGuard(handler) {
    initFormNavigationGuard();
    activePopstateHandler = typeof handler === "function" ? handler : null;
    return () => {
        if (activePopstateHandler === handler) {
            activePopstateHandler = null;
        }
    };
}
