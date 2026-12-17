import { ref } from "vue";

export function useMediaSkeletonTracker() {
    const loadedMap = ref({});
    const erroredMap = ref({});

    function markMediaLoaded(url) {
        if (!url || loadedMap.value[url]) return;
        loadedMap.value = { ...loadedMap.value, [url]: true };
    }

    function markMediaError(url) {
        if (!url || erroredMap.value[url]) return;
        erroredMap.value = { ...erroredMap.value, [url]: true };
    }

    function syncCachedMediaEl(el, url) {
        if (!el || !url) return;
        if (el.complete && el.naturalWidth > 0) {
            markMediaLoaded(url);
        }
    }

    function isMediaPending(url) {
        if (!url) return false;
        return !loadedMap.value[url] && !erroredMap.value[url];
    }

    return {
        loadedMap,
        erroredMap,
        markMediaLoaded,
        markMediaError,
        syncCachedMediaEl,
        isMediaPending,
    };
}
