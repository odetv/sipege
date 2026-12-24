import { ref, onMounted, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";

/**
 * Composable pengaman modal form agar tidak tertutup tidak sengaja saat sudah diisi:
 * - Mengabaikan klik di luar area modal (dipasangkan dengan :closeable="false" pada Modal)
 * - Menampilkan peringatan saat Batal / Kembali / navigasi Inertia jika form sudah diisi
 * - Menampilkan peringatan browser (beforeunload) saat refresh / tutup tab jika form sudah diisi
 */
export function useModalFormGuard({ isActive, isDirty, onConfirmClose }) {
    const showDiscardModal = ref(false);
    let pendingVisit = null;
    let bypassNextNav = false;
    let removeInertiaListener = null;

    function handleBeforeUnload(e) {
        if (bypassNextNav) return;
        if (isActive() && isDirty()) {
            e.preventDefault();
            e.returnValue = "";
        }
    }

    function attemptClose() {
        if (isActive() && isDirty()) {
            pendingVisit = null;
            showDiscardModal.value = true;
            return;
        }
        onConfirmClose?.();
    }

    function cancelDiscard() {
        pendingVisit = null;
        showDiscardModal.value = false;
    }

    function confirmDiscard() {
        const visit = pendingVisit;
        pendingVisit = null;
        showDiscardModal.value = false;
        onConfirmClose?.();

        if (visit && visit.url) {
            bypassNextNav = true;
            router.visit(visit.url, {
                method: visit.method || "get",
                data: visit.data,
                preserveState: visit.preserveState,
                preserveScroll: visit.preserveScroll,
                onFinish: () => {
                    bypassNextNav = false;
                },
            });
        }
    }

    onMounted(() => {
        window.addEventListener("beforeunload", handleBeforeUnload);
        removeInertiaListener = router.on("before", (event) => {
            if (bypassNextNav) return true;
            // Jangan blokir submit form POST/PATCH/PUT/DELETE dari modal itu sendiri
            const method = String(event?.detail?.visit?.method || "get").toLowerCase();
            if (method !== "get") return true;

            if (isActive() && isDirty()) {
                pendingVisit = event.detail.visit;
                showDiscardModal.value = true;
                return false;
            }
            return true;
        });
    });

    onUnmounted(() => {
        window.removeEventListener("beforeunload", handleBeforeUnload);
        if (typeof removeInertiaListener === "function") {
            removeInertiaListener();
        }
    });

    return {
        showDiscardModal,
        attemptClose,
        cancelDiscard,
        confirmDiscard,
    };
}
