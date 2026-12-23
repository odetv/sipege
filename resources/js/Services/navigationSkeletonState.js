import { ref } from "vue";
import { router } from "@inertiajs/vue3";

export const isRouteNavigating = ref(false);
export const navigatingTargetPath = ref("");
export const navigatingTargetSearch = ref("");
export const activeAppLayoutCount = ref(0);

const CACHE_TTL_MS = 5 * 60 * 1000;
const SWR_REVALIDATE_AFTER_MS = 10 * 1000;
const MAX_CACHE_ENTRIES = 30;
const visitedPageCache = new Map();

let listenersInitialized = false;
let lastAuthUserId = undefined;
let swrTimer = null;
let skeletonDelayTimer = null;

function clearPendingSkeletonTimer() {
    if (skeletonDelayTimer !== null) {
        clearTimeout(skeletonDelayTimer);
        skeletonDelayTimer = null;
    }
}

function clearPendingSwrTimer() {
    if (swrTimer !== null) {
        clearTimeout(swrTimer);
        swrTimer = null;
    }
}

function clonePlain(value) {
    try {
        if (typeof structuredClone === "function") {
            return structuredClone(value);
        }
        return JSON.parse(JSON.stringify(value));
    } catch {
        try {
            return JSON.parse(JSON.stringify(value));
        } catch {
            return null;
        }
    }
}

function normalizeUrlKey(rawUrl) {
    try {
        const origin = typeof window !== "undefined" ? window.location.origin : "http://localhost";
        const urlObj = rawUrl instanceof URL ? rawUrl : new URL(String(rawUrl || "/"), origin);
        return (urlObj.pathname || "/") + (urlObj.search || "");
    } catch {
        return "/";
    }
}

function hasPendingDeferred(pageObj) {
    return Object.keys(pageObj?.deferredProps || {}).length > 0;
}

function shouldSkipCachingPage(pageObj) {
    if (!pageObj?.component || !pageObj?.url || !pageObj?.props) {
        return true;
    }
    if (hasPendingDeferred(pageObj)) {
        return true;
    }
    const errors = pageObj.props?.errors;
    if (errors && typeof errors === "object" && Object.keys(errors).length > 0) {
        return true;
    }

    const comp = String(pageObj.component);
    if (comp.startsWith("Auth/") || comp === "Keamanan/LinkBerubah") {
        return true;
    }

    const urlKey = normalizeUrlKey(pageObj.url);
    const blockedPrefixes = [
        "/login",
        "/register",
        "/logout",
        "/forgot-password",
        "/reset-password",
        "/verify-email",
        "/confirm-password",
        "/onboarding",
        "/paket-langganan",
        "/pembayaran-sewa",
    ];
    return blockedPrefixes.some((prefix) => urlKey.startsWith(prefix));
}

function storeVisitedPage(pageObj) {
    if (!pageObj || typeof window === "undefined") return;

    const currentUserId = pageObj?.props?.auth?.user?.id ?? null;
    if (lastAuthUserId !== undefined && currentUserId !== lastAuthUserId) {
        visitedPageCache.clear();
    }
    lastAuthUserId = currentUserId;

    if (shouldSkipCachingPage(pageObj)) {
        return;
    }

    const urlKey = normalizeUrlKey(pageObj.url);
    const clonedProps = clonePlain(pageObj.props);
    if (!clonedProps) return;

    visitedPageCache.delete(urlKey);
    visitedPageCache.set(urlKey, {
        url: urlKey,
        component: pageObj.component,
        version: pageObj.version || null,
        props: clonedProps,
        cachedAt: Date.now(),
        userId: currentUserId,
    });

    while (visitedPageCache.size > MAX_CACHE_ENTRIES) {
        const oldestKey = visitedPageCache.keys().next().value;
        if (oldestKey !== undefined) {
            visitedPageCache.delete(oldestKey);
        } else {
            break;
        }
    }
}

export function primeInitialPageCache(initialPage) {
    storeVisitedPage(initialPage);
}

export function invalidateVisitedPageCache() {
    visitedPageCache.clear();
}

export function initNavigationSkeletonListeners() {
    if (listenersInitialized || typeof window === "undefined") {
        return;
    }
    listenersInitialized = true;

    router.on("before", (event) => {
        const visit = event?.detail?.visit;
        if (!visit) return;

        if (String(visit.method || "get").toLowerCase() !== "get") return;
        if (visit.headers?.["X-Sipege-Background-Refresh"] === "1") return;
        if (visit.prefetch || visit.deferredProps || visit.fresh) return;
        if (visit.preserveState === true) return;
        if (
            (Array.isArray(visit.only) && visit.only.length > 0) ||
            (Array.isArray(visit.except) && visit.except.length > 0) ||
            (Array.isArray(visit.reset) && visit.reset.length > 0)
        ) {
            return;
        }

        const urlKey = normalizeUrlKey(visit.url);
        const currentKey = normalizeUrlKey(window.location.href);
        if (urlKey === currentKey) return;

        const cached = visitedPageCache.get(urlKey);
        if (!cached) return;

        const ageMs = Date.now() - cached.cachedAt;
        if (ageMs > CACHE_TTL_MS || cached.userId !== lastAuthUserId) {
            visitedPageCache.delete(urlKey);
            return;
        }

        const clonedProps = clonePlain(cached.props);
        if (!clonedProps) return;

        event.preventDefault();
        isRouteNavigating.value = false;

        router.push({
            url: cached.url,
            component: cached.component,
            version: cached.version,
            props: clonedProps,
            deferredProps: {},
            initialDeferredProps: {},
            mergeProps: [],
            prependProps: [],
            deepMergeProps: [],
            matchPropsOn: [],
            flash: {},
            preserveState: false,
            preserveScroll: false,
        });

        if (ageMs >= SWR_REVALIDATE_AFTER_MS) {
            clearPendingSwrTimer();
            swrTimer = setTimeout(() => {
                swrTimer = null;
                if (normalizeUrlKey(window.location.href) !== urlKey) return;
                router.get(
                    cached.url,
                    {},
                    {
                        preserveState: true,
                        preserveScroll: true,
                        async: true,
                        showProgress: false,
                        headers: { "X-Sipege-Background-Refresh": "1" },
                        onBeforeUpdate(pageResponse) {
                            const latest = visitedPageCache.get(urlKey);
                            if (!latest?.props || !pageResponse?.props || !pageResponse?.deferredProps) return;
                            const deferredKeys = Object.values(pageResponse.deferredProps).flat();
                            for (const k of deferredKeys) {
                                if (pageResponse.props[k] === undefined && latest.props[k] !== undefined) {
                                    const fallbackCopy = clonePlain(latest.props[k]);
                                    if (fallbackCopy !== null) {
                                        pageResponse.props[k] = fallbackCopy;
                                    }
                                }
                            }
                        },
                    },
                );
            }, 30);
        }

        return false;
    });

    router.on("start", (event) => {
        const visit = event?.detail?.visit;
        if (!visit) return;

        if (visit.headers?.["X-Sipege-Background-Refresh"] !== "1") {
            clearPendingSwrTimer();
        }

        const method = String(visit.method || "get").toLowerCase();
        if (method !== "get") {
            visitedPageCache.clear();
            return;
        }

        if (visit.headers?.["X-Sipege-Background-Refresh"] === "1") return;

        // Jangan timpa skeleton bawaan <Deferred #fallback>, prefetch hover, polling, atau form POST/PUT/DELETE
        if (visit.prefetch || visit.deferredProps) return;
        if (Array.isArray(visit.only) && visit.only.length > 0) return;

        try {
            const urlObj =
                visit.url instanceof URL
                    ? visit.url
                    : new URL(String(visit.url || window.location.href), window.location.origin);

            // Jangan ganti seluruh halaman dengan skeleton navigasi untuk pembaruan filter/state di halaman yang sama
            if (visit.preserveState === true && urlObj.pathname === window.location.pathname) {
                return;
            }

            navigatingTargetPath.value = urlObj.pathname || "/";
            navigatingTargetSearch.value = urlObj.search || "";

            // Jangan kedip/loncatkan overlay skeleton penuh untuk rute publik/auth ringan atau respon cepat (< 150ms)
            const targetPathLower = (urlObj.pathname || "/").toLowerCase();
            if (
                activeAppLayoutCount.value === 0 &&
                ["/", "/login", "/register", "/forgot-password"].includes(targetPathLower)
            ) {
                return;
            }

            clearPendingSkeletonTimer();
            skeletonDelayTimer = setTimeout(() => {
                skeletonDelayTimer = null;
                isRouteNavigating.value = true;
            }, 150);
        } catch {
            navigatingTargetPath.value = window.location.pathname || "/";
            navigatingTargetSearch.value = window.location.search || "";
            clearPendingSkeletonTimer();
            skeletonDelayTimer = setTimeout(() => {
                skeletonDelayTimer = null;
                isRouteNavigating.value = true;
            }, 150);
        }
    });

    router.on("success", (event) => {
        storeVisitedPage(event?.detail?.page);
    });

    const clearNavigation = () => {
        clearPendingSkeletonTimer();
        isRouteNavigating.value = false;
    };

    router.on("finish", clearNavigation);
    router.on("cancel", clearNavigation);
    router.on("error", clearNavigation);
}
